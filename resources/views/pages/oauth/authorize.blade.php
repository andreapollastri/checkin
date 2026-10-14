<x-layouts::auth :title="__('Authorize :app', ['app' => $client->name])">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__(':app wants to sign you in', ['app' => $client->name])"
            :description="__('You are signed in as :name (:email).', ['name' => $user->name, 'email' => $user->email])"
        />

        @if ($client->description)
            <flux:text class="text-center">{{ $client->description }}</flux:text>
        @endif

        <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 divide-y divide-zinc-200 dark:divide-zinc-700">
            @forelse ($scopes as $scope)
                <div class="flex items-start gap-3 p-3 text-sm">
                    <flux:icon.check-circle class="size-5 shrink-0 text-emerald-500" />
                    <div>
                        <p class="font-medium">{{ $scope->description }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $scope->id }}</p>
                    </div>
                </div>
            @empty
                <div class="p-3 text-sm text-zinc-500">{{ __('No additional permissions are requested.') }}</div>
            @endforelse
        </div>

        <div class="flex flex-col gap-3">
            <form method="POST" action="{{ route('passport.authorizations.approve') }}">
                @csrf
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <flux:button variant="primary" type="submit" class="w-full" data-test="authorize-button">
                    {{ __('Continue to :app', ['app' => $client->name]) }}
                </flux:button>
            </form>

            <form method="POST" action="{{ route('passport.authorizations.deny') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <flux:button variant="ghost" type="submit" class="w-full" data-test="deny-button">
                    {{ __('Cancel') }}
                </flux:button>
            </form>
        </div>

        <flux:text class="text-center text-xs">
            {{ __('Not you?') }}
            <form method="POST" action="{{ route('logout') }}" class="inline">
                @csrf
                <button type="submit" class="underline">{{ __('Sign out') }}</button>
            </form>
        </flux:text>
    </div>
</x-layouts::auth>
