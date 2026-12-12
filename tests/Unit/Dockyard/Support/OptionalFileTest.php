<?php

use App\Dockyard\Support\OptionalFile;

test('a missing file reads as null', function () {
    expect(OptionalFile::read($this->projectFolder('state').'/missing.txt'))->toBeNull();
});

test('a file reads as its contents, and an empty one as an empty string', function () {
    $folder = $this->projectFolder('state', ['site.caddy' => "shop.localhost {\n}\n", 'empty.yml' => '']);

    expect(OptionalFile::read($folder.'/site.caddy'))->toBe("shop.localhost {\n}\n")
        ->and(OptionalFile::read($folder.'/empty.yml'))->toBe('');
});

test('a folder reads as missing', function () {
    expect(OptionalFile::read($this->projectFolder('state')))->toBeNull();
});

test('a file that vanishes between the check and the read reads as missing', function () {
    $vanishing = new class
    {
        public static bool $opened = false;

        public $context;

        /**
         * @return array<string, int>|false
         */
        public function url_stat(string $path, int $flags): array|false
        {
            return self::$opened ? false : ['mode' => 0100600, 'size' => 2, 'mtime' => 0, 'atime' => 0, 'ctime' => 0];
        }

        public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
        {
            self::$opened = true;

            return false;
        }
    };

    stream_wrapper_register('vanishing-optional', $vanishing::class);

    try {
        expect(OptionalFile::read('vanishing-optional://state/site.caddy'))->toBeNull()
            ->and($vanishing::$opened)->toBeTrue();
    } finally {
        stream_wrapper_unregister('vanishing-optional');
    }
});
