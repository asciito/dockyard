{{--
    A grey placeholder for something that is loading. Hidden from assistive technology:
    the container that waits carries aria-busy="true". With reduced motion it does not shimmer.
--}}
<div aria-hidden="true" {{ $attributes->class('relative overflow-hidden rounded-lg bg-surface-sunken') }}>
    <div
        class="absolute inset-0 animate-skeleton bg-linear-to-r from-transparent via-surface to-transparent motion-reduce:hidden"
    ></div>
</div>
