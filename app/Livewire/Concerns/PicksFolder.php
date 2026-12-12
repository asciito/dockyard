<?php

namespace App\Livewire\Concerns;

use Native\Desktop\Dialog;

/**
 * The «Folder» field of the dialogs that register projects: the path as
 * typed or chosen with «Browse…», and the rules it has to meet
 * (patrones.md#formularios-y-validación). Used with InteractsWithDesktop.
 */
trait PicksFolder
{
    public string $path = '';

    /** The title of the native picker. */
    abstract protected function folderPickerTitle(): string;

    /** What to say when the form is sent without a folder. */
    abstract protected function folderRequiredMessage(): string;

    /** What to do once the picker has set the path. */
    abstract protected function folderPicked(): void;

    public function browse(): void
    {
        if (! $this->runningInNativeApp()) {
            $this->notify(__('The native picker is only available inside the app. Type the path by hand.'), 'info');

            return;
        }

        $folder = Dialog::new()->title($this->folderPickerTitle())->folders()->button(__('Select'))->open();

        if (is_string($folder) && $folder !== '') {
            $this->path = $folder;
            $this->folderPicked();
        }
    }

    /**
     * The rules of the path as the server accepts it: an absolute one, of a
     * sensible length, and required only when the form is sent.
     *
     * @return array<string, list<string>>
     */
    protected function folderRules(bool $submitting): array
    {
        return [
            'path' => [$submitting ? 'required' : 'nullable', 'string', 'max:4096', 'starts_with:/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function folderMessages(): array
    {
        return [
            'path.required' => $this->folderRequiredMessage(),
            'path.max' => __('The path is too long.'),
            'path.starts_with' => __('Type the full path of the folder, starting at /.'),
        ];
    }

    /**
     * Put on the field that the folder does not exist. Returns whether it does.
     */
    protected function checkFolderExists(): bool
    {
        if ($this->folder() !== '' && ! is_dir($this->folder())) {
            $this->addError('path', __('The folder does not exist.'));

            return false;
        }

        return true;
    }

    /**
     * The folder as typed, without spaces around it nor a trailing slash.
     * Empty when it is not an absolute path: a relative one would be read
     * from the app's own working directory.
     */
    protected function folder(): string
    {
        $path = rtrim(trim($this->path), '/');

        return str_starts_with($path, '/') ? $path : '';
    }
}
