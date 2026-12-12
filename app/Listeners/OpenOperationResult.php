<?php

namespace App\Listeners;

use App\Desktop\MainWindow;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationType;
use App\Events\OperationNotificationClicked;

/**
 * Open the main window where the result of the operation shows: the
 * project's Activity tab (its page, for a thumbnail), the add-on's panel,
 * the projects for the launch, or the settings.
 */
class OpenOperationResult
{
    public function __construct(private readonly MainWindow $window) {}

    public function handle(OperationNotificationClicked $event): void
    {
        $key = OperationKey::tryParse((string) $event->reference);

        $this->window->open(match ($key?->type) {
            OperationType::Project => route('projects.show', ['slug' => $key->subject, 'tab' => 'activity']),
            OperationType::Thumbnail => route('projects.show', ['slug' => $key->subject]),
            OperationType::Addon => route('addons.index', ['addon' => $key->subject]),
            OperationType::Launch, null => route('projects.index'),
            default => route('settings'),
        });
    }
}
