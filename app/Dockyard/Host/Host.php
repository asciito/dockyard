<?php

namespace App\Dockyard\Host;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Concerns\RunsMacOSCommands;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\OptionalFile;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;

/**
 * Integration with the host operating system (macOS): what this Mac answers
 * (ports, DNS, its version, time zone and language, its volumes, its
 * applications and LaunchAgents) and opening things in it. Trusting the
 * local CA lives in Keychain, the processes Dockyard ends in ProcessSignals
 * and what needs administrator rights in PrivilegedInstaller; this class
 * passes those calls on, so the rest of the app asks Host alone.
 */
class Host
{
    use RunsMacOSCommands;

    /** How long `open` and an editor's command get: the Process default. */
    private const OPEN_TIMEOUT = 60;

    public function __construct(
        private readonly Keychain $keychain,
        private readonly ProcessSignals $signals,
        private readonly PrivilegedInstaller $installer,
    ) {}

    /**
     * Whether macOS actually trusts the CA at $path for TLS.
     */
    public function isCaTrusted(?string $path): bool
    {
        return $this->keychain->isCaTrusted($path);
    }

    /**
     * Trust the CA at $path as the current user, in the login keychain.
     *
     * @throws DockyardException when macOS does not trust it, the user cancels or the dialog does not close in time
     */
    #[Slow]
    public function trustCa(string $path): void
    {
        $this->keychain->trustCa($path);
    }

    /**
     * Take the CA at $path out of macOS's trust settings and delete the
     * certificate with the SHA-1 $fingerprint from the login keychain.
     */
    #[Slow]
    public function untrustCa(string $path, ?string $fingerprint): void
    {
        $this->keychain->untrustCa($path, $fingerprint);
    }

    /**
     * Whether something on this Mac already listens on a loopback TCP port,
     * on 127.0.0.1 or on [::1]. Browsers try [::1] first, so a server there
     * takes the port even when 127.0.0.1 is free.
     */
    public function portInUse(int $port): bool
    {
        return $this->acceptsConnections('127.0.0.1', $port, timeout: 0.2)
            || $this->listensOnIpv6Loopback($port);
    }

    /**
     * Whether something on this Mac listens on [::1] with the TCP port.
     */
    public function listensOnIpv6Loopback(int $port): bool
    {
        return $this->acceptsConnections('[::1]', $port, timeout: 0.2);
    }

    /**
     * The process listening on the TCP $port of this computer, or null when
     * none does or `lsof` cannot tell.
     */
    public function listenerOf(int $port): ?int
    {
        $result = Process::timeout(5)->run(['lsof', '-nP', "-iTCP:{$port}", '-sTCP:LISTEN', '-t']);
        $pid = (int) strtok($result->output(), "\n");

        return $result->successful() && $pid > 0 ? $pid : null;
    }

    /**
     * The name of the program the process $pid runs (`com.docker.backend`),
     * or null when it ended or macOS does not say.
     */
    public function processName(int $pid): ?string
    {
        $result = Process::timeout(5)->run(['ps', '-p', (string) $pid, '-o', 'comm=']);
        $command = trim($result->output());

        return $result->successful() && $command !== '' ? basename($command) : null;
    }

    /**
     * Whether the process $pid still exists.
     */
    public function isRunning(int $pid): bool
    {
        return $this->signals->isRunning($pid);
    }

    /**
     * End the process $pid and the process group it leads, asking first and
     * forcing it after $graceSeconds.
     *
     * @throws InvalidArgumentException for 0, 1 and negative PIDs: the kernel, launchd and process groups
     */
    public function terminate(int $pid, int $graceSeconds = 5): void
    {
        $this->signals->terminate($pid, $graceSeconds);
    }

    /**
     * Whether something accepts TCP connections on the host and port.
     */
    public function acceptsConnections(string $host, int $port, float $timeout): bool
    {
        $socket = @fsockopen($host, $port, $errorCode, $errorMessage, $timeout);

        if ($socket === false) {
            return false;
        }

        fclose($socket);

        return true;
    }

    /**
     * Whether $domain resolves to this Mac's loopback address.
     */
    public function resolves(string $domain): bool
    {
        return gethostbyname($domain) === '127.0.0.1';
    }

    /**
     * The major version of macOS on this Mac (15 for macOS 15.5), as
     * `sw_vers` reports it; null when it does not answer.
     */
    public function macOSVersion(): ?int
    {
        $result = Process::timeout(5)->run(['sw_vers', '-productVersion']);

        if (! $result->successful() || ! preg_match('/^(\d+)/', trim($result->output()), $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * The time zone the user sees on this computer. The app itself runs in
     * UTC, so a time the user reads (a file name, for instance) is turned
     * into this one. From `TZ` or the zone `/etc/localtime` links to; UTC
     * when neither says.
     */
    public function timezone(): string
    {
        $link = @readlink('/etc/localtime') ?: '';
        $candidates = [
            getenv('TZ') ?: null,
            str_contains($link, 'zoneinfo/') ? substr($link, strpos($link, 'zoneinfo/') + strlen('zoneinfo/')) : null,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== null && in_array($candidate, timezone_identifiers_list(), true)) {
                return $candidate;
            }
        }

        return 'UTC';
    }

    /**
     * The locale the environment names for messages (`es_MX.UTF-8`), from
     * `LC_ALL`, `LC_MESSAGES` or `LANG`, in the order the system reads them;
     * null when none names a language. An app opened from the Finder gets
     * none of them: the desktop app asks the system through NativePHP
     * instead.
     */
    public function locale(): ?string
    {
        foreach (['LC_ALL', 'LC_MESSAGES', 'LANG'] as $variable) {
            $value = getenv($variable);

            // C and POSIX (also C.UTF-8) name no language.
            if (is_string($value) && $value !== '' && ! in_array(strtok($value, '.@'), ['C', 'POSIX'], true)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Whether this process reads its standard input from a terminal, not
     * from a pipe, a file or nothing (a script, `echo y | dockyard …`).
     */
    public function stdinIsTerminal(): bool
    {
        return defined('STDIN') && stream_isatty(STDIN);
    }

    /**
     * Whether $path lives on a network volume (SMB, NFS, AFP…). PHP cannot
     * tell the file system, so macOS is asked: `mount` marks every local
     * volume as `local`. When it does not answer, the path counts as local.
     */
    public function isOnNetworkVolume(string $path): bool
    {
        if (! file_exists($path)) {
            return false;
        }

        $df = Process::timeout(5)->run(['df', '-P', $path]);

        if ($df->failed() || ! preg_match('/\d+%\s+(\/.*)$/m', $df->output(), $volume)) {
            return false;
        }

        $mount = Process::timeout(5)->run(['mount']);

        foreach (explode("\n", $mount->output()) as $line) {
            if (preg_match('/ on (.+) \(([^)]*)\)$/', $line, $entry) && $entry[1] === $volume[1]) {
                return ! in_array('local', array_map('trim', explode(',', $entry[2])), true);
            }
        }

        return false;
    }

    /**
     * Whether the `dockyard` script at $target is this version's: an older
     * or edited script counts as not installed.
     */
    public function isCliInstalled(string $target, string $contents): bool
    {
        return $this->installedCliScript($target) === $contents;
    }

    /**
     * What the file at $target, where the `dockyard` script goes, holds; null
     * when there is no file there.
     */
    public function installedCliScript(string $target): ?string
    {
        return OptionalFile::read($target);
    }

    /**
     * Install the `dockyard` script at $target, asking for administrator
     * rights only when its folder needs them.
     *
     * @throws DockyardException when the file cannot be written, or the prompt is cancelled or the command fails
     */
    #[Slow]
    public function installCli(string $target, string $contents): void
    {
        $this->installer->installCli($target, $contents);
    }

    /**
     * Install the macOS package at $path after the administrator prompt,
     * only when Gatekeeper accepts it.
     *
     * @throws DockyardException when macOS refuses the package, the prompt is cancelled or a step does not finish in time
     */
    #[Slow]
    public function installPackage(string $path, string $prompt): void
    {
        $this->installer->installPackage($path, $prompt);
    }

    /**
     * Open $target (a file, a folder or a URL) with its default application.
     */
    public function open(string $target): void
    {
        $this->succeeds(['open', $target], self::OPEN_TIMEOUT);
    }

    /**
     * Open $target with an application (`open -a`). False when the
     * application is not installed or `open` does not finish in time.
     */
    public function openWith(string $application, string $target): bool
    {
        return $this->succeeds(['open', '-a', $application, $target], self::OPEN_TIMEOUT);
    }

    /**
     * Open $application without bringing it to the front (`open -ga`), as
     * when Dockyard opens the user's Docker. False when it is not installed
     * or `open` does not finish in time.
     */
    public function openInBackground(string $application): bool
    {
        return $this->succeeds(['open', '-ga', $application], self::OPEN_TIMEOUT);
    }

    /**
     * Whether the user turned the LaunchAgent $label off, as System
     * Settings does under Login Items (`launchctl print-disabled`).
     */
    public function isLaunchAgentDisabled(string $label): bool
    {
        $result = Process::timeout(5)->run(['launchctl', 'print-disabled', 'gui/'.posix_getuid()]);

        return (bool) preg_match('/"'.preg_quote($label, '/').'"\s*=>\s*(disabled|true)\b/', $result->output());
    }

    /**
     * Turn the LaunchAgent $label on again, if the user had turned it off.
     */
    public function enableLaunchAgent(string $label): void
    {
        Process::timeout(5)->run(['launchctl', 'enable', 'gui/'.posix_getuid().'/'.$label]);
    }

    /**
     * Whether $application (the bundle name, without `.app`) is in one of
     * the folders of config dockyard.application_paths. `~` stands for the
     * user's home, where JetBrains Toolbox and some downloads install apps.
     */
    public function hasApplication(string $application): bool
    {
        foreach (config('dockyard.application_paths') as $folder) {
            $folder = preg_replace('/^~(?=\/|$)/', HomeDirectory::user(), $folder);

            if (is_dir("{$folder}/{$application}.app")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Open $path with the editor's command, or with its macOS application
     * when the command is not on the PATH or does not finish in time. The
     * desktop app does not inherit
     * the shell PATH, so the command is looked up in config dockyard.editor_paths.
     *
     * @throws DockyardException when the editor is not installed
     */
    public function openInEditor(string $path, Editor $editor): void
    {
        $editorPath = implode(PATH_SEPARATOR, config('dockyard.editor_paths'));

        if ($this->succeeds([$editor->value, $path], self::OPEN_TIMEOUT, environment: ['PATH' => $editorPath])) {
            return;
        }

        if (! $this->openWith($editor->application(), $path)) {
            throw new DockyardException(':application is not installed. Choose another editor in Settings.', ['application' => $editor->label()]);
        }
    }

    /**
     * Open a window or a tab of $terminal in $path.
     *
     * @throws DockyardException when the terminal is not installed or `open` does not finish in time
     */
    public function openTerminal(string $path, Terminal $terminal): void
    {
        if ($this->run(['open', ...$terminal->openArguments($path)], self::OPEN_TIMEOUT)->failed()) {
            throw new DockyardException(':application is not installed. Choose another terminal in Settings.', ['application' => $terminal->label()]);
        }
    }
}
