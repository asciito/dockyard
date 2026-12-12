<?php

use App\Console\CommandTable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * A command built from a signature alone, to feed the table.
 */
function commandWithSignature(string $signature, string $description = ''): Command
{
    return new class($signature, $description) extends Command
    {
        public function __construct(string $signature, string $description)
        {
            $this->signature = $signature;
            $this->description = $description;

            parent::__construct();
        }
    };
}

test('the command tables in the docs match the command signatures', function () {
    $this->artisan('docs:commands --check')->assertSuccessful();
});

it('lists the commands of the dockyard script in the manual and the rest in the architecture', function () {
    $table = fn (string $path) => Str::between((string) file_get_contents(base_path($path)), CommandTable::START, CommandTable::END);

    foreach (['docs/manual/cli.md', 'docs/en/manual/cli.md'] as $manual) {
        expect($table($manual))
            ->toContain('| `dockyard link ', '| `dockyard up ')
            ->not->toContain('dockyard:', 'dockyard supervise', 'dockyard watchdog');
    }

    foreach (['docs/arquitectura/cli.md', 'docs/en/architecture/cli.md'] as $architecture) {
        expect($table($architecture))
            ->toContain('| `dockyard:supervise', '| `dockyard:watchdog', '| `dockyard:install-cli')
            ->not->toContain('dockyard:link', 'dockyard:up ');
    }
});

it('writes the header it is given and the commands as typed', function () {
    $commands = [
        'dockyard:up' => commandWithSignature('dockyard:up {slug?} {--cwd=}'),
        'dockyard:link' => commandWithSignature('dockyard:link {path?} {--name=}', 'Register a folder'),
    ];

    $markdown = implode("\n", [
        CommandTable::START,
        '| Comando | Qué hace |',
        '|---|---|',
        '| `dockyard:up` | Starts the project |',
        CommandTable::END,
    ]);

    expect((new CommandTable($commands, '| Command | What it does |', asTyped: true))->update($markdown))->toBe(implode("\n", [
        CommandTable::START,
        '| Command | What it does |',
        '|---|---|',
        '| `dockyard up {slug?}` | Starts the project |',
        '| `dockyard link {path?} --name=` | Register a folder |',
        CommandTable::END,
    ]));
});

it('rebuilds the signatures and keeps what each command does', function () {
    $commands = [
        'dockyard:up' => commandWithSignature('dockyard:up {slug?} {--cwd=} {--operation=}'),
        'dockyard:addon' => commandWithSignature('dockyard:addon {action} {name?} {--port=} {--force}'),
        'dockyard:router' => commandWithSignature('dockyard:router {action=status} {--tick=500}'),
        'dockyard:exec' => commandWithSignature('dockyard:exec {cmd?*} {--no-tty}', 'Run a command in a container'),
    ];

    $markdown = implode("\n", [
        'Intro',
        CommandTable::START,
        '| Comando | Qué hace |',
        '|---|---|',
        '| `dockyard:router up` | Gestiona el router |',
        '| `dockyard:gone {slug?}` | Ya no existe |',
        '| `dockyard:up` | Arranca el proyecto |',
        '| `dockyard:addon {action}` | Complementos |',
        CommandTable::END,
        'Outro',
    ]);

    expect((new CommandTable($commands))->update($markdown))->toBe(implode("\n", [
        'Intro',
        CommandTable::START,
        '| Comando | Qué hace |',
        '|---|---|',
        '| `dockyard:router {action=status} --tick=500` | Gestiona el router |',
        '| `dockyard:up {slug?}` | Arranca el proyecto |',
        '| `dockyard:addon {action} {name?} --port= --force` | Complementos |',
        '| `dockyard:exec {cmd?*} --no-tty` | Run a command in a container |',
        CommandTable::END,
        'Outro',
    ]));
});

it('fails when the table markers are missing', function () {
    (new CommandTable(['dockyard:up' => commandWithSignature('dockyard:up')]))->update('| Comando | Qué hace |');
})->throws(RuntimeException::class, 'markers');
