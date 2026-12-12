<?php

namespace App\Dockyard\Router;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Locale;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Settings;
use App\Dockyard\Support\CaddyReload;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Dockyard\Support\ProgressWriter;
use App\Dockyard\Support\Warnings;

/**
 * The router: Caddy (reverse proxy + TLS termination), with the
 * certificates the Mac's mkcert issues (Certificates), and an on-demand
 * snapshot tool. No DNS: every site lives under .localhost, which resolves
 * on its own. It starts, stops, reloads and validates the router; its
 * Compose project is RouterStack, its error pages ErrorPages.
 */
class Router
{
    /** How long a project starting waits for another one that is starting the router. */
    private const START_WAIT_MILLISECONDS = 300_000;

    public function __construct(
        private readonly Paths $paths,
        private readonly Settings $settings,
        private readonly Docker $docker,
        private readonly CaddyConfig $caddy,
        private readonly RouterStack $stack,
        private readonly ErrorPages $errorPages,
    ) {}

    public function composeProjectName(): string
    {
        return $this->stack->composeProjectName();
    }

    /**
     * The shared network the router, the projects and the add-ons join.
     */
    public function network(): string
    {
        return $this->stack->network();
    }

    /**
     * The address of $domain through the router: the published port is only
     * added when it is not the scheme's default (80 for http, 443 for https).
     */
    public function siteUrl(string $domain, bool $secured): string
    {
        $scheme = $secured ? 'https' : 'http';
        $port = $secured ? $this->settings->httpsPort() : $this->settings->httpPort();
        $defaultPort = $secured ? 443 : 80;

        return $port === $defaultPort ? "{$scheme}://{$domain}" : "{$scheme}://{$domain}:{$port}";
    }

    /**
     * Write the router's generated files (those of its stack, the
     * Caddyfile, the error pages). A file is only rewritten when
     * its contents changed, so Docker does not rebuild for nothing. Every
     * file is replaced atomically except the Caddyfile: Caddy mounts it on
     * its own and would keep reading the old one.
     */
    public function writeFiles(): void
    {
        $this->paths->ensure();

        $caddyfile = $this->paths->caddyfile();
        $files = [
            ...$this->stack->files(),
            $caddyfile => $this->caddy->main(),
            ...$this->errorPages->files(),
        ];

        foreach ($files as $file => $contents) {
            if (OptionalFile::read($file) === $contents) {
                continue;
            }

            if ($file === $caddyfile) {
                PrivateFile::put($file, $contents);
            } else {
                PrivateFile::replace($file, $contents);
            }
        }
    }

    /**
     * Start the router unless it runs, for a project about to start.
     * Projects started at once (a bulk action) would each start it and
     * clash: a lock lets the first start it, and the rest find it running.
     * When the lock is still held after the wait and the router is not
     * running yet, it is not started without the lock.
     *
     * @throws DockyardException when the router cannot be started, or another process still holds the lock after the wait
     */
    public function ensureRunning(?callable $output = null): void
    {
        if ($this->isRunningNow()) {
            return;
        }

        $lock = FileLock::acquire($this->paths->routerStartLock(), self::START_WAIT_MILLISECONDS, inherited: false);

        if ($lock === null) {
            if ($this->isRunningNow()) {
                return;
            }

            throw new DockyardException(Operations::busy());
        }

        try {
            if ($this->isRunningNow()) {
                return;
            }

            ProgressWriter::to($output)->line('Starting the Dockyard router…');
            $this->up($output);
        } finally {
            $lock->release();
        }
    }

    /**
     * Start Caddy, after writing its files and creating the shared network
     * when it is missing.
     *
     * @throws DockyardException
     */
    public function up(?callable $output = null): void
    {
        $this->writeFiles();
        $this->docker->ensureNetwork($this->stack->network());

        $result = $this->stack->compose(['up', '-d', '--remove-orphans', 'caddy'], $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed('The router could not be started', $result);
        }

        $this->docker->forgetCache();
    }

    /**
     * Stop and remove the router's containers, with their anonymous
     * volumes; the shared network stays. Nothing happens when its files
     * were never written. A command that fails is not reported, but Docker
     * not answering in time is.
     *
     * @throws DockyardException when Docker does not answer in time
     */
    public function down(?callable $output = null): void
    {
        if (! is_file($this->paths->routerCompose())) {
            return;
        }

        $this->docker->composeDown($this->stack->composeProjectName(), $this->paths->routerCompose(), 3, cwd: $this->paths->router(), output: $output);
        $this->docker->forgetCache();
    }

    /**
     * The name of the router's Caddy container.
     */
    public function caddyContainer(): string
    {
        return $this->stack->caddyContainer();
    }

    /**
     * State of each container of the router, from the containers Docker
     * listed last in this request.
     *
     * @return array<string, string> container role => state (running, exited, missing)
     */
    public function status(): array
    {
        return $this->statusOf($this->docker->containersByComposeProject());
    }

    /**
     * Like status(), but asks Docker again.
     *
     * @return array<string, string> container role => state (running, exited, missing)
     */
    private function freshStatus(): array
    {
        return $this->statusOf($this->docker->freshContainersByComposeProject());
    }

    /**
     * Whether Caddy is running, from the containers Docker listed last in
     * this request.
     */
    public function isRunning(): bool
    {
        return ($this->status()['caddy'] ?? null) === 'running';
    }

    /**
     * Like isRunning(), but asks Docker again.
     *
     * @phpstan-impure
     */
    public function isRunningNow(): bool
    {
        return ($this->freshStatus()['caddy'] ?? null) === 'running';
    }

    /**
     * Apply the generated configuration. Caddy validates the new config
     * before swapping it in, so a bad site never takes the router down. When
     * the local CA changed, Caddy is restarted instead: a reload keeps
     * serving the certificates it already holds in memory, which the
     * previous CA signed.
     *
     * With $sitesChanged false, the caller wrote no new site, so Caddy is
     * only reloaded when the Caddyfile changed: an unchanged configuration
     * costs neither the `docker ps` nor the reload.
     */
    public function reload(bool $sitesChanged = true): CaddyReload
    {
        $caddyfile = $this->paths->caddyfile();
        $before = OptionalFile::read($caddyfile) ?? '';

        $this->writeFiles();

        $after = (string) file_get_contents($caddyfile);

        if (! $sitesChanged && $after === $before) {
            return CaddyReload::Unchanged;
        }

        if (! $this->isRunningNow()) {
            return CaddyReload::RouterStopped;
        }

        $caChanged = $this->storageLine($before) !== $this->storageLine($after);

        if ($caChanged) {
            $result = $this->docker->run(['restart', $this->caddyContainer()], timeout: 30);
        } else {
            $reload = ['caddy', 'reload', '--config', '/etc/caddy/Caddyfile', '--adapter', 'caddyfile', '--force'];
            $result = $this->docker->run(['exec', $this->caddyContainer(), ...$reload], timeout: 30);
        }

        if ($result->failed()) {
            throw DockyardException::commandFailed('Caddy rejected the new configuration', $result);
        }

        return CaddyReload::Reloaded;
    }

    /**
     * Reload without failing the caller, after a change that has already
     * been saved: when Caddy rejects it, the router keeps serving the
     * previous configuration, and the error is reported and left in
     * Warnings, so the user sees it.
     */
    public function reloadQuietly(bool $sitesChanged = true): CaddyReload
    {
        try {
            return $this->reload($sitesChanged);
        } catch (DockyardException $e) {
            report($e);
            app(Warnings::class)->add($e->reason);

            return CaddyReload::Rejected;
        }
    }

    /**
     * The language the error pages are written in: the interface's.
     */
    public function errorPagesLocale(): Locale
    {
        return $this->errorPages->locale();
    }

    /**
     * Delete the certificates Caddy keeps for local CAs that are gone (the
     * `ca-<fingerprint>` folders of its data volume, see CaddyConfig), so
     * none that an old CA signed is left; those of the current CA stay. It
     * runs in a throwaway container of the router's stack, whether or not
     * the router runs; without the volume there is nothing to delete.
     */
    public function forgetOldCaStorage(?callable $output = null): void
    {
        $composeProject = $this->stack->composeProjectName();
        $hasData = in_array("{$composeProject}_caddy_data", $this->docker->volumesOf($composeProject), true);

        if (! $hasData) {
            return;
        }

        // KEEP: the folder of the current CA; with none, every folder goes.
        $script = <<<'SH'
            for folder in /data/ca-*; do
              if [ -d "$folder" ] && [ "$folder" != "/data/$KEEP" ]; then rm -rf "$folder"; fi
            done
            SH;

        $this->writeFiles();
        $keep = $this->caddy->caStorage() ?? '';
        $result = $this->stack->compose(['run', '--rm', '--no-deps', '-e', "KEEP={$keep}", '--entrypoint', 'sh', 'caddy', '-c', $script], $output, timeout: 120);

        if ($result->failed()) {
            throw DockyardException::commandFailed('Caddy\'s certificates could not be deleted', $result);
        }
    }

    /**
     * Check the generated configuration in a throwaway Caddy container, with
     * the site files on disk or those in $sites, a staged copy of them. It
     * does not depend on the router running, and a rejected configuration
     * is never loaded by it.
     */
    public function validate(?callable $output = null, ?Message $what = null, ?string $sites = null): void
    {
        $this->writeFiles();

        $result = $this->docker->run([
            'run', '--rm',
            '-v', $this->paths->caddyfile().':/etc/caddy/Caddyfile:ro',
            '-v', ($sites ?? $this->paths->sites()).':/etc/caddy/sites:ro',
            '-v', $this->paths->errors().':/etc/caddy/errors:ro',
            '-v', $this->paths->certs().':/certs:ro',
            $this->stack->caddyImage(),
            'caddy', 'validate', '--config', '/etc/caddy/Caddyfile', '--adapter', 'caddyfile',
        ], timeout: 300, output: $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed($what ?? new Message('Caddy rejected the configuration'), $result);
        }
    }

    /**
     * Screenshot several sites through the router with Playwright (Chromium)
     * in a throwaway container, one browser for all of them, and store each
     * image as its project's thumbnail. A site that fails does not stop the
     * others: its error is returned.
     *
     * The container runs without root and cannot write anywhere it shares
     * with the Mac: it prints each JPEG in base64 and Dockyard saves it.
     *
     * @param  list<array{slug: string, url: string, forwards: list<string>}>  $sites  forwards: extra loopback forwards for that site, `<port>:<host>:<port>` (e.g. Vite dev servers)
     * @return array<string, string|null> slug => why its capture failed, or null when it was saved
     *
     * @throws DockyardException when the image cannot be built or the run fails before capturing any site
     */
    public function snapshots(array $sites, ?callable $output = null): array
    {
        if ($sites === []) {
            return [];
        }

        $this->writeFiles();

        $what = new Message('The thumbnails could not be captured');
        $this->stack->ensureSnapshotImage($what, $output);

        $job = json_encode([
            'router' => $this->caddyContainer(),
            'forwards' => ["{$this->settings->httpPort()}:80", "{$this->settings->httpsPort()}:443"],
            'sites' => array_map(fn (array $site) => ['name' => $site['slug'], 'url' => $site['url'], 'forwards' => $site['forwards']], $sites),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        // Each site takes well under a minute: the script waits 25 seconds at most for its page.
        $result = $this->stack->compose(['--profile', 'tools', 'run', '--rm', '-T', 'snapshot', 'node', '/opt/snapshot/snapshot.mjs', $job], timeout: 120 + 60 * count($sites));
        $captures = $this->capturesIn($result->output());

        if ($result->failed() && $captures === []) {
            throw DockyardException::commandFailed($what, $result);
        }

        ProgressWriter::to($output)->write($result->errorOutput());

        $errors = [];

        foreach ($sites as $site) {
            $errors[$site['slug']] = $this->saveThumbnail($site['slug'], $captures[$site['slug']] ?? []);
        }

        return $errors;
    }

    /**
     * The result the snapshot script printed for each site, one JSON line
     * per site.
     *
     * @return array<string, array{name: string, image?: string, error?: string}> by site name
     */
    private function capturesIn(string $output): array
    {
        $captures = [];

        foreach (preg_split('/\R/', trim($output)) ?: [] as $line) {
            $capture = json_decode($line, true);

            if (is_array($capture) && is_string($capture['name'] ?? null)) {
                $captures[$capture['name']] = $capture;
            }
        }

        return $captures;
    }

    /**
     * Save the image of one capture as the thumbnail of $slug.
     *
     * @param  array{image?: string, error?: string}  $capture
     * @return string|null why it could not be saved, or null when it was
     */
    private function saveThumbnail(string $slug, array $capture): ?string
    {
        if (is_string($capture['error'] ?? null)) {
            return $capture['error'];
        }

        $image = base64_decode($capture['image'] ?? '', true);

        if ($image === false || ! str_starts_with($image, "\xFF\xD8\xFF")) {
            return 'the capture did not return a JPEG image.';
        }

        PrivateFile::replace($this->paths->thumbnail($slug), $image);

        return null;
    }

    /**
     * The last $lines lines the router container wrote to its log.
     */
    public function logs(int $lines): string
    {
        $result = $this->docker->run(['logs', '--tail', (string) $lines, $this->caddyContainer()], timeout: 15);

        return trim($result->output()."\n".$result->errorOutput());
    }

    /**
     * @param  array<string, list<array{service: ?string, state: string}>>  $containersByComposeProject
     * @return array<string, string> container role => state (running, exited, missing)
     */
    private function statusOf(array $containersByComposeProject): array
    {
        $containers = collect($containersByComposeProject[$this->stack->composeProjectName()] ?? [])->keyBy('service');

        return collect($this->stack->containerRoles())
            ->mapWithKeys(fn (string $role) => [$role => $containers[$role]['state'] ?? 'missing'])
            ->all();
    }

    private function storageLine(string $caddyfile): ?string
    {
        return preg_match('/^\s*storage .+$/m', $caddyfile, $match) ? trim($match[0]) : null;
    }
}
