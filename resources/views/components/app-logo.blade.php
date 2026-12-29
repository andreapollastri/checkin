@props([
    'sidebar' => false,
])

@php
    $brand = app(\App\Branding\Branding::class);
    // A wordmark already says the name: nothing is written beside it.
    $wide = $brand->logoIsWide();
    $name = $wide ? null : $brand->name();
    $box = $wide ? 'flex h-8 max-w-44 items-center' : 'flex aspect-square size-8 items-center justify-center';
@endphp

@if($sidebar)
    <flux:sidebar.brand :name="$name" {{ $attributes }}>
        <x-slot name="logo" :class="$box">
            <x-app-logo-icon size="8" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="$name" {{ $attributes }}>
        <x-slot name="logo" :class="$box">
            <x-app-logo-icon size="8" />
        </x-slot>
    </flux:brand>
@endif
