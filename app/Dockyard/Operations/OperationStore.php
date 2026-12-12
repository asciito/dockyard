<?php

namespace App\Dockyard\Operations;

use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;

/**
 * The state files of the operations, ~/.dockyard/state/<file>.json, as
 * written: it never checks whether their process is alive (Operations
 * does). It also remembers the operations this process forgot, so their
 * result is not written back.
 */
class OperationStore
{
    /**
     * Keys this process forgot (forget()), by value.
     *
     * @var array<string, true>
     */
    private array $forgotten = [];

    public function __construct(
        private readonly Paths $paths,
    ) {}

    /**
     * The operation's state as written, without checking whether its
     * process is alive.
     */
    public function read(OperationKey $key): OperationState
    {
        return OperationState::fromArray(JsonFile::read($this->file($key)));
    }

    public function write(OperationKey $key, OperationState $state): void
    {
        JsonFile::write($this->file($key), $state->toArray());
    }

    /**
     * Whether this process forgot the operation (forget()).
     */
    public function wasForgotten(OperationKey $key): bool
    {
        return isset($this->forgotten[$key->value()]);
    }

    /**
     * The key of every operation with a state file. Files whose name is not
     * a key are ignored.
     *
     * @return list<OperationKey>
     */
    public function keys(): array
    {
        $keys = [];

        foreach (glob($this->paths->stateFiles()) ?: [] as $file) {
            $key = OperationKey::fromFileName(basename($file, '.json'));

            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Delete the operation's state file and remember, for this process, that
     * it was forgotten.
     */
    public function forget(OperationKey $key): void
    {
        $this->forgotten[$key->value()] = true;

        @unlink($this->file($key));
    }

    private function file(OperationKey $key): string
    {
        return $this->paths->operation($key->fileName());
    }
}
