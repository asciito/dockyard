{{--
    The validation error of a control, with an icon so that it does not rely on colour.
    It renders nothing without a `message`.
--}}
@props([
    'message' => null,
])

@if ($message !== null)
    <p {{ $attributes->class('flex items-start gap-1 text-caption text-danger-ink') }}>
        <dock:icon name="x-circle" />
        <span>{{ $message }}</span>
    </p>
@endif
