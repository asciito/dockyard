<?php

use App\Http\Controllers\ThumbnailController;
use App\Http\Middleware\EnsureOnboardingIsCompleted;
use App\Http\Middleware\EnsureRegistryIsReadable;
use App\Livewire\Addons\Index as Addons;
use App\Livewire\Gallery;
use App\Livewire\MenuBar\Panel as MenuBarPanel;
use App\Livewire\Onboarding\Assistant;
use App\Livewire\Projects\Index;
use App\Livewire\Projects\Show;
use App\Livewire\RegistryRecovery;
use App\Livewire\Settings;
use Illuminate\Support\Facades\Route;

// The sections of the main window, while the registry database can be read
// and once the setup assistant is completed.
Route::middleware([EnsureRegistryIsReadable::class, EnsureOnboardingIsCompleted::class])->group(function (): void {
    Route::livewire('/', Index::class)->name('projects.index');
    Route::livewire('/projects/{slug}', Show::class)->name('projects.show')->where('slug', '[a-z0-9-]+');
    Route::livewire('/addons', Addons::class)->name('addons.index');
    Route::livewire('/settings', Settings::class)->name('settings');
});

Route::livewire('/recovery', RegistryRecovery::class)->name('registry.recovery');
Route::livewire('/setup', Assistant::class)->name('onboarding');
Route::livewire('/menubar', MenuBarPanel::class)->name('menubar');
Route::get('/thumbnails/{slug}', ThumbnailController::class)->name('thumbnails.show')->where('slug', '[a-z0-9-]+');

// Every UI library component in its states, for building them and for the browser tests.
if (app()->environment(['local', 'testing'])) {
    Route::livewire('/gallery', Gallery::class)->name('gallery');
}
