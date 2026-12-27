<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Stubs;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;

/**
 * The stubs of a version of Dockyard that ships $files, on the Dockyard home
 * of the test.
 *
 * @param  array<string, string>  $files
 */
function stubsOfVersion(array $files): Stubs
{
    return new Stubs(app(Paths::class), test()->projectFolder('version-'.bin2hex(random_bytes(4)), $files));
}

test('every stub the app ships is published as it is, in the same folders', function () {
    app(Stubs::class)->publish();

    $contents = fn (string $folder) => collect(File::allFiles($folder))->mapWithKeys(fn ($file) => [$file->getRelativePathname() => $file->getContents()])->all();

    expect($contents($this->home.'/stubs'))->toBe($contents(base_path('stubs')))
        ->and(array_keys($contents($this->home.'/stubs')))->toContain('addons/mysql.stub', 'compose/laravel.stub', 'router/compose.stub', 'router/snapshot.Dockerfile.stub')
        ->and(app(Stubs::class)->edited())->toBe([]);
});

test('publishing again writes nothing', function () {
    $paths = app(Paths::class);
    $stubs = stubsOfVersion(['addons/db.stub' => 'one']);
    $stubs->publish();
    $inodes = fn () => array_map(fileinode(...), [$paths->stub('addons/db.stub'), $paths->stubsManifest()]);
    $before = $inodes();

    $stubs->publish();

    clearstatcache();
    expect($inodes())->toBe($before);
});

test('a new version updates the stubs the user did not edit and leaves the edited ones', function () {
    $paths = app(Paths::class);
    stubsOfVersion(['a.stub' => 'a 1', 'b.stub' => 'b 1'])->publish();
    file_put_contents($paths->stub('b.stub'), 'mine');

    $new = stubsOfVersion(['a.stub' => 'a 2', 'b.stub' => 'b 2', 'c.stub' => 'c 2']);
    $new->publish();

    expect(file_get_contents($paths->stub('a.stub')))->toBe('a 2')
        ->and(file_get_contents($paths->stub('b.stub')))->toBe('mine')
        ->and(file_get_contents($paths->stub('c.stub')))->toBe('c 2')
        ->and($new->edited())->toBe([$paths->stub('b.stub')]);
});

test('a deleted stub is published again, also one that was edited', function () {
    $paths = app(Paths::class);
    $stubs = stubsOfVersion(['a.stub' => 'original']);
    $stubs->publish();
    file_put_contents($paths->stub('a.stub'), 'mine');
    unlink($paths->stub('a.stub'));

    expect($stubs->render('a.stub', []))->toBe('original');
    $stubs->publish();

    expect(file_get_contents($paths->stub('a.stub')))->toBe('original')
        ->and($stubs->edited())->toBe([]);
});

test('without the manifest, a stub that differs from the shipped one is taken as edited', function () {
    $paths = app(Paths::class);
    stubsOfVersion(['a.stub' => 'a 1', 'b.stub' => 'b'])->publish();
    unlink($paths->stubsManifest());

    $new = stubsOfVersion(['a.stub' => 'a 2', 'b.stub' => 'b']);
    $new->publish();

    expect(file_get_contents($paths->stub('a.stub')))->toBe('a 1')
        ->and($new->edited())->toBe([$paths->stub('a.stub')]);
});

test('a process that waited for another one to publish keeps what the user edited meanwhile', function () {
    $paths = app(Paths::class);
    $stubs = stubsOfVersion(['a.stub' => 'original']);
    $holder = FileLock::acquire($paths->stubsLock());
    Sleep::fake();
    Sleep::whenFakingSleep(function () use ($holder, $paths) {
        File::ensureDirectoryExists(dirname($paths->stub('a.stub')));
        file_put_contents($paths->stub('a.stub'), 'mine');
        $holder->release();
    });

    $stubs->publish();

    expect(file_get_contents($paths->stub('a.stub')))->toBe('mine');
    Sleep::assertSleptTimes(1);
});

test('while another process keeps publishing, the shipped stubs are used', function () {
    $paths = app(Paths::class);
    $holder = FileLock::acquire($paths->stubsLock());
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);
    $stubs = stubsOfVersion(['a.stub' => 'original']);

    $stubs->publish();

    expect($paths->stub('a.stub'))->not->toBeFile()
        ->and($stubs->render('a.stub', []))->toBe('original');
    $holder->release();
});

test('a value that looks like a placeholder is not replaced again', function () {
    $stubs = stubsOfVersion(['a.stub' => '{{ first }} {{second}}']);

    expect($stubs->render('a.stub', ['first' => '{{ second }}', 'second' => 'two']))->toBe('{{ second }} two');
});

test('an edited stub that cannot be used says which file it is, what is wrong and how to go back', function (string $edited, string $problem) {
    $paths = app(Paths::class);
    $stubs = stubsOfVersion(['a.stub' => "services:\n  db:\n    image: {{ image }}\n    command: {{ password }}\n"]);
    $stubs->publish();
    file_put_contents($paths->stub('a.stub'), $edited);

    try {
        $stubs->renderCompose('a.stub', ['image' => 'mysql', 'password' => 's3cret'], required: ['password']);
        $this->fail('The stub was used.');
    } catch (DockyardException $e) {
        expect($e->getMessage())->toBe("The stub [{$paths->stub('a.stub')}] cannot be used: {$problem}. Fix it, or delete it to go back to the original.");
    }

    unlink($paths->stub('a.stub'));
    expect($stubs->renderCompose('a.stub', ['image' => 'mysql', 'password' => 's3cret'], required: ['password']))->toContain('command: s3cret');
})->with([
    'a missing placeholder' => ["services:\n  db:\n    image: {{ image }}\n", 'it lacks {{ password }}'],
    'an unknown placeholder' => ["services:\n  db:\n    command: {{ password }}\n    user: {{ owner }}\n", 'Dockyard has no value for {{ owner }}'],
    'no services' => ["# {{ password }}\n", 'it has no services'],
    'an empty file' => ['', 'it lacks {{ password }}'],
    'invalid yaml, without telling the password' => ["services:\n  db:\n    command: {{ password }}\n   user: x\n", 'it is not valid YAML (Indentation problem at line 4 (near " user: x"))'],
]);

test('an error of the yaml quotes the stub, never the value that replaces a placeholder', function (string $edited) {
    $stubs = stubsOfVersion(['a.stub' => $edited]);

    expect(fn () => $stubs->renderCompose('a.stub', ['password' => "'s3cret'"]))
        ->toThrow(fn (DockyardException $e) => expect($e->getMessage())->toContain('it is not valid YAML')->not->toContain('s3cret'));
})->with([
    'broken by the stub' => "services:\n  db: [{{ password }}\n",
    'broken by the value' => "services:\n  db: '{{ password }}'\n",
]);

test('a stub that cannot be read is an error, not a reason to use the shipped one', function () {
    $paths = app(Paths::class);
    $stubs = stubsOfVersion(['a.stub' => 'original']);
    $stubs->publish();
    chmod($paths->stub('a.stub'), 0);

    expect(fn () => $stubs->render('a.stub', []))->toThrow(DockyardException::class, 'it cannot be read')
        ->and($stubs->edited())->toBe([$paths->stub('a.stub')]);
});
