<?php

use App\Auth\EmailCodes;
use App\Concerns\PasswordValidationRules;
use App\Enums\AccessEvent;
use App\Enums\SocialProvider;
use App\Models\AccessLog;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

new #[Title('Security settings')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;

    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    /** Google, GitHub, Microsoft: those enabled, with the identity connected to this account if any. */
    #[Locked]
    public array $socialAccounts = [];

    /** A second factor is required of this account (CHECKIN_REQUIRE_SECOND_FACTOR). */
    #[Locked]
    public bool $secondFactorRequired = false;

    /** Codes by email as a second factor. */
    #[Locked]
    public bool $emailCodesEnabled = false;

    /** A code is on its way to prove the mailbox before they are switched on. */
    #[Locked]
    public bool $emailCodePending = false;

    public string $emailCode = '';

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }

        $this->loadSocialAccounts();

        $this->secondFactorRequired = auth()->user()->requiresSecondFactor();
        $this->emailCodesEnabled = auth()->user()->usesEmailCodes();
        $this->emailCodePending = app(EmailCodes::class)->isPending(session()->driver(), 'setup');
    }

    /**
     * The last sign-ins and attempts on this account, each with "this was not me".
     *
     * @return \Illuminate\Support\Collection<int, AccessLog>
     */
    #[\Livewire\Attributes\Computed]
    public function activity(): \Illuminate\Support\Collection
    {
        return auth()->user()->accessLogs()
            ->whereIn('event', [AccessEvent::Login->value, AccessEvent::Failed->value, AccessEvent::TwoFactorFailed->value, AccessEvent::AccountLocked->value, AccessEvent::NewDevice->value])
            ->latest('id')
            ->limit(8)
            ->get();
    }

    /**
     * "This was not me", from the list: the same as the link in the emails.
     */
    public function report(int $id): void
    {
        $entry = auth()->user()->accessLogs()->findOrFail($id);

        $this->redirect($entry->reportUrl());
    }

    /**
     * Sends the code that proves the mailbox before codes by email are switched on.
     */
    public function sendEmailCode(EmailCodes $codes): void
    {
        if (($problem = $codes->send(auth()->user(), session()->driver(), 'setup')) !== null) {
            $this->addError('emailCode', $problem);

            return;
        }

        $this->emailCodePending = true;
        $this->emailCode = '';

        Flux::toast(text: __('We sent a code to :email.', ['email' => auth()->user()->email]));
    }

    public function enableEmailCodes(EmailCodes $codes): void
    {
        $this->validate(['emailCode' => ['required', 'string', 'max:12']]);

        if (! $codes->check(auth()->user(), session()->driver(), 'setup', $this->emailCode)) {
            $this->emailCodePending = $codes->isPending(session()->driver(), 'setup');
            $this->addError('emailCode', __('The code is not right.'));

            return;
        }

        auth()->user()->forceFill(['email_two_factor_at' => now()])->save();
        AccessLog::record(AccessEvent::EmailCodesEnabled, auth()->user());

        $this->emailCodesEnabled = true;
        $this->emailCodePending = false;
        $this->emailCode = '';

        Flux::toast(variant: 'success', text: __('Codes by email are on: you will be asked for one after your password.'));
    }

    public function disableEmailCodes(): void
    {
        if ($this->isLastRequiredFactor('email')) {
            Flux::toast(variant: 'warning', text: __('A second factor is required for your account: add another one first.'));

            return;
        }

        auth()->user()->forceFill(['email_two_factor_at' => null])->save();
        AccessLog::record(AccessEvent::EmailCodesDisabled, auth()->user());

        $this->emailCodesEnabled = false;

        Flux::toast(text: __('Codes by email are off.'));
    }

    /**
     * A required second factor (CHECKIN_REQUIRE_SECOND_FACTOR) keeps at least one in place.
     */
    private function isLastRequiredFactor(string $method): bool
    {
        if (! $this->secondFactorRequired) {
            return false;
        }

        $user = auth()->user();
        $others = array_filter([
            'app' => $method !== 'app' && $user->hasEnabledTwoFactorAuthentication(),
            'passkey' => $method !== 'passkey' ? $user->passkeys()->exists() : $user->passkeys()->count() > 1,
            'email' => $method !== 'email' && $user->usesEmailCodes(),
        ]);

        return $others === [];
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        // Whoever held the old password is out: every other session closes and every other
        // "remember me" cookie dies with its token; this browser stays signed in.
        Auth::logoutOtherDevices($validated['password']);

        AccessLog::record(AccessEvent::PasswordChanged, Auth::user());
        rescue(fn () => Auth::user()->notify(new \App\Notifications\AccountChanged(\App\Notifications\AccountChanged::PASSWORD, request()->ip())));

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('Password updated. Your other sessions are closed.'));
    }

    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                // Registered at the previous address of this installation: it no longer answers here.
                'stale' => ($changed = app(\App\Branding\Branding::class)->domainChangedAt()) !== null && $passkey->created_at->lessThanOrEqualTo($changed),
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    /**
     * Show the delete confirmation modal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Delete the passkey.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        if ($this->isLastRequiredFactor('passkey')) {
            $this->closeDeleteModal();
            Flux::toast(variant: 'warning', text: __('A second factor is required for your account: add another one first.'));

            return;
        }

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    /**
     * Close the delete confirmation modal.
     */
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    /**
     * Load the enabled providers and the identities connected to them.
     */
    public function loadSocialAccounts(): void
    {
        $connected = auth()->user()->socialAccounts()->get()->keyBy(fn ($account) => $account->provider->value);

        $this->socialAccounts = collect(SocialProvider::enabled())
            ->map(fn (SocialProvider $provider) => [
                'provider' => $provider->value,
                'label' => $provider->label(),
                'account' => ($account = $connected->get($provider->value)) ? [
                    'name' => $account->displayName(),
                    'connected_at_diff' => $account->created_at->diffForHumans(),
                    'last_used_at_diff' => $account->last_used_at?->diffForHumans(),
                ] : null,
            ])
            ->all();
    }

    /**
     * Disconnect a provider: it can no longer be used to sign in to this account.
     */
    public function disconnectSocialAccount(string $provider): void
    {
        $provider = SocialProvider::from($provider);

        if (auth()->user()->socialAccounts()->where('provider', $provider->value)->delete() > 0) {
            AccessLog::record(AccessEvent::SocialDisconnected, auth()->user(), context: ['provider' => $provider->value]);

            Flux::toast(variant: 'success', text: __(':provider disconnected.', ['provider' => $provider->label()]));
        }

        $this->loadSocialAccounts();
    }

    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        if ($this->isLastRequiredFactor('app')) {
            Flux::toast(variant: 'warning', text: __('A second factor is required for your account: add another one first.'));

            return;
        }

        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Security settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Update password')" :subheading="__('Ensure your account is using a long, random password to stay secure')">
        @if ($secondFactorRequired && ! $twoFactorEnabled && ! $emailCodesEnabled && $passkeys === [])
            <flux:callout variant="warning" icon="shield-exclamation" class="mt-6" data-test="second-factor-required">
                <flux:callout.heading>{{ __('Add a second factor to go on') }}</flux:callout.heading>
                <flux:callout.text>{{ __('It is required for your account: a passkey, the authenticator app or codes by email. Your applications open once one is set up.') }}</flux:callout.text>
            </flux:callout>
        @endif

        @if (collect($passkeys)->contains('stale', true))
            <flux:callout variant="warning" icon="key" class="mt-6" data-test="stale-passkeys">
                <flux:callout.heading>{{ __('Some of your passkeys no longer work here') }}</flux:callout.heading>
                <flux:callout.text>{{ __('This portal changed its address, and a passkey is bound to the address it was created at. Remove the ones marked below and add them again.') }}</flux:callout.text>
            </flux:callout>
        @endif

        <form method="POST" wire:submit="updatePassword" class="mt-6 space-y-6">
            <flux:input
                wire:model="current_password"
                :label="__('Current password')"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />
            <flux:input
                wire:model="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-password-button">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </form>

        @if ($canManageTwoFactor)
            <section class="mt-12">
                <flux:heading>{{ __('Two-factor authentication') }}</flux:heading>
                <flux:subheading>{{ __('Manage your two-factor authentication settings') }}</flux:subheading>

                <div class="flex flex-col w-full mx-auto space-y-6 text-sm" wire:cloak>
                    @if ($twoFactorEnabled)
                        <div class="space-y-4">
                            <flux:text>
                                {{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}
                            </flux:text>

                            <div class="flex justify-start">
                                <flux:button
                                    variant="danger"
                                    wire:click="disable"
                                >
                                    {{ __('Disable 2FA') }}
                                </flux:button>
                            </div>

                            <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                        </div>
                    @else
                        <div class="space-y-4">
                            <flux:text variant="subtle">
                                {{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}
                            </flux:text>

                            <flux:modal.trigger name="two-factor-setup-modal">
                                <flux:button
                                    variant="primary"
                                    wire:click="$dispatch('start-two-factor-setup')"
                                >
                                    {{ __('Enable 2FA') }}
                                </flux:button>
                            </flux:modal.trigger>

                            <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                        </div>
                    @endif
                </div>
            </section>
        @endif

        @if ($canManagePasskeys)
            <section class="mt-12">
                <flux:heading>{{ __('Passkeys') }}</flux:heading>
                <flux:subheading>{{ __('Manage your passkeys for passwordless sign-in') }}</flux:subheading>

                <div class="mt-6 flex flex-col w-full mx-auto space-y-6 text-sm" wire:cloak>
                    <div class="border rounded-lg border-zinc-200 dark:border-zinc-700 overflow-hidden">
                        @forelse ($passkeys as $passkey)
                            <div class="flex items-center justify-between p-4 {{ ! $loop->last ? 'border-b border-zinc-200 dark:border-zinc-700' : '' }}">
                                <div class="flex items-center gap-4">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                                        <flux:icon.key class="size-5 text-zinc-500 dark:text-zinc-400" />
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2.5">
                                            <p class="font-medium tracking-tight">{{ $passkey['name'] }}</p>
                                            @if ($passkey['stale'] ?? false)
                                                <flux:badge size="sm" color="amber">{{ __('previous address') }}</flux:badge>
                                            @endif
                                            @if ($passkey['authenticator'])
                                                <flux:badge size="sm">{{ $passkey['authenticator'] }}</flux:badge>
                                            @endif
                                        </div>
                                        <p class="text-zinc-500 dark:text-zinc-400 text-xs">
                                            {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                            @if ($passkey['last_used_at_diff'])
                                                <span class="opacity-50 mx-1">/</span>
                                                {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="confirmDelete({{ $passkey['id'] }})"
                                    class="text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/50"
                                />
                            </div>
                        @empty
                            <div class="p-8 text-center">
                                <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                                    <flux:icon.key class="size-7 text-zinc-400 dark:text-zinc-500" />
                                </div>
                                <p class="font-medium">{{ __('No passkeys yet') }}</p>
                                <flux:text class="mt-1">{{ __('Add a passkey to sign in without a password') }}</flux:text>
                            </div>
                        @endforelse
                    </div>

                    <x-passkey-registration />
                </div>
            </section>
        @endif
        <section class="mt-12" data-test="email-codes">
            <flux:heading>{{ __('Codes by email') }}</flux:heading>
            <flux:subheading>{{ __('A second factor without an app: after your password, a 6-digit code arrives at :email.', ['email' => auth()->user()->email]) }}</flux:subheading>

            <div class="mt-6 space-y-4 text-sm">
                @if ($emailCodesEnabled)
                    <div class="flex items-center gap-3">
                        <flux:badge color="green" icon="check">{{ __('On') }}</flux:badge>
                        <flux:button variant="danger" size="sm" wire:click="disableEmailCodes">{{ __('Turn off') }}</flux:button>
                    </div>
                @elseif ($emailCodePending)
                    <form wire:submit="enableEmailCodes" class="flex flex-wrap items-end gap-3">
                        <div class="w-48">
                            <flux:input wire:model="emailCode" :label="__('Code from the email')" inputmode="numeric" autocomplete="one-time-code" maxlength="12" />
                        </div>
                        <flux:button type="submit" variant="primary">{{ __('Turn on') }}</flux:button>
                        <flux:button variant="ghost" wire:click="sendEmailCode">{{ __('Send me a new code') }}</flux:button>
                    </form>
                    @error('emailCode')<flux:text color="red">{{ $message }}</flux:text>@enderror
                @else
                    <flux:button variant="primary" icon="envelope" wire:click="sendEmailCode">{{ __('Send me a code to turn them on') }}</flux:button>
                    @error('emailCode')<flux:text color="red">{{ $message }}</flux:text>@enderror
                @endif
            </div>
        </section>

        <section class="mt-12" data-test="recent-activity">
            <flux:heading>{{ __('Recent activity') }}</flux:heading>
            <flux:subheading>{{ __('Sign-ins and failed attempts on your account. Something you do not recognise? Report it: you are signed out everywhere and get a link to choose a new password.') }}</flux:subheading>

            <div class="mt-6 border rounded-lg border-zinc-200 dark:border-zinc-700 overflow-hidden text-sm">
                @forelse ($this->activity as $entry)
                    <div class="flex items-center justify-between gap-4 p-3 {{ ! $loop->last ? 'border-b border-zinc-200 dark:border-zinc-700' : '' }}" wire:key="activity-{{ $entry->id }}">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <flux:badge size="sm" :color="$entry->event->color()">{{ __($entry->event->label()) }}</flux:badge>
                                <span class="text-xs text-zinc-500">{{ $entry->created_at->diffForHumans() }}</span>
                                @if ($entry->reported_at)<flux:badge size="sm" color="red">{{ __('reported') }}</flux:badge>@endif
                            </div>
                            <p class="mt-1 truncate text-xs text-zinc-500">{{ $entry->ip_address }} · {{ \Illuminate\Support\Str::limit((string) $entry->user_agent, 70) }}</p>
                        </div>
                        @unless ($entry->reported_at)
                            <flux:button size="sm" variant="ghost" wire:click="report({{ $entry->id }})" class="shrink-0">{{ __('Not me') }}</flux:button>
                        @endunless
                    </div>
                @empty
                    <div class="p-4 text-center text-zinc-500">{{ __('Nothing yet.') }}</div>
                @endforelse
            </div>
        </section>

        @if ($socialAccounts !== [])
            <section class="mt-12">
                <flux:heading>{{ __('Connected accounts') }}</flux:heading>
                <flux:subheading>{{ __('Sign in with Google, GitHub or Microsoft instead of your password. Your second factor still applies.') }}</flux:subheading>

                <div class="mt-6 flex flex-col w-full mx-auto space-y-4 text-sm">
                    @if (session('social.error'))
                        <flux:callout variant="danger" icon="exclamation-triangle" :text="session('social.error')" />
                    @elseif (session('social.status'))
                        <flux:callout variant="success" icon="check-circle" :text="session('social.status')" />
                    @endif

                    <div class="border rounded-lg border-zinc-200 dark:border-zinc-700 overflow-hidden">
                        @foreach ($socialAccounts as $social)
                            <div class="flex items-center justify-between gap-4 p-4 {{ ! $loop->last ? 'border-b border-zinc-200 dark:border-zinc-700' : '' }}" data-test="social-account-{{ $social['provider'] }}">
                                <div class="flex min-w-0 items-center gap-4">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                                        <x-social-icon :provider="\App\Enums\SocialProvider::from($social['provider'])" class="size-5" />
                                    </div>
                                    <div class="min-w-0 space-y-1">
                                        <p class="font-medium tracking-tight">{{ $social['label'] }}</p>
                                        <p class="truncate text-zinc-500 dark:text-zinc-400 text-xs">
                                            @if ($social['account'])
                                                {{ $social['account']['name'] }}
                                                <span class="opacity-50 mx-1">/</span>
                                                {{ $social['account']['last_used_at_diff'] ? __('Last used :time', ['time' => $social['account']['last_used_at_diff']]) : __('Connected :time', ['time' => $social['account']['connected_at_diff']]) }}
                                            @else
                                                {{ __('Not connected') }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                @if ($social['account'])
                                    <flux:button
                                        variant="ghost"
                                        size="sm"
                                        wire:click="disconnectSocialAccount('{{ $social['provider'] }}')"
                                        wire:confirm="{{ __('Disconnect :provider? You will no longer be able to use it to sign in.', ['provider' => $social['label']]) }}"
                                        class="text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/50"
                                    >
                                        {{ __('Disconnect') }}
                                    </flux:button>
                                @else
                                    <flux:button variant="outline" size="sm" :href="route('social.link', $social['provider'])">
                                        {{ __('Connect') }}
                                    </flux:button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    </x-pages::settings.layout>

    <flux:modal
        name="delete-passkey-modal"
        class="max-w-md md:min-w-md"
        @close="closeDeleteModal"
        wire:model="showDeleteModal"
    >
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Remove passkey') }}</flux:heading>
                <flux:text>
                    {{ __('Are you sure you want to remove the passkey ":name"? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName]) }}
                </flux:text>
            </div>

            <div class="flex gap-3 justify-end">
                <flux:button
                    variant="outline"
                    wire:click="closeDeleteModal"
                >
                    {{ __('Cancel') }}
                </flux:button>
                <flux:button
                    variant="danger"
                    wire:click="deletePasskey"
                >
                    {{ __('Remove passkey') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</section>
