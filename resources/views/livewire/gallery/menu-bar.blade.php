{{-- Menu bar --}}
<section id="barra-de-menus" aria-labelledby="barra-de-menus-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="barra-de-menus-titulo">{{ __('Menu bar') }}</dock:heading>

    <div class="w-fit rounded-xl border border-subtle bg-surface shadow-md">
        <dock:menubar-shell>
            <dock:menubar.section :title="__('Projects')">
                <dock:menubar.row state="running" meta="shop.localhost" data-test="menu-shop">
                    shop
                    <x-slot:actions>
                        <dock:button variant="menu" square icon="stop" :label="__('Stop :name', ['name' => 'shop'])" />
                    </x-slot:actions>
                </dock:menubar.row>
                <dock:menubar.row state="stopped">
                    blog
                    <x-slot:actions>
                        <dock:button variant="menu" square icon="play" :label="__('Start :name', ['name' => 'blog'])" />
                    </x-slot:actions>
                </dock:menubar.row>
                <dock:menubar.row state="failed" disabled>api</dock:menubar.row>
            </dock:menubar.section>
            <dock:menubar.separator />
            <dock:menubar.row meta="⌘,">{{ __('Settings') }}</dock:menubar.row>
            <dock:menubar.row :meta="__('stops all')">{{ __('Quit') }}</dock:menubar.row>
        </dock:menubar-shell>
    </div>
</section>
