@props(['title', 'description' => null])

<div class="flex flex-wrap items-end justify-between gap-4">
    <div class="flex flex-col gap-1">
        <flux:heading size="xl">{{ $title }}</flux:heading>
        @if ($description)
            <flux:text>{{ $description }}</flux:text>
        @endif
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
