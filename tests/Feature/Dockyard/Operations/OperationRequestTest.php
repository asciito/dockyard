<?php

use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\OperationRequest;
use App\Models\Project;

test('a service operation runs the service command on its project', function (OperationLabel $label, string $action) {
    expect(OperationRequest::serviceCommand('shop', 'db', $label))->toBe(['dockyard:service', '--', $action, 'db', 'shop']);
})->with([
    [OperationLabel::StartingService, 'start'],
    [OperationLabel::StoppingService, 'stop'],
    [OperationLabel::RestartingService, 'restart'],
]);

test('a label that is not of a service has no service command', function () {
    OperationRequest::serviceCommand('shop', 'db', OperationLabel::Starting);
})->throws(InvalidArgumentException::class);

test('a project no one asked for starts leaving out what the user stopped', function () {
    $project = Project::factory()->make(['slug' => 'shop']);

    expect(OperationRequest::project($project)->command)->toBe(['dockyard:resume', '--', 'shop']);
});
