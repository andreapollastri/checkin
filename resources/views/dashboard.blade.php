<x-layouts::app :title="__('Applications')">
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">{{ __('Hello, :name', ['name' => $user->name]) }}</flux:heading>
            <flux:text>{{ __('Pick an application: you will be signed in with your Checkin account.') }}</flux:text>
        </div>

        @unless ($hasSecondFactor)
            <flux:callout icon="shield-exclamation" variant="warning">
                <flux:callout.heading>{{ __('Protect your account') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('Add a passkey or a security key, or enable two-factor authentication, so a password alone is never enough.') }}
                </flux:callout.text>
                <x-slot name="actions">
                    <flux:button :href="route('security.edit')" size="sm" wire:navigate>{{ __('Security settings') }}</flux:button>
                </x-slot>
            </flux:callout>
        @endunless

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($clients as $client)
                <div class="flex flex-col justify-between gap-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="app-card">
                    <div class="flex items-start gap-3">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-base font-semibold uppercase dark:bg-zinc-800">
                            {{ \Illuminate\Support\Str::substr($client->name, 0, 1) }}
                        </div>
                        <div class="min-w-0">
                            <flux:heading class="truncate">{{ $client->name }}</flux:heading>
                            <flux:text class="text-sm">{{ $client->description ?: __('Sign in with Checkin') }}</flux:text>
                        </div>
                    </div>

                    @if ($client->launch_url)
                        <flux:button :href="$client->launch_url" variant="primary" size="sm" icon-trailing="arrow-up-right" class="w-full">
                            {{ __('Open') }}
                        </flux:button>
                    @else
                        <flux:text class="text-xs">{{ __('Open the application and choose ":label".', ['label' => __('Continue with Checkin')]) }}</flux:text>
                    @endif
                </div>
            @empty
                <div class="col-span-full rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
                    <flux:heading>{{ __('No applications yet') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('An administrator has not granted you access to any application.') }}</flux:text>
                </div>
            @endforelse
        </div>
    </div>
</x-layouts::app>
