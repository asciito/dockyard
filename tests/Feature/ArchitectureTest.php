<?php

use App\Console\Commands\DockyardCommand;
use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Docker\ContainerListing;
use App\Dockyard\Docker\DockerProcess;
use App\Dockyard\Docker\LeftoverVolumes;
use App\Dockyard\Dockyard;
use App\Dockyard\Host\Concerns\RunsMacOSCommands;
use App\Dockyard\Host\Hardware;
use App\Dockyard\Host\Homebrew;
use App\Dockyard\Host\Host;
use App\Dockyard\Host\Keychain;
use App\Dockyard\Host\PrivilegedInstaller;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Runtime\ExternalDocker;
use App\Dockyard\Runtime\ManagedColima;
use App\Dockyard\Support\LocalDomain;
use App\Dockyard\Support\Paths;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Finder\SplFileInfo;

arch('the code avoids debugging and deprecated PHP functions')
    ->preset()->php();

arch('the code avoids functions that are easy to misuse, such as exec() or eval()')
    ->preset()->security();

arch('only the Docker process, the Dockyard machine, the user\'s Docker, Homebrew, mkcert, Operations and the host start external processes')
    ->expect(Process::class)
    ->toOnlyBeUsedIn([DockerProcess::class, ManagedColima::class, ExternalDocker::class, Homebrew::class, Certificates::class, Operations::class, Host::class, Keychain::class, PrivilegedInstaller::class, RunsMacOSCommands::class, Hardware::class]);

arch('environment variables are read only from config files')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('the domain does not depend on the interface, the console or the desktop')
    ->expect('App\Dockyard')
    ->not->toUse(['App\Livewire', 'App\Console', 'App\Desktop', 'App\Http', 'App\View', 'App\Listeners', 'App\Events']);

arch('the interface, the console and the desktop reach projects, certificates, the router, compose and docker only through Dockyard')
    ->expect(['App\Dockyard\Projects', 'App\Dockyard\Certificates', 'App\Dockyard\Router', 'App\Dockyard\Compose', 'App\Dockyard\Docker', 'App\Dockyard\Runtime\ManagedColima', 'App\Dockyard\Runtime\ExternalDocker', 'App\Dockyard\Runtime\Runtimes'])
    ->toOnlyBeUsedIn(['App\Dockyard', 'App\Providers']);

arch('only the Docker classes run docker and read its container listing')
    ->expect([DockerProcess::class, ContainerListing::class])
    ->toOnlyBeUsedIn('App\Dockyard\Docker');

arch('artisan commands share the Dockyard command base')
    ->expect('App\Console\Commands')
    ->classes()
    ->toExtend(DockyardCommand::class)
    ->ignoring(DockyardCommand::class);

test('Livewire components, the desktop, controllers, views and listeners never call a slow method: they run it as an operation', function () {
    $slowClasses = [Dockyard::class, Host::class, Keychain::class, PrivilegedInstaller::class];
    $slow = collect($slowClasses)
        ->flatMap(fn (string $class) => (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC))
        ->filter(fn (ReflectionMethod $method) => $method->getAttributes(Slow::class) !== [])
        ->map(fn (ReflectionMethod $method) => $method->getName())
        ->unique();

    $calls = collect(['Livewire', 'Desktop', 'Http/Controllers', 'View', 'Listeners'])
        ->flatMap(fn (string $directory) => collect(File::allFiles(app_path($directory)))
            ->filter(fn (SplFileInfo $file) => $file->getExtension() === 'php')
            ->flatMap(fn (SplFileInfo $file) => collect(methodsCalledOnOtherObjects(
                $file->getContents(),
                propertiesOfOtherTypes(str_replace(['/', '.php'], ['\\', ''], "App/{$directory}/{$file->getRelativePathname()}"), $slowClasses),
            ))
                ->intersect($slow)
                ->map(fn (string $method) => "{$directory}/{$file->getRelativePathname()} calls {$method}()")))
        ->values();

    expect($slow)->not->toBeEmpty()
        ->and($calls->all())->toBe([]);
});

test('Livewire components import from the domain only Dockyard, Operations, the host and value objects', function () {
    $services = [Dockyard::class, Operations::class, Host::class];

    $references = collect(File::allFiles(app_path('Livewire')))
        ->flatMap(fn (SplFileInfo $file) => collect(domainReferences($file->getContents()))
            ->map(fn (string $class) => ['file' => "Livewire/{$file->getRelativePathname()}", 'class' => $class]))
        ->reject(fn (array $reference) => in_array($reference['class'], $services, true) || isValueObject($reference['class']))
        ->map(fn (array $reference) => "{$reference['file']} uses {$reference['class']}")
        ->unique()
        ->values();

    expect($references->all())->toBe([])
        ->and(isValueObject(Paths::class))->toBeFalse()
        ->and(isValueObject(LeftoverVolumes::class))->toBeFalse()
        ->and(isValueObject(Dockyard::class))->toBeFalse()
        ->and(domainReferences('<?php app(\App\Dockyard\Support\Paths::class); resolve("App\\\\Dockyard\\\\Support\\\\Paths");'))
        ->toBe([Paths::class, Paths::class]);
});

test('Livewire components do not read Dockyard\'s config: they ask Dockyard', function () {
    $reads = collect(File::allFiles(app_path('Livewire')))
        ->filter(fn (SplFileInfo $file) => readsDockyardConfig($file->getContents()))
        ->map(fn (SplFileInfo $file) => "Livewire/{$file->getRelativePathname()} reads config('dockyard.…')")
        ->values();

    expect($reads->all())->toBe([])
        ->and(readsDockyardConfig('<?php config("dockyard.network");'))->toBeTrue()
        ->and(readsDockyardConfig('<?php config()->string(\'dockyard.network\');'))->toBeTrue()
        ->and(readsDockyardConfig('<?php Config::get("dockyard.network");'))->toBeTrue()
        ->and(readsDockyardConfig('<?php \\Illuminate\\Support\\Facades\\Config::string(\'dockyard.network\');'))->toBeTrue()
        ->and(readsDockyardConfig('<?php config([\'dockyard.network\' => "x"]);'))->toBeTrue()
        ->and(readsDockyardConfig('<?php config("nativephp-internal.running");'))->toBeFalse();
});

/**
 * Whether $code touches a `dockyard.*` key through config() (with the key, an
 * array of keys or a typed getter such as ->string()) or the Config facade.
 */
function readsDockyardConfig(string $code): bool
{
    return preg_match('/(?:\bconfig\(\s*(?:\)\s*->\s*\w+\(\s*)?|\bConfig::\w+\(\s*)\[?\s*[\'"]dockyard[.\'"]/', $code) === 1;
}

/**
 * Every name under `App\Dockyard` that $code spells out: imports, qualified
 * and fully qualified names (`\App\Dockyard\Support\Paths::class`) and class
 * names in strings (`resolve('App\Dockyard\Support\Paths')`). A namespace on
 * its own, as in a group or namespace import, is returned as is, so it is
 * never mistaken for an allowed class.
 *
 * @return list<string>
 */
function domainReferences(string $code): array
{
    return collect(PhpToken::tokenize($code))
        ->map(fn (PhpToken $token) => match (true) {
            $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) => ltrim($token->text, '\\'),
            $token->is(T_CONSTANT_ENCAPSED_STRING) => ltrim(str_replace('\\\\', '\\', substr($token->text, 1, -1)), '\\'),
            default => null,
        })
        ->filter(fn (?string $name) => $name === 'App\Dockyard' || str_starts_with((string) $name, 'App\Dockyard\\'))
        ->values()
        ->all();
}

/**
 * Domain classes that carry data but are not declared `readonly`, so
 * isValueObject() accepts them only by name.
 *
 * @return list<class-string>
 */
function dataClassesNotDeclaredReadonly(): array
{
    return [
        ComposeReport::class, // what a compose file holds, read through LinkPreview: public readonly fields only
        DetectedStack::class, // the stack found in a folder: public readonly fields only
        OperationKey::class, // names an operation: public readonly type and subject
        OperationState::class, // what is known of an operation: public readonly fields only
        LocalDomain::class, // static helper over `.localhost` names: no state, no I/O
    ];
}

/**
 * Whether $class only carries data: an enum, an exception, a date, a
 * model's record, a class listed in dataClassesNotDeclaredReadonly(), or a
 * class declared `readonly` that has properties, all of them public and
 * holding builtin values or value objects themselves. A stateless class or
 * one that keeps private state, as a service does, is never one.
 *
 * @param  list<string>  $seen
 */
function isValueObject(string $class, array $seen = []): bool
{
    if (enum_exists($class) || is_a($class, Throwable::class, true) || is_a($class, DateTimeInterface::class, true) || is_a($class, Model::class, true)
        || in_array($class, dataClassesNotDeclaredReadonly(), true)) {
        return true;
    }

    if (! class_exists($class) || ! (new ReflectionClass($class))->isReadOnly()) {
        return false;
    }

    if (in_array($class, $seen, true)) {
        return true;
    }

    $properties = (new ReflectionClass($class))->getProperties();

    return $properties !== [] && collect($properties)
        ->every(fn (ReflectionProperty $property) => $property->isPublic() && collect(propertyTypes($property))->every(fn (ReflectionNamedType $type) => $type->isBuiltin()
            || isValueObject($type->getName(), [...$seen, $class])));
}

/**
 * @return list<ReflectionNamedType>
 */
function propertyTypes(ReflectionProperty $property): array
{
    $type = $property->getType();

    return match (true) {
        $type instanceof ReflectionNamedType => [$type],
        $type instanceof ReflectionUnionType => array_values(array_filter($type->getTypes(), fn ($member) => $member instanceof ReflectionNamedType)),
        default => [],
    };
}

/**
 * The properties of $class typed with a class that is none of $classes:
 * calling a method on one of them (`$this->watcher->stop()`) never reaches
 * a slow method.
 *
 * @param  list<class-string>  $classes
 * @return list<string>
 */
function propertiesOfOtherTypes(string $class, array $classes): array
{
    if (! class_exists($class) && ! trait_exists($class)) {
        return [];
    }

    return collect((new ReflectionClass($class))->getProperties())
        ->filter(function (ReflectionProperty $property) use ($classes) {
            $type = $property->getType();

            return $type instanceof ReflectionNamedType
                && ! $type->isBuiltin()
                && collect($classes)->doesntContain(fn (string $slowClass) => is_a($type->getName(), $slowClass, true));
        })
        ->map(fn (ReflectionProperty $property) => $property->getName())
        ->values()
        ->all();
}

/**
 * The methods $code calls on objects other than `$this` (`$dockyard->start()`,
 * `app(Dockyard::class)->unlink()`), leaving out the calls on the
 * $ignoredProperties of `$this`.
 *
 * @param  list<string>  $ignoredProperties
 * @return list<string>
 */
function methodsCalledOnOtherObjects(string $code, array $ignoredProperties = []): array
{
    $tokens = array_values(array_filter(
        PhpToken::tokenize($code),
        fn (PhpToken $token) => ! $token->isIgnorable(),
    ));
    $methods = [];

    foreach ($tokens as $i => $token) {
        $isCall = $token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])
            && ($tokens[$i + 1] ?? null)?->is(T_STRING)
            && ($tokens[$i + 2] ?? null)?->text === '(';

        $onIgnoredProperty = in_array(($tokens[$i - 1] ?? null)?->text, $ignoredProperties, true)
            && ($tokens[$i - 2] ?? null)?->is(T_OBJECT_OPERATOR)
            && ($tokens[$i - 3] ?? null)?->text === '$this';

        if ($isCall && ($tokens[$i - 1] ?? null)?->text !== '$this' && ! $onIgnoredProperty) {
            $methods[] = $tokens[$i + 1]->text;
        }
    }

    return $methods;
}
