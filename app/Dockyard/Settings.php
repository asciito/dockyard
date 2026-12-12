<?php

namespace App\Dockyard;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Host\Editor;
use App\Dockyard\Host\Terminal;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\Log;

/**
 * The user's settings, saved in ~/.dockyard/config.json. Every key has a
 * default (config dockyard.defaults); keys that are not among them are
 * ignored when reading and when saving. Each setting is read through its
 * own typed method, so a mistyped key fails instead of reading as null.
 *
 * The mode of the container runtime and the Dockyard machine (`runtime`,
 * `machine`) change only through the machine (useMachine(), forgetMachine()),
 * and the end of the setup assistant only through completeOnboarding(),
 * never through update().
 *
 * A save reads config.json and writes it back under a lock, so two
 * processes saving at once (Preferences and an operation that changes the
 * mode) never undo each other's keys. Reads are kept per instance while
 * config.json stays the same file: every save replaces it with a new one,
 * so a long-lived instance (the supervisor) still sees what other
 * processes save.
 *
 * @phpstan-type MachineSettings array{cpu: int, memory: int, disk: int, mounts: list<string>}
 * @phpstan-type SettingValues array{http_port: int, https_port: int, start_router_on_launch: bool, teardown_on_quit: bool, https_by_default: bool, expose_to_network: bool, editor: string|null, terminal: string|null, database_client: string|null, thumbnail_interval: int, locale: string, runtime: string, machine: MachineSettings|null, onboarding_completed_at: string|null}
 */
final class Settings
{
    /**
     * Settings that only the app changes, each through its own method:
     * neither update() nor `dockyard config` touches them.
     */
    public const APP_ONLY = ['runtime', 'machine', 'onboarding_completed_at'];

    /** Settings that are whole numbers. */
    private const NUMBERS = ['http_port', 'https_port', 'thumbnail_interval'];

    /** Settings that are switches: true or false. */
    public const SWITCHES = ['start_router_on_launch', 'teardown_on_quit', 'https_by_default', 'expose_to_network'];

    /**
     * Settings the router publishes: changing one rewrites every site and,
     * while the router runs, recreates it.
     */
    public const ROUTER_SETTINGS = ['http_port', 'https_port', 'expose_to_network'];

    /**
     * How long a save waits for another one to finish. Saves take
     * milliseconds: past this the holder is stuck, and the save goes ahead
     * without the lock rather than being lost.
     */
    private const int LOCK_WAIT_MILLISECONDS = 2000;

    /**
     * What all() last returned, and the file it was read from.
     *
     * @var array{file: list<int>|null, settings: SettingValues}|null
     */
    private ?array $read = null;

    /**
     * @param  array<string, mixed>  $defaults  every setting with its default value (config dockyard.defaults)
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly array $defaults,
    ) {}

    /**
     * Every setting: the saved value, or the default when there is none.
     *
     * @return SettingValues
     */
    public function all(): array
    {
        $file = $this->fileIdentity();

        if ($this->read === null || $this->read['file'] !== $file) {
            $this->read = ['file' => $file, 'settings' => $this->readFile()];
        }

        return $this->read['settings'];
    }

    /**
     * Host port the router publishes for HTTP.
     */
    public function httpPort(): int
    {
        return (int) $this->value('http_port');
    }

    /**
     * Host port the router publishes for HTTPS.
     */
    public function httpsPort(): int
    {
        return (int) $this->value('https_port');
    }

    /**
     * Host ports the router publishes: projects and add-ons cannot use them.
     *
     * @return list<int>
     */
    public function routerPorts(): array
    {
        return [$this->httpPort(), $this->httpsPort()];
    }

    /**
     * The editor the user chose, or null when they chose none. A value that
     * is not on the list (an edited config.json) counts as none.
     */
    public function editor(): ?Editor
    {
        return Editor::tryFrom((string) $this->value('editor'));
    }

    /**
     * The terminal the user chose, or null when they chose none.
     */
    public function terminal(): ?Terminal
    {
        return Terminal::tryFrom((string) $this->value('terminal'));
    }

    /**
     * The database client the user chose, or null when they chose none.
     */
    public function databaseClient(): ?DatabaseClient
    {
        return DatabaseClient::tryFrom((string) $this->value('database_client'));
    }

    /**
     * The language chosen for the interface. A value that is not on the list
     * (an edited config.json) falls back to the default, Auto.
     */
    public function locale(): Locale
    {
        return Locale::tryFrom((string) $this->value('locale')) ?? Locale::DEFAULT;
    }

    /**
     * Whose Docker Dockyard uses. A value that is not on the list (an edited
     * config.json) falls back to the default, the user's.
     */
    public function runtimeMode(): RuntimeMode
    {
        return RuntimeMode::tryFrom((string) $this->value('runtime')) ?? RuntimeMode::DEFAULT;
    }

    /**
     * The resources the Dockyard machine was created with, or null when
     * there is none (or config.json lost them).
     */
    public function machineResources(): ?Resources
    {
        $machine = $this->value('machine');

        return Resources::fromSettings(is_array($machine) ? $machine : null);
    }

    /**
     * The folders the Dockyard machine shares with its containers, as it was
     * created, or none when there is no machine.
     *
     * @return list<string>
     */
    public function machineMounts(): array
    {
        $mounts = $this->value('machine')['mounts'] ?? [];

        return is_array($mounts) ? array_values(array_filter($mounts, is_string(...))) : [];
    }

    /**
     * Use the Dockyard machine, created with $resources and sharing $mounts.
     *
     * @param  list<string>  $mounts
     */
    public function useMachine(Resources $resources, array $mounts): void
    {
        $this->write(['runtime' => RuntimeMode::Managed->value, 'machine' => [...$resources->toSettings(), 'mounts' => $mounts]]);
    }

    /**
     * Use $mode, keeping the Dockyard machine there is: the user's Docker
     * leaves it created, and going back to it needs no new one.
     */
    public function useRuntime(RuntimeMode $mode): void
    {
        $this->write(['runtime' => $mode->value]);
    }

    /**
     * Go back to the user's Docker and forget the Dockyard machine.
     */
    public function forgetMachine(): void
    {
        $this->write(['runtime' => RuntimeMode::External->value, 'machine' => null]);
    }

    /**
     * Whether the setup assistant was completed on this installation.
     */
    public function onboardingCompleted(): bool
    {
        return is_string($this->value('onboarding_completed_at'));
    }

    /**
     * Remember that the setup assistant was completed, so it does not open again.
     */
    public function completeOnboarding(): void
    {
        $this->write(['onboarding_completed_at' => now()->toIso8601String()]);
    }

    /**
     * Whether the app starts the router when it opens.
     */
    public function startRouterOnLaunch(): bool
    {
        return (bool) $this->value('start_router_on_launch');
    }

    /**
     * Whether quitting the app stops every project, the add-ons and the router.
     */
    public function teardownOnQuit(): bool
    {
        return (bool) $this->value('teardown_on_quit');
    }

    /**
     * Whether a newly registered project gets HTTPS.
     */
    public function httpsByDefault(): bool
    {
        return (bool) $this->value('https_by_default');
    }

    /**
     * Whether the router listens on every interface instead of loopback only.
     */
    public function exposeToNetwork(): bool
    {
        return (bool) $this->value('expose_to_network');
    }

    /**
     * Minutes between thumbnail refreshes; 0 turns them off.
     */
    public function thumbnailInterval(): int
    {
        return (int) $this->value('thumbnail_interval');
    }

    /**
     * Save $values over the current settings and return all of them, after
     * check(); nothing is saved when a value is refused.
     *
     * @param  array<string, mixed>  $values  keys that are not settings are ignored
     * @return SettingValues
     *
     * @throws DockyardException
     */
    public function update(array $values): array
    {
        return $this->write($this->check($values));
    }

    /**
     * $values as update() would save them, without saving anything. Ports
     * and the thumbnail interval must be whole numbers in range, the
     * switches are cast to booleans, and the editor, the terminal, the
     * database client and the locale must be one of their enum's cases.
     *
     * @param  array<string, mixed>  $values  keys that are not settings are dropped
     * @return array<string, mixed>
     *
     * @throws DockyardException when a value is refused
     */
    public function check(array $values): array
    {
        $values = array_diff_key(array_intersect_key($values, $this->defaults), array_flip(self::APP_ONLY));

        foreach (self::NUMBERS as $setting) {
            if (array_key_exists($setting, $values)) {
                $values[$setting] = $this->wholeNumber($setting, $values[$setting]);
            }
        }

        foreach (['http_port', 'https_port'] as $port) {
            if (isset($values[$port])) {
                if ($values[$port] < 1 || $values[$port] > 65535) {
                    throw new DockyardException('The :setting must be between 1 and 65535.', ['setting' => $port]);
                }
            }
        }

        if (isset($values['http_port']) || isset($values['https_port'])) {
            $this->ensureDistinctPorts([...$this->all(), ...$values]);
        }

        if (isset($values['thumbnail_interval'])) {
            if ($values['thumbnail_interval'] < 0 || $values['thumbnail_interval'] > 1440) {
                throw new DockyardException('The thumbnail_interval must be between 0 and 1440 minutes.');
            }
        }

        $choices = ['editor' => Editor::class, 'terminal' => Terminal::class, 'database_client' => DatabaseClient::class, 'locale' => Locale::class];

        foreach ($choices as $setting => $enum) {
            if (isset($values[$setting]) && $enum::tryFrom((string) $values[$setting]) === null) {
                $options = implode(', ', array_column($enum::cases(), 'value'));

                throw new DockyardException('The :setting must be one of: :options.', ['setting' => $setting, 'options' => $options]);
            }
        }

        foreach (self::SWITCHES as $flag) {
            if (array_key_exists($flag, $values)) {
                $values[$flag] = (bool) $values[$flag];
            }
        }

        return $values;
    }

    /**
     * $value as an integer: an int, or digits with an optional leading minus
     * (the range checks refuse the negatives). Anything else, also digits
     * with spaces around them, is refused rather than cast, so "80abc" never
     * saves 80.
     *
     * @throws DockyardException
     */
    private function wholeNumber(string $setting, mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/D', $value) === 1) {
            return (int) $value;
        }

        throw new DockyardException('The :setting must be a whole number.', ['setting' => $setting]);
    }

    /**
     * Refuse $settings when the router would publish HTTP and HTTPS on the
     * same port.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws DockyardException
     */
    private function ensureDistinctPorts(array $settings): void
    {
        if ($settings['http_port'] === $settings['https_port']) {
            throw new DockyardException('The http_port and the https_port must be different.');
        }
    }

    /**
     * Save $values, already checked, over the current settings. A port is
     * checked again against what config.json holds under the lock, since
     * another process may have saved the other port since update() looked.
     *
     * @param  array<string, mixed>  $values
     * @return SettingValues
     *
     * @throws DockyardException
     */
    private function write(array $values): array
    {
        $lock = FileLock::acquire($this->paths->settingsLock(), self::LOCK_WAIT_MILLISECONDS, inherited: false);

        if ($lock === null) {
            Log::warning('Saving the settings without their lock: another save has held it for too long.', ['lock' => $this->paths->settingsLock()]);
        }

        try {
            $settings = array_replace($this->readFile(), $values);

            if (isset($values['http_port']) || isset($values['https_port'])) {
                $this->ensureDistinctPorts($settings);
            }

            JsonFile::write($this->paths->config(), $settings);
        } finally {
            $this->read = null;
            $lock?->release();
        }

        return $settings;
    }

    /**
     * Every setting as config.json holds it now, without the kept copy.
     *
     * @return SettingValues
     */
    private function readFile(): array
    {
        $saved = array_intersect_key(JsonFile::read($this->paths->config()), $this->defaults);

        return array_replace($this->defaults, $saved);
    }

    /**
     * What tells this config.json apart from the next one: its inode, which
     * every save changes (it writes a new file and renames it into place),
     * with its size and time for a file changed in place. Null when there
     * is none.
     *
     * @return list<int>|null
     */
    private function fileIdentity(): ?array
    {
        $path = $this->paths->config();
        clearstatcache(true, $path);
        $stat = @stat($path);

        return $stat === false ? null : [$stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime']];
    }

    /**
     * The saved value of $key, or its default. $key is always one of the
     * keys the typed methods above name.
     */
    private function value(string $key): mixed
    {
        return $this->all()[$key];
    }
}
