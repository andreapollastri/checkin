@props(['label', 'value', 'hint' => null, 'icon' => null, 'color' => 'zinc'])

@php
    $tone = match ($color) {
        'red' => 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300',
        'amber' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        'emerald' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        default => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
    };
@endphp

<div {{ $attributes->class('flex items-start justify-between gap-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900') }}>
    <div class="min-w-0">
        <flux:text class="text-xs font-medium uppercase tracking-wide">{{ $label }}</flux:text>
        <flux:heading size="xl" class="mt-1">{{ $value }}</flux:heading>
        @if ($hint)
            <flux:text class="mt-1 text-xs">{{ $hint }}</flux:text>
        @endif
    </div>
    @if ($icon)
        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg {{ $tone }}">
            <flux:icon :name="$icon" class="size-5" />
        </div>
    @endif
</div>
