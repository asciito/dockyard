<?php

namespace App\Livewire\Projects;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Support\LinkPreview;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\PicksFolder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The dialog that registers at once the subfolders of a folder that have
 * their own compose file (patrones.md#importar-una-carpeta). Choosing them
 * is the confirmation of their compose files. What it
 * registers is worked out here again from the folder, never taken from
 * what the browser sends back: a chosen path only counts if it is one of
 * the subfolders that can be imported.
 */
class Import extends Component
{
    use InteractsWithDesktop;
    use PicksFolder;

    /** Opens the dialog. */
    public const OPEN = 'import-projects';

    public bool $importing = false;

    /** @var list<string> the chosen subfolders */
    public array $chosen = [];

    #[On(self::OPEN)]
    public function open(): void
    {
        $this->reset('path', 'chosen');
        $this->resetValidation();
        $this->importing = true;
    }

    protected function folderPickerTitle(): string
    {
        return __('Select the folder with your projects');
    }

    protected function folderRequiredMessage(): string
    {
        return __('Choose the folder with your projects.');
    }

    protected function folderPicked(): void
    {
        $this->updatedPath();
    }

    /**
     * A new folder chooses every subfolder that can be imported, or says
     * why it cannot be read.
     */
    public function updatedPath(): void
    {
        $this->chosen = $this->checkFolder(submitting: false)
            ? array_map(fn (LinkPreview $preview) => $preview->path, $this->ready())
            : [];
    }

    /**
     * Register each chosen subfolder in the background, as its own
     * operation with its provisional card.
     */
    public function import(): void
    {
        if (! $this->checkFolder(submitting: true)) {
            return;
        }

        $chosen = array_filter($this->ready(), fn (LinkPreview $preview) => in_array($preview->path, $this->chosen, true));

        if ($chosen === []) {
            return;
        }

        $this->importing = false;

        foreach ($chosen as $preview) {
            $this->operate(OperationKey::project($preview->slug), OperationLabel::Adding, [
                'dockyard:link', '--no-interaction', '--', $preview->path,
            ], subject: $preview->slug);
        }

        $this->dispatch(Index::CHANGED);
    }

    public function render(): View
    {
        $previews = $this->importing ? $this->previews() : [];
        $ready = array_filter($previews, fn (LinkPreview $preview) => $preview->importBlocker() === null);

        return view('livewire.projects.import', [
            'rows' => array_map(fn (LinkPreview $preview) => $this->row($preview), $previews),
            'readyCount' => count($ready),
            'chosenCount' => count(array_filter($ready, fn (LinkPreview $preview) => in_array($preview->path, $this->chosen, true))),
            'scanned' => $this->folder() !== '' && is_dir($this->folder()),
        ]);
    }

    /**
     * A subfolder as the list shows it: what it is, or why it cannot be
     * imported and what to do.
     *
     * @return array{path: string, name: string, ready: bool, badge: ?string, description: string}
     */
    private function row(LinkPreview $preview): array
    {
        $blocker = $preview->importBlocker();

        return [
            'path' => $preview->path,
            'name' => basename($preview->path),
            'ready' => $blocker === null,
            'badge' => match ($blocker) {
                'registered' => __('Already registered'),
                'name' => __('Name in use'),
                'compose' => __('Compose file not valid'),
                default => null,
            },
            'description' => match ($blocker) {
                'registered' => __('It is already the project :slug.', ['slug' => $preview->registered?->slug]),
                'name' => __('Another folder, an add-on or Dockyard uses :slug. Add it with another name.', ['slug' => $preview->slug]),
                'compose' => $preview->report?->errors[0]?->localized() ?? '',
                default => implode(' · ', [
                    $preview->stack?->label() ?? '',
                    basename((string) $preview->report?->file),
                    $preview->domain(),
                ]),
            },
        ];
    }

    /**
     * The subfolders with a compose file.
     *
     * @return list<LinkPreview>
     */
    private function previews(): array
    {
        $folder = $this->folder();

        return $folder !== '' && is_dir($folder) ? app(Dockyard::class)->importable($folder) : [];
    }

    /**
     * The subfolders that can be imported.
     *
     * @return list<LinkPreview>
     */
    private function ready(): array
    {
        return array_values(array_filter($this->previews(), fn (LinkPreview $preview) => $preview->importBlocker() === null));
    }

    /**
     * Check the folder, with its error on the field. Returns whether it
     * can be read.
     */
    private function checkFolder(bool $submitting): bool
    {
        $this->resetValidation();

        $validator = Validator::make(['path' => trim($this->path)], $this->folderRules($submitting), $this->folderMessages());

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());

            return false;
        }

        return $this->checkFolderExists();
    }
}
