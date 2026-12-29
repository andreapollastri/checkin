<x-layouts::auth :title="__('No access')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('You cannot use :app', ['app' => $client->name])"
            :description="match ($reason ?? null) {
                'suspended', 'domain' => \App\Models\User::barredMessage($reason),
                'app_domain' => __('This application is open only to some e-mail domains, and :email is not in one of them. Ask an administrator.', ['email' => $user->email]),
                default => __('Your account (:email) is not allowed to sign in to this application. Ask an administrator to grant you access.', ['email' => $user->email]),
            }"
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
