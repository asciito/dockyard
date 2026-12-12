<?php

namespace App\Livewire\Projects;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Support\LinkPreview;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\PicksFolder;
use App\Models\Project;
use App\View\InlineCode;
use App\View\PathMask;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The dialog that adds a project: choose a folder, see what Dockyard
 * detects in it and register it (patrones.md#formularios-y-validación).
 * Everything it decides on is worked out here again from the folder and
 * the name, never taken from what the browser sends back. The project is
 * registered in the background, as a provisional card on the list until
 * it is (patrones.md#operación-en-curso, point 10).
 */
class Create extends Component
{
    use InteractsWithDesktop;
    use PicksFolder;

    /** Opens the dialog. */
    public const OPEN = 'add-project';

    public bool $adding = false;

    public string $name = '';

    public bool $overwrite = false;

    /** Whether the dialog that asks before using the folder's own compose file is open. */
    public bool $confirmingCompose = false;

    /**
     * The last preview, and the folder and name it was worked out for. Being
     * private, Livewire forgets them after each request.
     */
    private ?LinkPreview $lastPreview = null;

    private ?string $lastFolder = null;

    private ?string $lastName = null;

    #[On(self::OPEN)]
    public function open(): void
    {
        $this->reset('path', 'name', 'overwrite', 'confirmingCompose');
        $this->resetValidation();
        $this->adding = true;
    }

    protected function folderPickerTitle(): string
    {
        return __('Select the project folder');
    }

    protected function folderRequiredMessage(): string
    {
        return __('Choose the project folder.');
    }

    protected function folderPicked(): void
    {
        $this->inspect();
    }

    public function updatedPath(): void
    {
        $this->inspect();
    }

    public function updatedName(): void
    {
        $this->inspect();
    }

    /**
     * Register the folder in the background. A folder without a compose file
     * gets one generated from its stack, when Dockyard has one for it;
     * one with its own asks first, unless it is already registered. What needs no Docker is checked here, with
     * its error in the dialog.
     */
    public function link(bool $confirmed = false): void
    {
        $preview = $this->inspect(submitting: true);

        // inspect() already put the reason on its field.
        if ($preview === null || ! $preview->folderExists() || $preview->reserved || $preview->takenByAddon) {
            return;
        }

        if ($preview->conflict !== null && ! $this->overwrite) {
            $this->addError('name', __('That name is already registered for another folder. Check “Overwrite” or choose another name.'));

            return;
        }

        if ($preview->needsCompose || ($preview->report?->file !== null && ! $preview->report->isValid())) {
            return;
        }

        if ($preview->needsComposeConfirmation() && ! $confirmed) {
            $this->confirmingCompose = true;

            return;
        }

        $this->confirmingCompose = false;
        $this->adding = false;
        $relink = $preview->relinks();
        $name = trim($this->name);

        $this->operate(OperationKey::project($preview->slug), $relink ? OperationLabel::UpdatingRegistration : OperationLabel::Adding, [
            'dockyard:link',
            '--no-interaction',
            ...($name !== '' ? ["--name={$name}"] : []),
            ...($preview->conflict !== null ? ['--force'] : []),
            '--',
            $this->folder(),
        ], subject: $relink ? null : $preview->slug);

        $this->dispatch(Index::CHANGED);
    }

    public function render(Dockyard $dockyard): View
    {
        $preview = $this->shownPreview();
        $composeFile = $preview?->report?->file !== null ? basename($preview->report->file) : null;

        return view('livewire.projects.create', [
            'preview' => $preview,
            'composeFile' => $composeFile,
            'composeNotice' => $preview !== null && $composeFile !== null ? $this->composeNotice($preview, $composeFile, $dockyard->sharedNetwork()) : null,
            'conflictPath' => $preview?->conflict !== null ? PathMask::mask($preview->conflict) : null,
            'namePlaceholder' => $preview !== null ? basename($preview->path) : __('my-project'),
            'blocked' => $preview === null
                || $preview->reserved
                || $preview->takenByAddon
                || $preview->needsCompose
                || ($composeFile !== null && ! $preview->report->isValid()),
            'confirmTitle' => $preview !== null
                ? __('Add :name with its compose file?', ['name' => $preview->slug])
                : __('Add the project with its compose file'),
            'confirmDescription' => __('Dockyard will use your :file as it is, without generating one. It does not change it.', [
                'file' => $composeFile ?? 'compose',
            ]),
        ]);
    }

    /**
     * What the preview says about the folder's own compose file: it is not
     * changed, and the ports the override frees, if any.
     */
    private function composeNotice(LinkPreview $preview, string $composeFile, string $network): HtmlString
    {
        $freedPorts = collect($preview->freedPorts)
            ->map(fn (array $ports, string $service) => $service.' → '.implode(', ', $ports))
            ->implode('; ');
        $code = ['file' => $composeFile, 'network' => $network];

        return match (true) {
            $preview->relinks() && $freedPorts !== '' => InlineCode::sentence('Your :file is not changed. Dockyard applies an override with the :network network to it and frees the ports the router uses (:ports).', $code, ['ports' => $freedPorts]),
            $preview->relinks() => InlineCode::sentence('Your :file is not changed. Dockyard applies an override with the :network network to it.', $code),
            $freedPorts !== '' => InlineCode::sentence('Dockyard will use your :file as it is, without generating one. It does not change it: it applies an override with the :network network to it and frees the ports the router uses (:ports).', $code, ['ports' => $freedPorts]),
            default => InlineCode::sentence('Dockyard will use your :file as it is, without generating one. It does not change it: it applies an override with the :network network to it.', $code),
        };
    }

    /**
     * Check the folder and the name as they are typed, and again when the
     * form is sent. The name is checked on its own, so a taken one shows
     * its error before there is a folder. Returns the preview, or null
     * when there is nothing to show or the name cannot be used.
     */
    private function inspect(bool $submitting = false): ?LinkPreview
    {
        $this->resetValidation();

        $validator = $this->validator($submitting);

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());

            return null;
        }

        $this->checkFolderExists();

        try {
            $preview = $this->preview();
        } catch (DockyardException $e) {
            $this->addError('name', $e->localized());

            return null;
        }

        if ($preview === null) {
            return null;
        }

        // A registered folder keeps its slug: only “Cambiar dominio” changes it.
        if ($preview->changesRegisteredSlug) {
            $this->addError('name', __('This folder is already registered as :slug. To change its domain, use “Change domain” on the project.', ['slug' => $preview->slug]));

            return null;
        }

        if ($preview->reserved) {
            $this->addError('name', __('Dockyard uses that name. Choose another name.'));
        } elseif ($preview->takenByAddon) {
            $this->addError('name', __('An add-on uses that name. Choose another name.'));
        }

        return $preview;
    }

    /**
     * The folder and the name, as the server accepts them: an absolute path
     * and a name of a sensible length.
     */
    private function validator(bool $submitting): ValidatorContract
    {
        return Validator::make([
            'path' => trim($this->path),
            'name' => trim($this->name),
        ], [
            ...$this->folderRules($submitting),
            'name' => ['nullable', 'string', 'max:'.Project::MAX_NAME_LENGTH],
        ], [
            ...$this->folderMessages(),
            'name.max' => __('Use a name of 255 characters at most.'),
        ]);
    }

    /**
     * The preview the dialog shows: a folder that exists and keeps its slug.
     */
    private function shownPreview(): ?LinkPreview
    {
        if (! $this->adding) {
            return null;
        }

        try {
            $preview = $this->preview();
        } catch (DockyardException) {
            return null;
        }

        return $preview?->folderExists() && ! $preview->changesRegisteredSlug ? $preview : null;
    }

    /**
     * What registering the folder under the name would do. Null while there
     * is neither; a path that is not absolute counts as no folder. Worked out
     * once for the folder and name of the request, which the checks and the
     * view share.
     *
     * @throws DockyardException when the name has no usable characters
     */
    private function preview(): ?LinkPreview
    {
        $folder = $this->folder();
        $name = trim($this->name);

        if ($folder === $this->lastFolder && $name === $this->lastName) {
            return $this->lastPreview;
        }

        $this->lastPreview = null;

        if ($folder !== '' || $name !== '') {
            $this->lastPreview = app(Dockyard::class)->preview($folder, $name);
        }

        $this->lastFolder = $folder;
        $this->lastName = $name;

        return $this->lastPreview;
    }
}
