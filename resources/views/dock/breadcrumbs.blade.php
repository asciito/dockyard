{{-- The path to the current view (Proyectos › shop): an ordered list in a named navigation. --}}
<nav aria-label="{{ __('Breadcrumbs') }}" {{ $attributes }}>
    <ol class="flex flex-wrap items-center gap-1.5 text-body">
        {{ $slot }}
    </ol>
</nav>
