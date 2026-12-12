<?php

use App\Dockyard\Addons\Addons;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Support\Paths;
use App\Models\Addon;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->fakeDocker();
});

test('each instance of a type gets its own name, port, volume and password', function () {
    $addons = app(Addons::class);

    $first = $addons->create(AddonType::MySql);
    $second = $addons->create(AddonType::MySql);
    $third = $addons->create(AddonType::MySql);

    expect([$first->name, $second->name, $third->name])->toBe(['mysql', 'mysql-1', 'mysql-2']);
    expect([$first->key, $second->key, $third->key])->toBe(['mysql', 'mysql-1', 'mysql-2']);
    expect([$first->mainPort(), $second->mainPort()])->toBe([3306, 3307]);
    expect($second->volume())->toBe('dockyard-addon-mysql-1-data');
    expect($second->credentials['password'])->not->toBe($first->credentials['password']);
});

test('an add on runs as its own compose project on the shared network, published only on localhost', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::MySql, 'db', ports: ['main' => 3307]);

    $compose = Yaml::parseFile(app(Paths::class)->addonCompose('db'));

    expect($compose['name'])->toBe('dockyard-addon-db');
    expect($compose['networks']['dockyard'])->toBe(['external' => true]);
    expect($compose['services']['mysql']['ports'])->toBe(['127.0.0.1:3307:3306']);
    expect($compose['services']['mysql']['networks']['dockyard']['aliases'])->toBe(['db']);
    expect($compose['services']['mysql']['environment']['MYSQL_PASSWORD'])->toBe($addon->credentials['password']);
});

test('the compose file with add on credentials is readable only by the user', function () {
    app(Dockyard::class)->createAddon(AddonType::MySql);

    expect(substr(sprintf('%o', fileperms(app(Paths::class)->addonCompose('mysql'))), -4))->toBe('0600');
});

test('an add on cannot take a name that is taken or reserved', function (string $name, string $reason) {
    $dockyard = app(Dockyard::class);
    $this->linked('shop');
    $dockyard->createAddon(AddonType::Postgres, 'db');

    expect(fn () => $dockyard->createAddon(AddonType::Redis, $name))->toThrow(DockyardException::class, $reason);
})->with([
    'a project' => ['shop', 'already used'],
    'another add-on' => ['db', 'already used'],
    'the router' => ['dockyard', 'reserved'],
]);

test('an add on cannot be renamed to a taken name', function (string $name) {
    $dockyard = app(Dockyard::class);
    $this->linked('shop');
    $dockyard->createAddon(AddonType::Postgres, 'db');
    $dockyard->createAddon(AddonType::Redis, 'cache');

    expect(fn () => $dockyard->updateAddon('cache', ['name' => $name]))->toThrow(DockyardException::class, 'already used');

    expect($dockyard->addon('cache')->name)->toBe('cache');
})->with(['a project' => 'shop', 'another add-on' => 'db']);

test('an add on whose name another process takes at the same time is not created', function () {
    $this->fakeDocker(results: [$this->dockerCommand() => function (PendingProcess $process) {
        if (str_contains(implode(' ', (array) $process->command), 'volume ls')) {
            Addon::factory()->create(['key' => 'other', 'name' => 'cache']);
        }

        return Process::result();
    }]);

    expect(fn () => app(Dockyard::class)->createAddon(AddonType::Redis, 'cache'))
        ->toThrow(DockyardException::class, 'Another Dockyard process took the name [cache] at the same time.');

    expect(Addon::findByName('cache')->key)->toBe('other');
});

test('a project cannot take the name of an add on', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'db');

    expect(fn () => $this->linked('db'))->toThrow(DockyardException::class, 'used by an add-on');
});

test('a new add on never reuses the volume of a removed one', function () {
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result("dockyard-addon-postgres-data\nother\n")]);

    $addon = app(Dockyard::class)->createAddon(AddonType::Postgres);

    expect($addon->name)->toBe('postgres');
    expect($addon->key)->toBe('postgres-1');
    expect($addon->volume())->toBe('dockyard-addon-postgres-1-data');
});

test('an add on is not created while docker is down', function () {
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1)]);

    expect(fn () => app(Dockyard::class)->createAddon(AddonType::Postgres))
        ->toThrow(DockyardException::class, 'Docker is not answering, so Dockyard cannot check that the add-on would not start on the data of a removed one. Start Docker and try again.');

    expect(Addon::count())->toBe(0);
    expect(app(Paths::class)->addonCompose('postgres'))->not->toBeFile();
});

test('an add on cannot publish a port of another add on or the router', function (int $port) {
    $addons = app(Addons::class);
    $addons->create(AddonType::Postgres, 'pg', ports: ['main' => 5433]);

    expect(fn () => $addons->create(AddonType::Postgres, 'pg2', ports: ['main' => $port]))->toThrow(DockyardException::class, 'already used');
})->with([
    'another add-on' => 5433,
    'the router http port' => 80,
    'the router https port' => 443,
]);

test('an add on cannot publish a port something on this mac listens on', function () {
    $this->host->shouldReceive('portInUse')->with(5433)->andReturn(true);

    expect(fn () => app(Dockyard::class)->assertCanCreateAddon(AddonType::Postgres, 'pg', port: 5433))
        ->toThrow(DockyardException::class, 'Something on this Mac already listens on the port 5433.');
    expect(fn () => app(Addons::class)->create(AddonType::Postgres, 'pg', ports: ['main' => 5433]))
        ->toThrow(DockyardException::class, 'Something on this Mac already listens on the port 5433.');
    expect(Addon::count())->toBe(0);
});

test('an add on cannot move to a port something on this mac listens on, but keeps its own', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::Postgres, 'pg', ports: ['main' => 5433]);
    $this->host->shouldReceive('portInUse')->andReturnUsing(fn (int $port) => in_array($port, [5433, 5434], true));

    expect(fn () => $addons->update('pg', ['ports' => ['main' => 5434]]))
        ->toThrow(DockyardException::class, 'Something on this Mac already listens on the port 5434.');
    expect($addons->update('pg', ['name' => 'db', 'ports' => ['main' => 5433]])->mainPort())->toBe(5433);
});

test('no port is suggested past the last tcp port', function () {
    $this->host->shouldReceive('portInUse')->with(65535)->andReturn(true);

    expect(fn () => app(Dockyard::class)->suggestAddonPort(65535))
        ->toThrow(DockyardException::class, 'Every port from 65535 to 65535 is taken');
});

test('web consoles are routed by the router on their name', function () {
    $addons = app(Addons::class);

    $mail = $addons->create(AddonType::Mailpit);

    $site = file_get_contents(app(Paths::class)->site('_addon.mailpit'));
    expect($site)->toContain('http://mailpit.localhost');
    expect($site)->toContain('reverse_proxy mailpit:8025');
    expect($addons->webUrl($mail))->toBe('http://mailpit.localhost');
});

test('the connection uses the add on name inside docker and localhost from the mac', function () {
    $addons = app(Addons::class);
    $mail = $addons->create(AddonType::Mailpit);

    expect($addons->connection($mail)->variables)->toBe(['MAIL_MAILER' => 'smtp', 'MAIL_HOST' => 'mailpit', 'MAIL_PORT' => '1025']);
    expect($addons->connectionFromMac($mail)->host)->toBe('127.0.0.1');
    expect($addons->connection($mail)->dotenv())->toBe("MAIL_MAILER=smtp\nMAIL_HOST=mailpit\nMAIL_PORT=1025");
});

test('databases open in each client with its connection url', function (DatabaseClient $client, AddonType $type, string $url) {
    $addons = app(Addons::class);
    $db = $addons->create($type, 'db', ports: ['main' => 5433], credentials: ['password' => 'p@ss:w0rd']);

    expect($addons->clientUrl($db, $client))->toBe($url);
})->with([
    'postgresql in table plus' => [DatabaseClient::TablePlus, AddonType::Postgres, 'postgresql://dockyard:p%40ss%3Aw0rd@127.0.0.1:5433/dockyard?name=db%20%28Dockyard%29&statusColor=336791&env=local'],
    'mariadb in sequel ace' => [DatabaseClient::SequelAce, AddonType::MariaDb, 'mysql://dockyard:p%40ss%3Aw0rd@127.0.0.1:5433/dockyard'],
    'postgresql in postico' => [DatabaseClient::Postico, AddonType::Postgres, 'postgresql://dockyard:p%40ss%3Aw0rd@127.0.0.1:5433/dockyard'],
    'mariadb in table plus' => [DatabaseClient::TablePlus, AddonType::MariaDb, 'mariadb://dockyard:p%40ss%3Aw0rd@127.0.0.1:5433/dockyard?name=db%20%28Dockyard%29&statusColor=C0765A&env=local'],
    'redis in table plus' => [DatabaseClient::TablePlus, AddonType::Redis, 'redis://:p%40ss%3Aw0rd@127.0.0.1:5433?name=db%20%28Dockyard%29&statusColor=D82C20&env=local'],
]);

test('a client has no url for the add-ons it does not open', function (DatabaseClient $client, AddonType $type) {
    $addons = app(Addons::class);

    expect($addons->clientUrl($addons->create($type), $client))->toBeNull();
})->with([
    'mail in table plus' => [DatabaseClient::TablePlus, AddonType::Mailpit],
    'postgresql in sequel ace' => [DatabaseClient::SequelAce, AddonType::Postgres],
    'redis in postico' => [DatabaseClient::Postico, AddonType::Redis],
]);

test('updating an add on rewrites its compose with the new name and credentials', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::RustFs, 's3');

    $addons->update('s3', ['name' => 'storage', 'credentials' => ['bucket' => 'uploads', 'password' => 'super-secret']]);

    $rustfs = Yaml::parseFile(app(Paths::class)->addonCompose('s3'))['services']['rustfs'];
    expect($rustfs['image'])->toBe('rustfs/rustfs:'.config('dockyard.addon_versions.rustfs')[0]);
    expect($rustfs['networks']['dockyard']['aliases'])->toBe(['storage']);
    expect($rustfs['environment'])->toMatchArray(['RUSTFS_ACCESS_KEY' => 'dockyard', 'RUSTFS_SECRET_KEY' => 'super-secret', 'RUSTFS_CONSOLE_ENABLE' => 'true']);
    expect($rustfs['entrypoint'][2])->toBe("mkdir -p /data/'uploads' && exec /etc/rustfs/entrypoint.sh rustfs");
});

test('updating an add on rejects a password the compose file cannot hold', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::RustFs, 's3');

    expect(fn () => $addons->update('s3', ['credentials' => ['password' => 'has $dollar']]))
        ->toThrow(DockyardException::class, 'Passwords cannot contain spaces, quotes, `$` or backslashes.');
});

test('an empty credential asks for it in the language of each side', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::Postgres, 'pg');

    try {
        $addons->update('pg', ['credentials' => ['password' => '']]);
        $this->fail('An empty password was accepted.');
    } catch (DockyardException $e) {
        expect($e->getMessage())->toBe('Enter a password.')
            ->and($e->localized())->toBe('Escribe una contraseña.');
    }
});

test('the rustfs console opens on its own path', function () {
    $addons = app(Addons::class);

    expect($addons->webUrl($addons->create(AddonType::RustFs, 's3')))->toBe('http://s3.localhost/rustfs/console/');
    expect($addons->webUrl($addons->create(AddonType::Mailpit, 'mail')))->toBe('http://mail.localhost');
});

test('every add-on offers only exact versions', function (AddonType $type) {
    expect($type->versions())->not->toBeEmpty()
        ->each->toMatch('/^v?\d+\.\d+(\.\d+)?$/');
})->with(AddonType::cases());

test('add-ons run the first exact version by default', function (AddonType $type, Closure $image) {
    $first = config("dockyard.addon_versions.{$type->value}")[0];
    $addon = app(Dockyard::class)->createAddon($type);

    expect($addon->version)->toBe($first)
        ->and($addon->image())->toBe($image($first));
})->with([
    'mysql' => [AddonType::MySql, fn (string $v) => "mysql:{$v}"],
    'mariadb' => [AddonType::MariaDb, fn (string $v) => "mariadb:{$v}"],
    'postgres' => [AddonType::Postgres, fn (string $v) => "postgres:{$v}-alpine"],
    'redis' => [AddonType::Redis, fn (string $v) => "redis:{$v}-alpine"],
    'rustfs' => [AddonType::RustFs, fn (string $v) => "rustfs/rustfs:{$v}"],
    'mailpit' => [AddonType::Mailpit, fn (string $v) => "axllent/mailpit:{$v}"],
]);

test('an exact version stays when a newer one is offered', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::MySql, 'db');
    config()->set('dockyard.addon_versions.mysql', ['8.4.14', '9.7.4', '8.0.46']);

    $addons->sync();

    expect($addons->find('db')->version)->toBe('8.4.13');
});

test('rustfs gives a laravel app its s3 disk settings', function () {
    $addons = app(Addons::class);
    $s3 = $addons->create(AddonType::RustFs, 's3', credentials: ['password' => 'super-secret']);

    expect($addons->connection($s3)->variables)->toBe([
        'FILESYSTEM_DISK' => 's3',
        'AWS_ACCESS_KEY_ID' => 'dockyard',
        'AWS_SECRET_ACCESS_KEY' => 'super-secret',
        'AWS_DEFAULT_REGION' => 'us-east-1',
        'AWS_BUCKET' => 'dockyard',
        'AWS_ENDPOINT' => 'http://s3:9000',
        'AWS_USE_PATH_STYLE_ENDPOINT' => 'true',
    ]);
});

test('rustfs rejects keys too short for it to start', function (array $credentials, string $message) {
    expect(fn () => app(Dockyard::class)->createAddon(AddonType::RustFs, 's3', credentials: $credentials))
        ->toThrow(DockyardException::class, $message);
})->with([
    'access key' => [['username' => 'ab'], 'The RustFS access key needs at least 3 characters.'],
    'secret key' => [['password' => '1234567'], 'The RustFS secret key needs at least 8 characters.'],
]);

test('an add on refuses a credential that ends in a line break', function (AddonType $type, array $credentials, string $message) {
    expect(fn () => app(Dockyard::class)->createAddon($type, 'store', credentials: $credentials))
        ->toThrow(DockyardException::class, $message);
})->with([
    'database' => [AddonType::Postgres, ['database' => "app\n"], 'The database name can only contain letters, digits and underscores.'],
    'username' => [AddonType::Postgres, ['username' => "app\n"], 'The user can only contain letters, digits, dots, hyphens and underscores.'],
    'bucket' => [AddonType::RustFs, ['bucket' => "uploads\n"], 'The bucket must be 3–63 lowercase letters, digits, dots or hyphens.'],
    'password' => [AddonType::Postgres, ['password' => "secret\n"], 'Passwords cannot contain spaces, quotes, `$` or backslashes.'],
]);

test('an add on rejects values that could escape the compose file', function (AddonType $type, array $attributes, string $message) {
    $addons = app(Addons::class);
    $addons->create($type, 'store');
    $compose = file_get_contents(app(Paths::class)->addonCompose('store'));

    expect(fn () => $addons->update('store', $attributes))->toThrow(DockyardException::class, $message);
    expect(file_get_contents(app(Paths::class)->addonCompose('store')))->toBe($compose);
})->with([
    'an option in the tag' => [AddonType::Postgres, ['version' => '8.4 --privileged'], 'is not a valid image tag.'],
    'a tag too long' => [AddonType::Postgres, ['version' => str_repeat('a', 129)], 'is not a valid image tag.'],
    'a command in the database' => [AddonType::Postgres, ['credentials' => ['database' => 'a;b']], 'The database name can only contain letters, digits and underscores.'],
    'a space in the user' => [AddonType::Postgres, ['credentials' => ['username' => 'a b']], 'The user can only contain letters, digits, dots, hyphens and underscores.'],
    'a quote in the bucket' => [AddonType::RustFs, ['credentials' => ['bucket' => "up'loads"]], 'The bucket must be 3–63 lowercase letters, digits, dots or hyphens.'],
    'a password too long' => [AddonType::Postgres, ['credentials' => ['password' => str_repeat('a', 129)]], 'Passwords cannot contain spaces, quotes, `$` or backslashes.'],
]);
