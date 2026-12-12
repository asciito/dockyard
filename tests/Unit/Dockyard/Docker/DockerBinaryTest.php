<?php

use App\Dockyard\Docker\DockerProcess;
use App\Dockyard\Exceptions\DockyardException;

/**
 * Make the docker in $folder executable; returns the folder.
 */
function withExecutableDocker(string $folder): string
{
    chmod("{$folder}/docker", 0755);

    return $folder;
}

beforeEach(function () {
    $this->originalPath = getenv('PATH');
});

afterEach(function () {
    putenv('PATH='.$this->originalPath);
});

test('the docker of the first search path that has one is used', function () {
    $empty = $this->projectFolder('empty');
    $first = withExecutableDocker($this->projectFolder('first', ['docker' => "#!/bin/sh\n"]));
    withExecutableDocker($this->projectFolder('second', ['docker' => "#!/bin/sh\n"]));

    $docker = new DockerProcess(binary: null, searchPaths: [$empty, $first.'/', $this->projectFolder('second')]);

    expect($docker->binary())->toBe("{$first}/docker");
});

test('a docker that cannot run is skipped', function () {
    $notExecutable = $this->projectFolder('plain', ['docker' => '']);
    $executable = withExecutableDocker($this->projectFolder('bin', ['docker' => "#!/bin/sh\n"]));

    $docker = new DockerProcess(binary: null, searchPaths: [$notExecutable, $executable]);

    expect($docker->binary())->toBe("{$executable}/docker");
});

test('the PATH is searched after the search paths', function () {
    $inPath = withExecutableDocker($this->projectFolder('path', ['docker' => "#!/bin/sh\n"]));
    putenv('PATH='.$this->projectFolder('empty').PATH_SEPARATOR.$inPath);

    $docker = new DockerProcess(binary: null, searchPaths: [$this->projectFolder('search')]);

    expect($docker->binary())->toBe("{$inPath}/docker");
});

test('the configured docker wins without searching', function () {
    $found = withExecutableDocker($this->projectFolder('bin', ['docker' => "#!/bin/sh\n"]));

    $docker = new DockerProcess(binary: '/configured/docker', searchPaths: [$found]);

    expect($docker->binary())->toBe('/configured/docker');
});

test('no docker anywhere is an error', function () {
    putenv('PATH='.$this->projectFolder('path'));

    $docker = new DockerProcess(binary: null, searchPaths: [$this->projectFolder('search')]);

    expect(fn () => $docker->binary())->toThrow(DockyardException::class, 'The docker CLI was not found.');
});
