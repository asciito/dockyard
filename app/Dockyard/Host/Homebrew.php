<?php

namespace App\Dockyard\Host;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Support\BinaryFinder;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Dockyard\Support\ProgressWriter;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;

/**
 * Homebrew, with which Dockyard installs and updates the tools it needs.
 * It only takes the formulae of FORMULAE, and it remembers which ones it
 * installed itself.
 *
 * Homebrew itself is installed from the package of its latest release,
 * which macOS installs after the administrator prompt: its install script
 * refuses to run as root and asks for the password in a terminal. Homebrew
 * lives in /opt/homebrew, the only place it has on Apple silicon.
 */
class Homebrew
{
    /** The formula of each docker CLI plugin. */
    public const PLUGIN_FORMULAE = ['compose' => 'docker-compose', 'buildx' => 'docker-buildx'];

    /** What the Dockyard machine needs. */
    public const MACHINE_FORMULAE = ['colima', 'docker', self::PLUGIN_FORMULAE['compose'], self::PLUGIN_FORMULAE['buildx']];

    /** What issues the certificates, and certutil, with which Firefox trusts the CA. */
    public const CERTIFICATE_FORMULAE = ['mkcert', 'nss'];

    /** The tunnels that share a project on the internet. ngrok is a cask, which brew installs and updates by name like a formula. */
    public const TUNNEL_FORMULAE = ['cloudflared', 'ngrok'];

    /** The formulae Dockyard installs: the tools of its machine, mkcert and the tunnels. */
    public const FORMULAE = [...self::MACHINE_FORMULAE, ...self::CERTIFICATE_FORMULAE, ...self::TUNNEL_FORMULAE];

    /** The package each Homebrew release publishes. */
    private const PACKAGE = 'Homebrew.pkg';

    private const BREW_TIMEOUT = 1800;

    private const DOWNLOAD_TIMEOUT = 600;

    /**
     * @param  string  $prefix  the folder Homebrew lives in (config dockyard.homebrew.prefix)
     * @param  string  $latestRelease  the GitHub API address of Homebrew's latest release
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly Host $host,
        private readonly string $prefix,
        private readonly string $latestRelease,
    ) {}

    /**
     * Whether brew is in its folder. It reads the disk each time, so it
     * changes once Homebrew is installed.
     *
     * @phpstan-impure
     */
    public function isInstalled(): bool
    {
        return is_executable("{$this->prefix}/bin/brew");
    }

    /**
     * Whether Homebrew has $formula installed. It looks at Homebrew's
     * folders instead of asking brew, so it costs no process.
     */
    public function has(string $formula): bool
    {
        self::assertKnown([$formula]);

        return $this->isInstalled()
            && (is_dir("{$this->prefix}/Cellar/{$formula}") || is_dir("{$this->prefix}/Caskroom/{$formula}"));
    }

    /**
     * The version of $formula that Homebrew has installed, without its
     * revision (`0.9.1_1` is `0.9.1`), or null when it is not installed or
     * its folder names none. It reads the Cellar, so it costs no process;
     * with several versions kept, the highest is the one in use.
     */
    public function version(string $formula): ?string
    {
        self::assertKnown([$formula]);

        $folders = glob("{$this->prefix}/Cellar/{$formula}/*", GLOB_ONLYDIR) ?: [];
        $versions = [];

        foreach ($folders as $folder) {
            if (preg_match('/^(\d+(?:\.\d+)*)/', basename($folder), $matches) === 1) {
                $versions[] = $matches[1];
            }
        }

        usort($versions, version_compare(...));

        return $versions === [] ? null : end($versions);
    }

    /**
     * The formulae Dockyard installed, and not the user.
     *
     * @return list<string>
     */
    public function installedByDockyard(): array
    {
        $remembered = JsonFile::read($this->paths->homebrewFormulae())['formulae'] ?? [];

        return array_values(array_intersect(self::FORMULAE, (array) $remembered));
    }

    /**
     * Install the $formulae that are missing, with brew's output as it
     * comes. Those it installs are remembered as Dockyard's, even when
     * brew fails halfway.
     *
     * @param  list<string>  $formulae
     *
     * @throws DockyardException when Homebrew is missing or fails
     */
    #[Slow]
    public function install(array $formulae, ?callable $output = null): void
    {
        self::assertKnown($formulae);

        $missing = array_values(array_filter($formulae, fn (string $formula) => ! $this->has($formula)));

        if ($missing === []) {
            return;
        }

        try {
            $result = $this->brew(['install', ...$missing], $output);
        } finally {
            $this->remember(array_filter($missing, fn (string $formula) => $this->has($formula)));
        }

        if ($result->failed()) {
            throw DockyardException::commandFailed('Homebrew could not install :formulae', $result, ['formulae' => implode(', ', $missing)]);
        }
    }

    /**
     * Update the $formulae that are installed, with brew's output as it
     * comes. One already up to date is left as it is.
     *
     * @param  list<string>  $formulae
     *
     * @throws DockyardException when Homebrew is missing or fails
     */
    #[Slow]
    public function upgrade(array $formulae, ?callable $output = null): void
    {
        self::assertKnown($formulae);

        $installed = array_values(array_filter($formulae, fn (string $formula) => $this->has($formula)));

        if ($installed === []) {
            return;
        }

        $result = $this->brew(['upgrade', ...$installed], $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed('Homebrew could not update :formulae', $result, ['formulae' => implode(', ', $installed)]);
        }
    }

    /**
     * Install Homebrew from the package of its latest release. macOS asks
     * for an administrator password, and installs the package only if
     * Apple notarized it (Host::installPackage()).
     *
     * @throws DockyardException when the download fails or the package is refused
     */
    #[Slow]
    public function installHomebrew(?callable $output = null): void
    {
        if ($this->isInstalled()) {
            return;
        }

        $progress = ProgressWriter::to($output);
        $package = $this->download($progress);

        try {
            $progress->line('Installing Homebrew. macOS asks for an administrator password…');
            $this->host->installPackage($package, 'Dockyard wants to install Homebrew.');
        } finally {
            @unlink($package);
        }

        if (! $this->isInstalled()) {
            throw new DockyardException('The Homebrew package was installed, but Homebrew is not where Dockyard looks for it.');
        }
    }

    /**
     * Download the package of the latest release to a file of the Dockyard
     * home, readable by the user only, and check it against the digest
     * GitHub gives for it. A release without a digest is not downloaded:
     * nothing could tell its package from another.
     *
     * @throws DockyardException
     */
    private function download(ProgressWriter $progress): string
    {
        $release = Http::acceptJson()->timeout(30)->get($this->latestRelease);
        $asset = collect($release->successful() ? $release->json('assets', []) : [])->firstWhere('name', self::PACKAGE);

        if (! is_array($asset)) {
            throw new DockyardException('Dockyard could not find the latest version of Homebrew. Check the internet connection and try again.');
        }

        $digest = $asset['digest'] ?? null;

        if (! is_string($digest) || ! str_starts_with($digest, 'sha256:')) {
            throw new DockyardException('GitHub gives no checksum for the Homebrew package, so Dockyard cannot check it. Try again later.');
        }

        $progress->line("Downloading Homebrew {$release->json('tag_name')}…");
        $download = Http::timeout(self::DOWNLOAD_TIMEOUT)->get($asset['browser_download_url']);

        if ($download->failed()) {
            throw new DockyardException('Dockyard could not download Homebrew. Check the internet connection and try again.');
        }

        if (! hash_equals($digest, 'sha256:'.hash('sha256', $download->body()))) {
            throw new DockyardException('The Homebrew package arrived damaged. Try again.');
        }

        $package = $this->paths->homebrewPackage(bin2hex(random_bytes(4)));

        if (! PrivateFile::put($package, $download->body())) {
            @unlink($package);

            throw new DockyardException('Dockyard could not save the Homebrew package in :folder.', ['folder' => dirname($package)]);
        }

        return $package;
    }

    /**
     * Run brew with Homebrew's folders first in the PATH: the app opened
     * from the Finder has no shell PATH, and brew calls its tools by name.
     * A brew that does not finish in time fails like one that exits with an
     * error.
     *
     * @param  list<string>  $arguments
     *
     * @throws DockyardException when Homebrew is not installed or brew does not finish in time
     */
    private function brew(array $arguments, ?callable $output): ProcessResult
    {
        if (! $this->isInstalled()) {
            throw new DockyardException('Homebrew is not installed.');
        }

        try {
            return Process::env([
                'PATH' => implode(PATH_SEPARATOR, ["{$this->prefix}/bin", "{$this->prefix}/sbin", ...BinaryFinder::SYSTEM_PATH]),
                'HOME' => HomeDirectory::user(),
                'HOMEBREW_NO_ENV_HINTS' => '1',
            ])
                ->path(HomeDirectory::user())
                ->timeout(self::BREW_TIMEOUT)
                ->run(["{$this->prefix}/bin/brew", ...$arguments], ProgressWriter::forProcess($output));
        } catch (ProcessTimedOutException) {
            throw DockyardException::timedOut('brew '.implode(' ', $arguments), self::BREW_TIMEOUT, 'Homebrew');
        }
    }

    /**
     * Add $formulae to the ones Dockyard installed.
     *
     * @param  array<string>  $formulae
     */
    private function remember(array $formulae): void
    {
        if ($formulae === []) {
            return;
        }

        $remembered = array_values(array_intersect(self::FORMULAE, [...$this->installedByDockyard(), ...$formulae]));

        JsonFile::write($this->paths->homebrewFormulae(), ['formulae' => $remembered]);
    }

    /**
     * @param  list<string>  $formulae
     */
    private static function assertKnown(array $formulae): void
    {
        foreach ($formulae as $formula) {
            if (! in_array($formula, self::FORMULAE, true)) {
                throw new InvalidArgumentException("[{$formula}] is not a formula Dockyard installs.");
            }
        }
    }
}
