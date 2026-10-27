@props([
    'separator' => __('Or continue with email'),
])

@php
    $providers = \App\Enums\SocialProvider::enabled();
@endphp

@if ($providers !== [])
    <div {{ $attributes->merge(['class' => 'flex flex-col']) }}>
        @if (session('social.error'))
            <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" :text="session('social.error')" />
        @endif

        <div @class([
            'grid gap-2',
            'sm:grid-cols-2' => count($providers) === 2,
            'sm:grid-cols-3' => count($providers) === 3,
        ])>
            @foreach ($providers as $provider)
                <flux:button
                    :href="route('social.redirect', $provider)"
                    variant="outline"
                    class="w-full"
                    data-test="social-login-{{ $provider->value }}"
                >
                    <x-social-icon :provider="$provider" />
                    {{ count($providers) === 1 ? __('Continue with :provider', ['provider' => $provider->label()]) : $provider->label() }}
                </flux:button>
            @endforeach
        </div>

        @if ($separator)
            <div class="relative my-6">
                <div class="absolute inset-0 flex items-center">
                    <div class="w-full border-t border-zinc-200 dark:border-zinc-700"></div>
                </div>
                <div class="relative flex justify-center text-xs uppercase">
                    <span class="px-2 text-zinc-500 dark:text-zinc-400 bg-white dark:bg-neutral-950">
                        {{ $separator }}
                    </span>
                </div>
            </div>
        @endif
    </div>
@endif
