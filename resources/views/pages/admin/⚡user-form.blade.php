<?php

use App\Enums\AccessEvent;
use App\Enums\ClientAccess;
use App\Enums\UserRole;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\AccountChanged;
use App\Notifications\SecurityAlert;
use App\Rules\AdmittedEmailDomain;
use App\Security\AccountSessions;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public ?User $user = null;

    public string $name = '';

    public string $email = '';

    public string $username = '';

    public string $role = 'user';

    public string $password = '';

    public bool $verified = true;

    public bool $suspended = false;

    /** @var list<string> */
    public array $clientIds = [];

    public bool $confirmingDelete = false;

    public function mount(?User $user = null): void
    {
        $this->user = $user?->exists ? $user : null;

        if ($this->user !== null) {
            $this->name = $this->user->name;
            $this->email = $this->user->email;
            $this->username = (string) $this->user->username;
            $this->role = $this->user->role->value;
            $this->verified = $this->user->hasVerifiedEmail();
            $this->suspended = $this->user->isSuspended();
            $this->clientIds = $this->user->clients()->pluck('oauth_clients.id')->all();
        }
    }

    public function rendering($view): void
    {
        $view->title($this->user === null ? __('Add person') : __('Edit :name', ['name' => $this->user->name]));
    }

    public function isSelf(): bool
    {
        return $this->user !== null && $this->user->is(auth()->user());
    }

    /**
     * Applications restricted to assigned people.
     *
     * @return Collection<int, Client>
     */
    #[Computed]
    public function restrictedClients(): Collection
    {
        return Client::query()->where('access', ClientAccess::Assigned->value)->orderBy('name')->get();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user?->id),
                // Only a new address is held to the allowed e-mail domains: somebody who is already
                // outside can still be renamed, suspended or deleted from here.
                Rule::when($this->user === null || strtolower(trim($this->email)) !== strtolower($this->user->email), [new AdmittedEmailDomain]),
            ],
            'username' => ['nullable', 'string', 'alpha_dash', 'max:64', Rule::unique('users', 'username')->ignore($this->user?->id)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'password' => ['nullable', 'string', PasswordRule::defaults()],
            'verified' => ['boolean'],
            'suspended' => ['boolean'],
            'clientIds' => ['array'],
            'clientIds.*' => ['string', Rule::exists('oauth_clients', 'id')],
        ]);

        $invite = false;
        $isNew = $this->user === null;
        $user = $this->user ?? new User;

        $user->fill([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'username' => $validated['username'] ?: null,
        ]);

        // The role is never mass-assigned; nobody changes their own.
        if (! $this->isSelf()) {
            $user->role = UserRole::from($validated['role']);
        }

        if ($validated['password'] !== null && $validated['password'] !== '') {
            $user->password = $validated['password'];
        } elseif ($isNew) {
            // Nobody knows this password; the invitation lets the person choose one.
            $user->password = Str::random(48);
            $invite = true;
        }

        $user->email_verified_at = $validated['verified'] ? ($user->email_verified_at ?? now()) : null;
        $user->suspended_at = ($validated['suspended'] && ! $this->isSelf()) ? ($user->suspended_at ?? now()) : null;

        // The audit log: what changed, never the password itself.
        $changes = collect($user->getDirty())->except(['password', 'remember_token', 'updated_at', 'created_at', 'uuid'])
            ->map(fn (mixed $value, string $key): mixed => $key === 'suspended_at' || $key === 'email_verified_at' ? $value !== null : $value)
            ->all();
        $passwordChanged = $user->isDirty('password') && ! $isNew;
        $suspension = $user->isDirty('suspended_at') && ! $isNew ? ($user->suspended_at !== null ? AccessEvent::UserSuspended : AccessEvent::UserReactivated) : null;

        $user->save();

        $assignments = $user->clients()->sync($validated['clientIds']);

        if ($isNew) {
            AccessLog::action(AccessEvent::UserCreated, $user, context: ['role' => $user->role->value, 'applications' => count($validated['clientIds'])]);
        } elseif ($changes !== [] || $passwordChanged || array_filter($assignments) !== []) {
            AccessLog::action(AccessEvent::UserUpdated, $user, context: array_filter([
                'changes' => array_diff_key($changes, ['suspended_at' => true]) ?: null,
                'password' => $passwordChanged ?: null,
                'applications' => array_filter($assignments) ?: null,
            ]));
        }

        if ($suspension !== null) {
            AccessLog::action($suspension, $user);
        }

        // A new administrator holds the keys of every account: the others hear of it.
        if ($user->isAdmin() && ($isNew || array_key_exists('role', $changes)) && config('checkin.security.alert_administrators', true)) {
            $entry = AccessLog::query()->where('user_id', $user->id)->whereIn('event', [AccessEvent::UserCreated->value, AccessEvent::UserUpdated->value])->latest('id')->first();
            $others = User::query()->where('role', UserRole::Admin->value)->whereNull('suspended_at')->whereKeyNot($user->id)->get();

            if ($entry !== null && $others->isNotEmpty()) {
                rescue(fn () => Notification::send($others, new SecurityAlert($entry, headline: __(':name is now an administrator', ['name' => $user->name.' <'.$user->email.'>']))));
            }
        }

        // A suspension, and a password somebody else chose, take effect now: every browser, every
        // "remember me" and the tokens of every application are signed out.
        if ($suspension === AccessEvent::UserSuspended || $passwordChanged) {
            app(AccountSessions::class)->revoke($user);
            AccessLog::action(AccessEvent::SessionsRevoked, $user, context: ['reason' => $suspension === AccessEvent::UserSuspended ? 'suspended' : 'password']);
        }

        if ($passwordChanged) {
            rescue(fn () => $user->notify(new AccountChanged(AccountChanged::PASSWORD, byAdministrator: true)));
        }

        if ($invite) {
            $status = Password::broker()->sendResetLink(['email' => $user->email]);

            Flux::toast(
                variant: $status === Password::RESET_LINK_SENT ? 'success' : 'warning',
                text: $status === Password::RESET_LINK_SENT
                    ? __(':name was added and received an invitation to choose a password.', ['name' => $user->name])
                    : __(':name was added but the invitation could not be sent.', ['name' => $user->name]),
            );
        } else {
            Flux::toast(variant: 'success', text: $isNew ? __(':name was added.', ['name' => $user->name]) : __('Changes saved.'));
        }

        $this->redirectRoute('admin.users.index', navigate: true);
    }

    /**
     * Google, GitHub or Microsoft identities connected to this person.
     *
     * @return Collection<int, SocialAccount>
     */
    #[Computed]
    public function socialAccounts(): Collection
    {
        return $this->user?->socialAccounts()->orderBy('provider')->get() ?? new Collection;
    }

    /**
     * Revoke a connected identity, e.g. when the external account was compromised.
     */
    public function disconnectSocialAccount(int $accountId): void
    {
        $account = $this->user?->socialAccounts()->find($accountId);

        if ($account === null) {
            return;
        }

        $account->delete();

        AccessLog::record(AccessEvent::SocialDisconnected, $this->user, context: ['provider' => $account->provider->value, 'by' => auth()->user()->email]);

        unset($this->socialAccounts);

        Flux::toast(variant: 'success', text: __(':provider disconnected.', ['provider' => $account->provider->label()]));
    }

    /**
     * For somebody who lost their phone or their key: the authenticator app, the passkeys and the
     * codes by email are removed, the account is signed out everywhere, and the person sets them up
     * again after signing in with the password. They are told by email.
     */
    public function resetSecondFactors(): void
    {
        if ($this->user === null || $this->isSelf()) {
            return;
        }

        $user = $this->user;
        $removed = array_filter([
            'app' => $user->two_factor_secret !== null,
            'passkeys' => $user->passkeys()->count(),
            'email' => $user->usesEmailCodes(),
        ]);

        if ($removed === []) {
            Flux::toast(text: __(':name has no second factor.', ['name' => $user->name]));

            return;
        }

        if ($user->two_factor_secret !== null) {
            app(DisableTwoFactorAuthentication::class)($user);
        }

        $user->passkeys()->delete();
        $user->forceFill(['email_two_factor_at' => null])->save();

        app(AccountSessions::class)->revoke($user);
        AccessLog::action(AccessEvent::SecondFactorsReset, $user, context: ['removed' => $removed]);
        rescue(fn () => $user->notify(new AccountChanged(AccountChanged::SECOND_FACTORS_RESET)));

        $this->user = $user->fresh();

        Flux::toast(variant: 'success', text: __('The second factors of :name were reset.', ['name' => $user->name]));
    }

    public function deleteUser(): void
    {
        if ($this->user === null || $this->isSelf()) {
            return;
        }

        $name = $this->user->name;
        $this->user->delete();
        AccessLog::action(AccessEvent::UserDeleted, context: ['account' => AccessLog::alias($this->user)]);

        Flux::toast(variant: 'success', text: __(':name was deleted.', ['name' => $name]));

        $this->redirectRoute('admin.users.index', navigate: true);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-admin.page-header :title="$user === null ? __('Add person') : $user->name" :description="$user === null ? __('A new Checkin account. Leave the password empty to e-mail an invitation.') : $user->email">
        <x-slot name="actions">
            <flux:button :href="route('admin.users.index')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('People') }}</flux:button>
            @if ($user !== null && ! $this->isSelf())
                <flux:button variant="danger" icon="trash" wire:click="$set('confirmingDelete', true)">{{ __('Delete') }}</flux:button>
            @endif
        </x-slot>
    </x-admin.page-header>

    <form wire:submit="save" class="grid gap-8 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" :label="__('Name')" required autofocus />
                <flux:input wire:model="email" :label="__('E-mail')" type="email" required :description="($allowed = \App\Access\EmailDomains::portal()) === [] ? null : __('Accounts are kept to: :domains.', ['domains' => \App\Access\EmailDomains::text($allowed)])" />
                <flux:input wire:model="username" :label="__('Username')" :description="__('Published to applications as preferred_username; the e-mail local part when empty.')" />
                <flux:select wire:model="role" :label="__('Role')" :disabled="$this->isSelf()">
                    @foreach (UserRole::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="sm:col-span-2">
                    <flux:input
                        wire:model="password"
                        :label="$user === null ? __('Password') : __('New password')"
                        type="password"
                        autocomplete="new-password"
                        viewable
                        :description="$user === null ? __('Leave empty to send an invitation: the person picks their own password.') : __('Leave empty to keep the current one.')"
                    />
                </div>
            </div>

            <flux:separator />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:switch wire:model="verified" :label="__('E-mail verified')" :description="__('Unverified people must confirm their address first.')" />
                <flux:switch wire:model="suspended" :label="__('Suspended')" :description="__('Cannot sign in anywhere.')" :disabled="$this->isSelf()" />
            </div>

            <div class="flex items-center gap-3">
                <flux:button type="submit" variant="primary" data-test="save-user">{{ $user === null ? __('Add person') : __('Save') }}</flux:button>
                <flux:button :href="route('admin.users.index')" variant="ghost" wire:navigate>{{ __('Cancel') }}</flux:button>
            </div>
        </div>

        <div class="flex flex-col gap-4">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Assigned applications') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('Applications restricted to assigned people. Those open to everyone are always available.') }}</flux:text>

                <div class="mt-4">
                    @if ($this->restrictedClients->isEmpty())
                        <flux:text class="text-xs">{{ __('No restricted application yet.') }}</flux:text>
                    @else
                        <flux:checkbox.group wire:model="clientIds">
                            @foreach ($this->restrictedClients as $client)
                                <flux:checkbox :value="$client->id" :label="$client->name" :description="$client->description" />
                            @endforeach
                        </flux:checkbox.group>
                    @endif
                </div>
            </div>

            @if ($user !== null)
                <div class="rounded-xl border border-zinc-200 p-5 text-sm dark:border-zinc-700">
                    <flux:heading>{{ __('Security') }}</flux:heading>
                    <dl class="mt-3 space-y-2">
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Two-factor (TOTP)') }}</dt><dd>{{ $user->two_factor_confirmed_at ? __('Enabled') : __('Off') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Passkeys') }}</dt><dd>{{ $user->passkeys()->count() }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Codes by email') }}</dt><dd>{{ $user->email_two_factor_at ? __('On') : __('Off') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Last sign-in') }}</dt><dd>{{ $user->last_login_at?->diffForHumans() ?? __('Never') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Subject (sub)') }}</dt><dd class="truncate font-mono text-xs" title="{{ $user->uuid }}">{{ Str::limit($user->uuid, 13) }}</dd></div>
                    </dl>
                    <flux:text class="mt-3 text-xs">{{ __('Second factors are set up by the person from Security settings.') }}</flux:text>
                    @if (! $this->isSelf() && $user->hasSecondFactor())
                        <flux:button
                            type="button"
                            size="sm"
                            variant="filled"
                            class="mt-3"
                            wire:click="resetSecondFactors"
                            wire:confirm="{{ __('Reset the second factors of :name? Their authenticator app, passkeys and codes by email are removed and the account is signed out everywhere: they sign in with the password and set them up again. Do it only once you know it is really them asking.', ['name' => $user->name]) }}"
                            data-test="reset-second-factors"
                        >{{ __('Reset second factors') }}</flux:button>
                    @endif
                </div>

                @if ($this->socialAccounts->isNotEmpty())
                    <div class="rounded-xl border border-zinc-200 p-5 text-sm dark:border-zinc-700">
                        <flux:heading>{{ __('Connected accounts') }}</flux:heading>
                        <flux:text class="mt-1 text-xs">{{ __('External identities that can sign in as this person.') }}</flux:text>

                        <ul class="mt-3 space-y-2">
                            @foreach ($this->socialAccounts as $account)
                                <li class="flex items-center justify-between gap-3" wire:key="social-{{ $account->id }}">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <x-social-icon :provider="$account->provider" />
                                        <span class="truncate" title="{{ $account->displayName() }}">{{ $account->displayName() }}</span>
                                    </div>
                                    <flux:button
                                        size="xs"
                                        variant="ghost"
                                        icon="x-mark"
                                        wire:click="disconnectSocialAccount({{ $account->id }})"
                                        wire:confirm="{{ __('Disconnect :provider from :name?', ['provider' => $account->provider->label(), 'name' => $user->name]) }}"
                                        :tooltip="__('Disconnect')"
                                    />
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endif
        </div>
    </form>

    @if ($user !== null)
        <flux:modal name="delete-user" wire:model="confirmingDelete" class="max-w-md md:min-w-md">
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Delete :name', ['name' => $user->name]) }}</flux:heading>
                    <flux:text>{{ __('Their passkeys, connected accounts, tokens and application assignments go with them. The applications keep their own local accounts.') }}</flux:text>
                </div>
                <div class="flex justify-end gap-3">
                    <flux:button variant="outline" wire:click="$set('confirmingDelete', false)">{{ __('Cancel') }}</flux:button>
                    <flux:button variant="danger" wire:click="deleteUser" data-test="confirm-delete-user">{{ __('Delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
