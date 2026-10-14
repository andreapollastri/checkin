<x-layouts::auth :title="__('No access')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('You cannot use :app', ['app' => $client->name])"
            :description="$user->isSuspended()
                ? __('Your account is suspended. Contact an administrator.')
                : __('Your account (:email) is not allowed to sign in to this application. Ask an administrator to grant you access.', ['email' => $user->email])"
        />

        <div class="flex flex-col gap-3">
            <flux:button :href="route('dashboard')" variant="primary" class="w-full" wire:navigate>
                {{ __('Back to your applications') }}
            </flux:button>

            @if ($redirectUri)
                <flux:button :href="$redirectUri" variant="ghost" class="w-full">
                    {{ __('Back to :app', ['app' => $client->name]) }}
                </flux:button>
            @endif
        </div>
    </div>
</x-layouts::auth>
