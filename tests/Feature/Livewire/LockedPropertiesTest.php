<?php

use App\Livewire\Addons;
use App\Livewire\ContainerLogs;
use App\Livewire\Onboarding\Assistant;
use App\Livewire\OperationOutcomes;
use App\Livewire\Projects;
use App\Livewire\Settings;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * What the server decides (the project or add-on a component acts on, the
 * log that is open, what is being removed, what it found on this Mac) is
 * state the browser must not rewrite: a request that changed it would act
 * on something the user never chose. Each of those properties is locked,
 * and Livewire refuses to update a locked property.
 */

const SERVER_DECIDED_PROPERTIES = [
    Addons\Index::class => ['databaseClient', 'operationLogKey'],
    Addons\Manage::class => ['addon', 'databaseClient'],
    Addons\Manage\Connection::class => ['addon'],
    Addons\Manage\Settings::class => ['addon'],
    Addons\OpenInClient::class => ['pending', 'client'],
    Assistant::class => ['step', 'checking', 'reopened', 'found', 'install', 'checks', 'limits', 'installSkipped', 'installing'],
    ContainerLogs::class => ['project', 'addon', 'router', 'label', 'maxHeight'],
    OperationOutcomes::class => ['watching'],
    Projects\Index::class => ['operationLogKey'],
    Projects\Show::class => ['slug', 'renamedTo'],
    Projects\Show\Activity::class => ['slug'],
    Projects\Show\Caddy::class => ['slug'],
    Projects\Show\Compose::class => ['slug'],
    Projects\Show\Overview::class => ['slug'],
    Projects\Show\Services::class => ['slug', 'editing'],
    Projects\Show\Sharing::class => ['slug'],
    Settings\ContainerRuntime::class => ['machine', 'folders'],
    Settings\Environment::class => ['environment', 'operationLogKey'],
    Settings\LeftoverVolumes::class => ['volumes', 'checkedAt', 'dockerAnswered', 'removing', 'operationLogKey'],
    Settings\Maintenance::class => ['operationLogKey'],
    Settings\Preferences::class => ['loaded'],
];

test('every property the server decides is locked', function () {
    $unlocked = [];

    foreach (SERVER_DECIDED_PROPERTIES as $component => $properties) {
        foreach ($properties as $property) {
            if ((new ReflectionProperty($component, $property))->getAttributes(Locked::class) === []) {
                $unlocked[] = "{$component}::\${$property}";
            }
        }
    }

    expect($unlocked)->toBe([]);
});

test('a locked property cannot be changed from the browser', function () {
    $this->fakeDocker();
    $this->linked('shop');
    $this->linked('blog');

    Livewire::test(Projects\Show::class, ['slug' => 'shop'])->set('slug', 'blog');
})->throws(CannotUpdateLockedPropertyException::class);
