{{--
    The progress of a flow in steps (componentes.md#stepper). From lg, a list: one circle per step,
    joined by a line, with its name and its state, the current one on a raised surface. Below lg,
    one line («Paso 2 de 4 · Recursos») with «Ver los N pasos», which opens the same list, over a
    thin bar with one piece per step. With `action`, the steps done or skipped are buttons that
    call it with their key. `sticky` keeps it in view while the page scrolls.
--}}
@props([
    'steps' => null,
    'action' => null,
    'label' => null,
    'sticky' => false,
])

@php
    $steps = \App\View\Components\Dock\RequiredProp::of('A stepper', 'steps', $steps);

    $sticky = filter_var($sticky, FILTER_VALIDATE_BOOLEAN);
@endphp

@php
    $steps = array_values($steps);
    $states = ['current', 'completed', 'skipped', 'pending'];

    foreach ($steps as $step) {
        if (! in_array($step['state'] ?? null, $states, true)) {
            throw new InvalidArgumentException('Unknown step state ['.($step['state'] ?? '').']. Use current, completed, skipped or pending.');
        }
    }

    $total = count($steps);
    $currentIndex = collect($steps)->search(fn (array $step) => $step['state'] === 'current');
    $current = $currentIndex === false ? null : $steps[$currentIndex];
    $position = $current === null
        ? __('Everything is ready')
        : __('Step :current of :total', ['current' => $currentIndex + 1, 'total' => $total]);
    $listId = 'dock-stepper-'.substr(md5(implode('|', array_column($steps, 'key'))), 0, 8);

    $status = fn (array $step) => match ($step['state']) {
        'current' => __('Current step'),
        'completed' => __('Done'),
        'skipped' => __('Skipped'),
        default => __('Pending'),
    };

    $circle = fn (array $step) => match ($step['state']) {
        'current' => 'bg-accent text-on-accent',
        'completed' => 'bg-accent-soft text-accent-ink',
        'skipped' => 'border border-dashed border-strong bg-surface text-muted',
        default => 'border border-strong bg-surface text-muted',
    };

    $piece = fn (array $step) => match ($step['state']) {
        'current', 'completed' => 'bg-accent',
        'skipped' => 'bg-accent-soft',
        default => 'bg-strong',
    };
@endphp

<nav
    {{
        $attributes->class([
            'flex flex-col gap-3',
            // At the top of the window while the page scrolls: as wide as its column, on the canvas, below lg;
            // beside the step, from lg.
            'sticky top-0 z-(--z-header) border-b border-subtle bg-canvas py-3 lg:top-8 lg:border-0 lg:bg-transparent lg:py-0' => $sticky,
        ])
    }}
    aria-label="{{ $label ?? __('Progress') }}"
    x-data="{ showingAll: false }"
>
    <div class="flex flex-col gap-2 lg:hidden">
        <div class="flex items-baseline justify-between gap-3">
            <p class="min-w-0 truncate text-small text-muted">
                {{ $position }}
                @if ($current !== null)
                    ·
                    <span class="font-medium text-ink">{{ $current['label'] }}</span>
                @endif
            </p>
            <dock:link
                class="shrink-0 text-small"
                aria-controls="{{ $listId }}"
                x-bind:aria-expanded="showingAll"
                x-on:click="showingAll = !showingAll"
            >
                <span x-show="!showingAll">{{ __('See all :count steps', ['count' => $total]) }}</span>
                <span x-show="showingAll" x-cloak>{{ __('Hide the steps') }}</span>
            </dock:link>
        </div>
        <ol class="flex gap-1" aria-hidden="true">
            @foreach ($steps as $step)
                <li @class(['h-1 min-w-0 flex-1 rounded-full', $piece($step)])></li>
            @endforeach
        </ol>
    </div>

    <div
        id="{{ $listId }}"
        class="hidden flex-col gap-2 lg:flex"
        x-bind:class="{ hidden: !showingAll, flex: showingAll }"
    >
        <p class="text-caption text-muted max-lg:hidden">{{ $position }}</p>
        <ol class="flex flex-col">
            @foreach ($steps as $index => $step)
                @php
                    $revisits = $action !== null && in_array($step['state'], ['completed', 'skipped'], true);
                    $rowClasses = [
                        'relative flex w-full items-center gap-3 rounded-lg px-2 py-1.5 text-start',
                        'border border-subtle bg-surface-raised' => $step['state'] === 'current',
                        'border border-transparent' => $step['state'] !== 'current',
                        'group hover:bg-hover focus-visible:focus-ring' => $revisits,
                    ];
                @endphp
                <li
                    wire:key="stepper-{{ $step['key'] }}"
                    class="relative pb-2 last:pb-0"
                    @if ($step['state'] === 'current') aria-current="step" @endif
                >
                    @if (! $loop->last)
                        {{-- The line to the next circle, under both circles. --}}
                        <span class="absolute top-6 -bottom-4 left-5 w-px bg-strong" aria-hidden="true"></span>
                    @endif

                    @if ($revisits)
                        <button
                            type="button"
                            @class($rowClasses)
                            wire:click="{{ $action }}({{ \Illuminate\Support\Js::from($step['key']) }})"
                        >
                    @else
                        <div @class($rowClasses)>
                    @endif
                    <span
                        @class([
                                'relative grid size-6 shrink-0 place-items-center rounded-full text-caption tabular-nums',
                                $circle($step),
                            ])
                        aria-hidden="true"
                    >
                        @if ($step['state'] === 'completed')
                            <dock:icon name="check" variant="micro" />
                        @else
                            {{ $index + 1 }}
                        @endif
                    </span>
                    <span class="flex min-w-0 flex-col">
                        <span class="text-small font-medium text-ink group-hover:underline">{{ $step['label'] }}</span>
                        <span class="text-caption text-muted">{{ $status($step) }}</span>
                    </span>
                    @if ($revisits)
                        </button>
                    @else
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
</nav>
