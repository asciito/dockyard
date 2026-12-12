<?php

namespace App\Providers;

use App\View\Appearance;
use App\View\Compilers\DockTagCompiler;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the UI library: `<dock:…>` tags. Anonymous
 * components live in resources/views/dock and class components in
 * App\View\Components\Dock, both under the `dock` prefix.
 */
class DockServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Blade::anonymousComponentPath(resource_path('views/dock'), 'dock');
        Blade::componentNamespace('App\\View\\Components\\Dock', 'dock');

        // Blade::precompiler() runs after Blade compiles component tags, too late
        // to turn <dock:…> into <x-dock::…>; this hook runs before it.
        Blade::prepareStringsForCompilationUsing(
            fn (string $template): string => $this->app->make(DockTagCompiler::class)->compile($template),
        );

        // The appearance must be set before the first paint: an inline script in the <head>.
        Blade::directive('dockAppearance', fn (): string => '<?php echo \\'.Appearance::class.'::script(); ?>');
    }
}
