{{-- Help text for a control. Inside a field it is already connected; on its own it needs an `id` for `aria-describedby`. --}}
<p {{ $attributes->class('text-small text-muted') }}>{{ $slot }}</p>
