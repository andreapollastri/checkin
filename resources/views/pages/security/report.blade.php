<x-layouts::auth :title="__('This was not me')">
    <div class="flex flex-col gap-6">
        @if ($done)
            <x-auth-header
                :title="__('Your account is safe again')"
                :description="__('Every session and application of your account was signed out, and we sent you a link to choose a new password. The administrators were told.')"
            />

            <flux:callout icon="shield-check" variant="success">
                <flux:callout.text>{{ __('Choose a new password from the email, then add a passkey or the authenticator app in Settings → Security if you have not yet.') }}</flux:callout.text>
            </flux:callout>

            <flux:button :href="route('login')" variant="primary" class="w-full">{{ __('Back to sign in') }}</flux:button>
        @else
            <x-auth-header
                :title="__('Was this you?')"
                :description="__('If you do not recognise this, secure your account: it signs you out everywhere and sends you a link to choose a new password.')"
            />

            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700">
                <dt class="text-zinc-500">{{ __('What') }}</dt><dd>{{ __($entry->event->label()) }}</dd>
                <dt class="text-zinc-500">{{ __('When') }}</dt><dd>{{ $entry->created_at->toDayDateTimeString() }} UTC</dd>
                <dt class="text-zinc-500">{{ __('Address') }}</dt><dd class="font-mono">{{ $entry->ip_address ?? '—' }}</dd>
                <dt class="text-zinc-500">{{ __('Browser') }}</dt><dd class="break-all text-xs">{{ $entry->user_agent ?? '—' }}</dd>
            </dl>

            <form method="POST" action="{{ request()->fullUrl() }}">
                @csrf
                <flux:button type="submit" variant="danger" icon="shield-exclamation" class="w-full" data-test="secure-account">
                    {{ __('This was not me: secure my account') }}
                </flux:button>
            </form>

            <flux:button :href="route('login')" variant="ghost" class="w-full">{{ __('It was me') }}</flux:button>
        @endif
    </div>
</x-layouts::auth>
