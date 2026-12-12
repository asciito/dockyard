<?php

use App\Desktop\MainWindow;
use App\Desktop\OperationNotifier;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Settings;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Events\OperationNotificationClicked;
use Native\Desktop\Facades\Notification;

beforeEach(function () {
    $this->fakeDocker();
    $this->linked('shop');
    $this->notifier = app(OperationNotifier::class);
    $this->travel(1)->seconds();
});

test('an operation launched from the app is announced once when the window is not in front', function () {
    finishLaunched(OperationKey::project('shop'), true);
    expectAnnouncement('Se inició shop', reference: 'project:shop');

    $this->notifier->announceFinished();
    $this->notifier->announceFinished();
});

test('the announcement is written in the language chosen when the operation ends', function () {
    app(Settings::class)->update(['locale' => 'en']);
    finishLaunched(OperationKey::project('shop'), true);
    expectAnnouncement('Started shop');

    $this->notifier->announceFinished();
});

test('a failed operation is announced with its reason', function () {
    finishLaunched(OperationKey::project('shop'), false, new Message('Port 8080 is already allocated.'));
    expectAnnouncement('No se pudo iniciar shop', message: 'Port 8080 is already allocated.');

    $this->notifier->announceFinished();
});

test('a launch that started everything is not announced', function () {
    finishLaunched(OperationKey::launch(), true, label: OperationLabel::StartingDockyard);
    Notification::shouldReceive('title')->never();

    $this->notifier->announceFinished();
});

test('a launch that did not start everything is announced with what failed', function () {
    finishLaunched(OperationKey::launch(), false, new Message('Could not start :names.', ['names' => 'shop, cache']), label: OperationLabel::StartingDockyard);
    expectAnnouncement('No se pudo iniciar todo al abrir Dockyard', message: 'No se iniciaron shop, cache.', reference: 'launch');

    $this->notifier->announceFinished();
});

test('nothing is announced while the window is in front', function () {
    $this->expectMainWindowOpened();
    app(MainWindow::class)->open();
    app(MainWindow::class)->focused(true);
    finishLaunched(OperationKey::project('shop'), true);
    Notification::shouldReceive('title')->never();

    $this->notifier->announceFinished();
});

test('nothing is announced for an operation launched from the terminal, cancelled or ended before', function (Closure $write) {
    $write();
    Notification::shouldReceive('title')->never();

    $this->notifier->announceFinished();
})->with([
    'from the terminal' => fn () => writeState(OperationKey::project('shop'), OperationState::started(OperationLabel::Starting)->finished(true)),
    'cancelled' => fn () => writeState(OperationKey::project('shop'), OperationState::started(OperationLabel::Starting, notify: true)->cancel()),
    'ended before the supervisor started' => fn () => writeState(OperationKey::project('shop'), OperationState::started(OperationLabel::Starting, notify: true)->finished(true), finishedAgo: 5),
]);

test('a new run of an operation already announced is announced too', function () {
    expectAnnouncement('Se inició shop', reference: 'project:shop', times: 2);

    finishLaunched(OperationKey::project('shop'), true);
    $this->notifier->announceFinished();
    $this->notifier->announceFinished();

    $this->travel(1)->seconds();
    finishLaunched(OperationKey::project('shop'), true);
    $this->notifier->announceFinished();
    $this->notifier->announceFinished();
});

test('an operation whose file is gone is forgotten, so a run in the same second is announced', function () {
    expectAnnouncement('Se inició shop', reference: 'project:shop', times: 2);

    finishLaunched(OperationKey::project('shop'), true);
    $this->notifier->announceFinished();

    unlink(app(Paths::class)->operation(OperationKey::project('shop')->fileName()));
    $this->notifier->announceFinished();

    finishLaunched(OperationKey::project('shop'), true);
    $this->notifier->announceFinished();
});

/**
 * What the notifier keeps in memory cannot be seen from outside, so this
 * test reads it: the supervisor lives as long as the app does.
 */
test('only the last run of each operation is kept in memory', function () {
    $this->expectMainWindowOpened();
    app(MainWindow::class)->open();
    app(MainWindow::class)->focused(true);

    foreach (range(1, 3) as $run) {
        finishLaunched(OperationKey::project('shop'), true);
        $this->notifier->announceFinished();
        $this->travel(1)->seconds();
    }

    expect((fn () => $this->seen)->call($this->notifier))->toHaveCount(1);
});

function writeState(OperationKey $key, OperationState $state, int $finishedAgo = 0): void
{
    if ($finishedAgo > 0) {
        test()->travel(-$finishedAgo)->seconds();
        $state = $state->finished((bool) $state->successful, $state->message, $state->warnings);
        test()->travel($finishedAgo)->seconds();
    }

    JsonFile::write(app(Paths::class)->operation($key->fileName()), $state->toArray());
}

/**
 * @param  list<Message>  $warnings
 */
function finishLaunched(OperationKey $key, bool $successful, ?Message $message = null, array $warnings = [], OperationLabel $label = OperationLabel::Starting): void
{
    writeState($key, OperationState::started($label, notify: true));
    app(Operations::class)->finish($key, $successful, $message, $warnings);
}

function expectAnnouncement(string $title, ?string $message = null, ?string $reference = null, int $times = 1): void
{
    Notification::shouldReceive('title')->times($times)->with($title)->andReturnSelf();
    Notification::shouldReceive('reference')->times($times)->with($reference ?? Mockery::any())->andReturnSelf();
    Notification::shouldReceive('event')->times($times)->with(OperationNotificationClicked::class)->andReturnSelf();
    $message === null
        ? Notification::shouldReceive('message')->never()
        : Notification::shouldReceive('message')->times($times)->with($message)->andReturnSelf();
    Notification::shouldReceive('show')->times($times);
}
