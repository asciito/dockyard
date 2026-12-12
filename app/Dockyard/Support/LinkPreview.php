<?php

namespace App\Dockyard\Support;

use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Detection\DetectedStack;
use App\Models\Project;

/**
 * What registering a folder would do, worked out before anything is
 * written: the name and slug it gets, its stack and compose file, and what
 * stands in the way. ProjectLinker::preview() makes it; the app's add
 * dialog, `dockyard:check` and `dockyard:link` read it.
 */
final readonly class LinkPreview
{
    /**
     * @param  string  $path  the folder, normalized
     * @param  string  $name  the display name it would be registered with
     * @param  string  $slug  the slug it would be registered with: a registered folder keeps its own
     * @param  DetectedStack|null  $stack  null when the folder does not exist
     * @param  ComposeReport|null  $report  the folder's own compose file; null when the folder does not exist
     * @param  array<string, list<int>>  $freedPorts  host ports the override frees, by service
     * @param  Project|null  $registered  the project already registered for this folder
     * @param  bool  $changesRegisteredSlug  the name given would change the slug of the registered folder, which only a rename does
     * @param  string|null  $conflict  the folder of another project registered with the same slug
     * @param  bool  $reserved  Dockyard uses the slug itself
     * @param  bool  $takenByAddon  an add-on has the slug as its name
     * @param  bool  $generatesCompose  the folder has no compose file, so Dockyard generates one
     * @param  bool  $needsCompose  the folder has no compose file and Dockyard has none for its stack, so it cannot be registered
     */
    public function __construct(
        public string $path,
        public string $name,
        public string $slug,
        public ?DetectedStack $stack,
        public ?ComposeReport $report,
        public array $freedPorts,
        public ?Project $registered,
        public bool $changesRegisteredSlug,
        public ?string $conflict,
        public bool $reserved,
        public bool $takenByAddon,
        public bool $generatesCompose,
        public bool $needsCompose,
    ) {}

    public function domain(): string
    {
        return LocalDomain::for($this->slug);
    }

    public function folderExists(): bool
    {
        return $this->report !== null;
    }

    /**
     * Whether registering it updates the folder's entry instead of adding one.
     */
    public function relinks(): bool
    {
        return $this->registered !== null;
    }

    /**
     * Why it cannot be registered with the other folders of an import, or
     * null when it can: `registered` (it already is), `name` (another
     * folder, an add-on or Dockyard uses its slug) or `compose` (its
     * compose file is not valid).
     */
    public function importBlocker(): ?string
    {
        return match (true) {
            $this->relinks() => 'registered',
            $this->conflict !== null || $this->reserved || $this->takenByAddon => 'name',
            $this->report !== null && ! $this->report->isValid() => 'compose',
            default => null,
        };
    }

    /**
     * The same preview, with its slug taken by the folder in $path.
     */
    public function takenBy(string $path): self
    {
        return new self(
            path: $this->path,
            name: $this->name,
            slug: $this->slug,
            stack: $this->stack,
            report: $this->report,
            freedPorts: $this->freedPorts,
            registered: $this->registered,
            changesRegisteredSlug: $this->changesRegisteredSlug,
            conflict: $path,
            reserved: $this->reserved,
            takenByAddon: $this->takenByAddon,
            generatesCompose: $this->generatesCompose,
            needsCompose: $this->needsCompose,
        );
    }

    /**
     * Whether the user is asked before registering it with its own compose
     * file: only the first time.
     */
    public function needsComposeConfirmation(): bool
    {
        return $this->report?->file !== null && $this->registered === null;
    }
}
