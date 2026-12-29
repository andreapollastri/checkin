<?php

use App\Concerns\ProfileValidationRules;
use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;
use App\Notifications\AccountChanged;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';

    /** Asked for when the address changes: it is the way back into the account. */
    public string $current_password = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    #[Computed]
    public function emailChanged(): bool
    {
        return Str::lower(trim($this->email)) !== Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        /** @var User $user */
        $user = Auth::user();
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if (! $user->isDirty()) {
            Flux::toast(text: __('Nothing to save.'));

            return;
        }

        $previous = $user->getOriginal('email');
        $emailChanged = $user->isDirty('email');
        $nameChanged = $user->isDirty('name');

        if ($emailChanged) {
            // The address receives the password links: whoever changes it proves the password first,
            // so a session left open is not enough to take the account.
            try {
                $this->validate(['current_password' => ['required', 'string', 'current_password']]);
            } catch (ValidationException $exception) {
                $this->reset('current_password');

                throw $exception;
            }

            $user->email_verified_at = null;
        }

        $user->save();
        $this->reset('current_password');

        if ($nameChanged) {
            AccessLog::record(AccessEvent::ProfileUpdated, $user, context: ['changed' => ['name']]);
        }

        if ($emailChanged) {
            AccessLog::record(AccessEvent::EmailChanged, $user, context: ['from' => $previous]);

            // The address that is left hears of it; the new one receives the link that confirms it.
            // Until then no application is told the new address, and none receives new tokens.
            rescue(fn () => Notification::route('mail', [$previous => $user->name])->notify(new AccountChanged(AccountChanged::EMAIL, request()->ip(), $user->email)));
            rescue(fn () => $user->sendEmailVerificationNotification());

            Flux::toast(variant: 'success', text: __('Profile updated. Confirm the new address with the link we sent to it.'));

            return;
        }

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model.live.debounce.300ms="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->emailChanged)
                    <div class="mt-4" wire:key="confirm-email-change">
                        <flux:input wire:model="current_password" :label="__('Your password')" type="password" autocomplete="current-password" viewable :description="__('To change the address: it is where the password links go. The old address is told, and the new one must be confirmed before any application sees it.')" data-test="profile-current-password" />
                    </div>
                @endif

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>

            </div>
        </form>

        <section class="mt-10 space-y-4">
            <div class="relative">
                <flux:heading>{{ __('Your data') }}</flux:heading>
                <flux:subheading>{{ __('Everything this installation holds about you — your account, your second factors, the applications you may open and what the audit log says — as a file. Secrets are never in it.') }}</flux:subheading>
            </div>

            <flux:button :href="route('profile.export')" icon="arrow-down-tray" variant="filled" data-test="export-data-button">{{ __('Download my data') }}</flux:button>
        </section>

        @if ($this->showDeleteUser)
            <livewire:pages::settings.delete-user-form />
        @endif
    </x-pages::settings.layout>
</section>
