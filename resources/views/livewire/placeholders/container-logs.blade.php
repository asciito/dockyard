{{-- While the container logs load (docs/diseno/patrones.md#estados-vacío-cargando-y-error): a skeleton the height of the log. --}}
<div aria-busy="true">
    <dock:skeleton
        @class([
            'w-full',
            'h-64' => $maxHeight === 'sm',
            'h-80' => $maxHeight === 'md',
            'h-120' => $maxHeight === 'lg',
        ])
    />
</div>
