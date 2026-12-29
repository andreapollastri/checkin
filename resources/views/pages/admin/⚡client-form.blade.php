<?php

use App\Access\EmailDomains;
use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Enums\ClientAccess;
use App\Models\Client;
use App\Models\User;
use App\Oidc\RedirectUri;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    public const SECRET_FLASH = 'checkin.client_secret';

    #[Locked]
    public ?Client $client = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public string $launchUrl = '';

    public int $sort = 100;

    public string $redirectUris = '';

    public bool $trusted = true;

    public bool $disabled = false;

    public string $access = 'assigned';

    /** @var list<int> */
    public array $userIds = [];

    /** The `roles` claim of everyone without roles of their own here, comma separated. */
    public string $defaultRoles = '';

    /** The e-mail domains the application is kept to, comma separated; empty: any address. */
    public string $emailDomains = '';

    /**
     * The roles of each person in this application, comma separated, by person id.
     *
     * @var array<int|string, string>
     */
    public array $roles = [];

    /** The freshly generated secret, shown once. */
    #[Locked]
    public ?string $plainSecret = null;

    public bool $confirmingDelete = false;

    public bool $confirmingRegenerate = false;

    public function mount(?Client $client = null): void
    {
        $this->client = $client?->exists ? $client : null;

        if ($this->client !== null) {
            $this->name = $this->client->name;
            $this->slug = (string) $this->client->slug;
            $this->description = (string) $this->client->description;
            $this->launchUrl = (string) $this->client->launch_url;
            $this->sort = $this->client->sort;
            $this->redirectUris = implode("\n", $this->client->redirect_uris);
            $this->trusted = $this->client->trusted;
            $this->disabled = $this->client->revoked;
            $this->access = $this->client->access->value;
            $this->userIds = $this->client->users()->pluck('users.id')->all();
            $this->defaultRoles = implode(', ', $this->client->default_roles ?? []);
            $this->emailDomains = EmailDomains::text($this->client->emailDomains());
            $this->roles = $this->client->users()->get()
                ->mapWithKeys(fn (User $person): array => [$person->id => implode(', ', (array) (is_string($roles = $person->pivot->roles) ? json_decode($roles, true) : $roles))])
                ->filter()
                ->all();

            // Shown on this page load only.
            $secret = session()->pull(self::SECRET_FLASH);
            $this->plainSecret = is_string($secret) ? $secret : null;
        }
    }

    public function rendering($view): void
    {
        $view->title($this->client === null ? __('Register application') : $this->client->name);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function people(): Collection
    {
        return User::query()->orderBy('name')->get(['id', 'name', 'email']);
    }

    /**
     * Assigned people the e-mail domains typed would keep out: said before saving, not after.
     */
    #[Computed]
    public function peopleOutsideDomains(): int
    {
        $domains = EmailDomains::parse($this->emailDomains);

        if ($domains === [] || $this->access !== ClientAccess::Assigned->value) {
            return 0;
        }

        return $this->people->whereIn('id', array_map('intval', $this->userIds))
            ->reject(fn (User $person): bool => EmailDomains::match($domains, $person->email))
            ->count();
    }

    /**
     * @return list<string>
     */
    public function parsedRedirectUris(): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', $this->redirectUris) ?: []))));
    }

    /**
     * @return list<string>
     */
    private static function parseRoles(?string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $value)), fn (string $role): bool => $role !== '')));
    }

    public function save(): void
    {
        $this->redirectUris = implode("\n", $this->parsedRedirectUris());

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'alpha_dash', 'max:64', Rule::unique('oauth_clients', 'slug')->ignore($this->client?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'launchUrl' => ['nullable', 'url:http,https', 'max:500'],
            'sort' => ['required', 'integer', 'min:0', 'max:65535'],
            'redirectUris' => ['required', 'string'],
            'trusted' => ['boolean'],
            'disabled' => ['boolean'],
            'access' => ['required', Rule::enum(ClientAccess::class)],
            'userIds' => ['array'],
            'userIds.*' => ['integer', Rule::exists('users', 'id')],
            'defaultRoles' => ['nullable', 'string', 'max:500'],
            'emailDomains' => ['nullable', 'string', 'max:4000'],
            'roles' => ['array'],
            'roles.*' => ['nullable', 'string', 'max:500'],
        ]);

        foreach (['defaultRoles' => $this->defaultRoles, ...collect($this->roles)->mapWithKeys(fn ($value, $id) => ["roles.{$id}" => (string) $value])->all()] as $field => $value) {
            foreach (self::parseRoles($value) as $role) {
                if (! preg_match('/^[\w:.\/-]{1,64}$/u', $role)) {
                    $this->addError($field, __('":role" is not a role: letters, digits and _ : . / - only, up to 64.', ['role' => $role]));

                    return;
                }
            }
        }

        if (($rejected = EmailDomains::rejected($this->emailDomains)) !== []) {
            $this->addError('emailDomains', __('Not a domain: :entries. Write example.com, or *.example.com for its subdomains.', ['entries' => Str::limit(implode(', ', $rejected), 120)]));

            return;
        }

        if (count($domains = EmailDomains::parse($this->emailDomains)) > EmailDomains::MAX) {
            $this->addError('emailDomains', __('At most :max domains.', ['max' => EmailDomains::MAX]));

            return;
        }

        $uris = $this->parsedRedirectUris();

        foreach ($uris as $uri) {
            if (($problem = RedirectUri::problem($uri)) !== null) {
                $this->addError('redirectUris', $problem);

                return;
            }
        }

        $isNew = $this->client === null;
        $client = $this->client ?? new Client;
        $plainSecret = null;

        $client->forceFill([
            'name' => $validated['name'],
            'slug' => $validated['slug'] ?: Str::slug($validated['name']),
            'description' => $validated['description'] ?: null,
            'launch_url' => $validated['launchUrl'] ?: null,
            'sort' => $validated['sort'],
            'redirect_uris' => $uris,
            'trusted' => $validated['trusted'],
            'revoked' => $validated['disabled'],
            'access' => ClientAccess::from($validated['access']),
        ]);

        if ($isNew) {
            $plainSecret = Str::random(40);
            $client->forceFill([
                'secret' => $plainSecret,
                'provider' => 'users',
                'grant_types' => ['authorization_code', 'refresh_token'],
            ]);
        }

        $client->default_roles = self::parseRoles($this->defaultRoles) ?: null;
        $client->allowed_email_domains = $domains ?: null;
        $changes = collect($client->getDirty())->except(['secret', 'updated_at', 'created_at'])->keys()->all();
        $client->save();

        // Assigned people may sign in; with roles of their own, a person is listed in an open application too.
        $people = $validated['access'] === ClientAccess::Assigned->value
            ? $validated['userIds']
            : array_keys(array_filter(array_map(fn ($value): array => self::parseRoles((string) $value), $this->roles)));
        $assignments = $client->users()->sync(collect($people)->mapWithKeys(fn ($id): array => [
            (int) $id => ['roles' => ($roles = self::parseRoles((string) ($this->roles[$id] ?? ''))) === [] ? null : json_encode($roles)],
        ])->all());

        if ($isNew) {
            AccessLog::action(AccessEvent::ClientCreated, client: $client, context: ['access' => $client->access->value, 'trusted' => $client->trusted]);
        } elseif ($changes !== [] || array_filter($assignments) !== []) {
            AccessLog::action(AccessEvent::ClientUpdated, client: $client, context: array_filter([
                'changes' => $changes ?: null,
                'people' => array_filter($assignments) ?: null,
            ]));
        }

        if ($isNew) {
            session()->flash(self::SECRET_FLASH, $plainSecret);
            Flux::toast(variant: 'success', text: __(':name was registered. Copy its secret now.', ['name' => $client->name]));
            $this->redirectRoute('admin.clients.edit', $client, navigate: true);

            return;
        }

        Flux::toast(variant: 'success', text: __('Changes saved.'));
        $this->redirectRoute('admin.clients.index', navigate: true);
    }

    public function regenerateSecret(): void
    {
        if ($this->client === null) {
            return;
        }

        $plainSecret = Str::random(40);
        $this->client->forceFill(['secret' => $plainSecret])->save();
        AccessLog::action(AccessEvent::SecretRegenerated, client: $this->client);

        $this->plainSecret = $plainSecret;
        $this->confirmingRegenerate = false;

        Flux::toast(variant: 'success', text: __('A new secret was generated; the old one no longer works.'));
    }

    public function deleteClient(): void
    {
        if ($this->client === null) {
            return;
        }

        $name = $this->client->name;
        AccessLog::action(AccessEvent::ClientDeleted, context: ['application' => $name, 'id' => $this->client->getKey()]);
        $this->client->delete();

        Flux::toast(variant: 'success', text: __(':name was deleted.', ['name' => $name]));

        $this->redirectRoute('admin.clients.index', navigate: true);
    }

    /**
     * The lines for the application's .env: a product of the family reads SSO_OIDC_*, the checkin-client package CHECKIN_*.
     */
    public function envSnippet(): string
    {
        if ($this->client === null) {
            return '';
        }

        $secret = $this->plainSecret ?? '';

        return "# A product of the family (Boogle, Hackly, Hub, IndieStats, Johnny, Newsletter, Studio)\n"
            .$this->client->productEnvironment($secret)."\n\n"
            ."# Any other Laravel app, with andreapollastri/checkin-client\n"
            .$this->client->packageEnvironment($secret);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-admin.page-header :title="$client === null ? __('Register application') : $client->name" :description="$client === null ? __('An application that signs people in with Checkin.') : ($client->description ?: $client->slug)">
        <x-slot name="actions">
            <flux:button :href="route('admin.clients.index')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Applications') }}</flux:button>
            @if ($client !== null)
                <flux:button variant="filled" icon="arrow-path" wire:click="$set('confirmingRegenerate', true)">{{ __('Regenerate secret') }}</flux:button>
                <flux:button variant="danger" icon="trash" wire:click="$set('confirmingDelete', true)">{{ __('Delete') }}</flux:button>
            @endif
        </x-slot>
    </x-admin.page-header>

    @if ($plainSecret)
        <flux:callout icon="key" variant="warning" data-test="client-secret">
            <flux:callout.heading>{{ __('Client secret — copy it now') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('It is stored hashed and will not be shown again. Paste these lines in the application\'s .env:') }}
                <pre class="mt-3 overflow-x-auto rounded-lg bg-zinc-900 p-3 font-mono text-xs leading-relaxed text-zinc-100">{{ $this->envSnippet() }}</pre>
            </flux:callout.text>
        </flux:callout>
    @endif

    @if ($client !== null)
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input :value="$client->getKey()" :label="__('Client ID')" readonly copyable class="font-mono" />
            <flux:input :value="\App\Oidc\IdTokenBuilder::issuer().'/.well-known/openid-configuration'" :label="__('Discovery URL')" readonly copyable />
        </div>
    @endif

    <form wire:submit="save" class="grid gap-8 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" :label="__('Name')" required autofocus />
                <flux:input wire:model="slug" :label="__('Slug')" :description="__('Derived from the name when empty.')" />
                <div class="sm:col-span-2">
                    <flux:textarea wire:model="description" :label="__('Description')" rows="2" :description="__('Shown on the consent screen and on the launcher.')" />
                </div>
                <div class="sm:col-span-2">
                    <flux:input wire:model="launchUrl" :label="__('Launch URL')" type="url" placeholder="https://app.example.com/auth/sso/checkin" :description="__('Opened from the launcher, and signs the person straight in: a product of the family at /auth/sso/checkin, the checkin-client package at /auth/checkin/redirect.')" />
                </div>
                <div class="sm:col-span-2">
                    <flux:textarea wire:model="redirectUris" :label="__('Redirect URIs')" rows="3" placeholder="https://app.example.com/auth/sso/checkin/callback" :description="__('One per line, exact matches only. A product of the family: {app url}/auth/sso/checkin/callback; the checkin-client package: {app url}/auth/checkin/callback.')" required />
                </div>
                <flux:input wire:model="sort" :label="__('Sort')" type="number" min="0" :description="__('Lower comes first on the launcher.')" />
            </div>

            <flux:separator />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:switch wire:model="trusted" :label="__('Trusted (first-party)')" :description="__('Skips the consent screen. Keep on for your own applications.')" />
                <flux:switch wire:model="disabled" :label="__('Disabled')" :description="__('Nobody can sign in to a disabled application.')" />
            </div>

            <div class="flex items-center gap-3">
                <flux:button type="submit" variant="primary" data-test="save-client">{{ $client === null ? __('Register application') : __('Save') }}</flux:button>
                <flux:button :href="route('admin.clients.index')" variant="ghost" wire:navigate>{{ __('Cancel') }}</flux:button>
            </div>
        </div>

        <div class="flex flex-col gap-4">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:radio.group wire:model.live="access" :label="__('Who can sign in')">
                    @foreach (ClientAccess::cases() as $case)
                        <flux:radio :value="$case->value" :label="$case->label()" :description="$case->description()" />
                    @endforeach
                </flux:radio.group>

                <div class="mt-5">
                    <flux:input wire:model.live.debounce.500ms="emailDomains" :label="__('Allowed e-mail domains')" placeholder="example.com, *.example.org" class="font-mono" autocomplete="off" :description="__('Empty: any address. With a list, only addresses in these domains sign in — on top of the choice above. example.com is that domain alone; *.example.com is every name under it.')" data-test="client-email-domains" />

                    @if ($this->peopleOutsideDomains > 0)
                        <flux:text class="mt-2 text-xs text-amber-700 dark:text-amber-400" data-test="client-domains-outside">
                            {{ trans_choice('{1} :count of the assigned people has an address outside these domains and will not come in.|[2,*] :count of the assigned people have an address outside these domains and will not come in.', $this->peopleOutsideDomains, ['count' => $this->peopleOutsideDomains]) }}
                        </flux:text>
                    @endif
                </div>

                @if ($access === ClientAccess::Assigned->value)
                    <div class="mt-5">
                        <flux:heading size="sm">{{ __('Assigned people') }}</flux:heading>
                        <div class="mt-3 max-h-80 overflow-y-auto">
                            @if ($this->people->isEmpty())
                                <flux:text class="text-xs">{{ __('No people yet.') }}</flux:text>
                            @else
                                <flux:checkbox.group wire:model.live="userIds">
                                    @foreach ($this->people as $person)
                                        <flux:checkbox :value="$person->id" :label="$person->name" :description="$person->email" />
                                    @endforeach
                                </flux:checkbox.group>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="client-roles">
                <flux:heading size="sm">{{ __('Roles') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('Sent in the `roles` claim when the application asks for the roles scope. The application maps them onto its own roles: with the products of the family, in Single sign-on → Role claim "roles".') }}</flux:text>

                <div class="mt-4">
                    <flux:input wire:model="defaultRoles" :label="__('Default roles')" placeholder="member" :description="__('For everyone without roles of their own here. Comma separated.')" />
                </div>

                @php($rolePeople = $access === ClientAccess::Assigned->value ? $this->people->whereIn('id', array_map('intval', $userIds)) : $this->people)
                @if ($rolePeople->isNotEmpty())
                    <div class="mt-4 flex max-h-80 flex-col gap-3 overflow-y-auto">
                        @foreach ($rolePeople as $person)
                            <flux:input wire:model="roles.{{ $person->id }}" :label="$person->name" size="sm" placeholder="{{ $defaultRoles ?: 'admin, member' }}" wire:key="roles-{{ $person->id }}" />
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </form>

    @if ($client !== null)
        <flux:modal name="regenerate-secret" wire:model="confirmingRegenerate" class="max-w-md md:min-w-md">
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Regenerate the secret?') }}</flux:heading>
                    <flux:text>{{ __('The current secret stops working immediately: update the application right after (SSO_OIDC_CLIENT_SECRET, or CHECKIN_CLIENT_SECRET with the package).') }}</flux:text>
                </div>
                <div class="flex justify-end gap-3">
                    <flux:button variant="outline" wire:click="$set('confirmingRegenerate', false)">{{ __('Cancel') }}</flux:button>
                    <flux:button variant="primary" wire:click="regenerateSecret" data-test="confirm-regenerate">{{ __('Regenerate') }}</flux:button>
                </div>
            </div>
        </flux:modal>

        <flux:modal name="delete-client" wire:model="confirmingDelete" class="max-w-md md:min-w-md">
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Delete :name', ['name' => $client->name]) }}</flux:heading>
                    <flux:text>{{ __('Its tokens and assignments are removed; people can no longer sign in to it with Checkin.') }}</flux:text>
                </div>
                <div class="flex justify-end gap-3">
                    <flux:button variant="outline" wire:click="$set('confirmingDelete', false)">{{ __('Cancel') }}</flux:button>
                    <flux:button variant="danger" wire:click="deleteClient" data-test="confirm-delete-client">{{ __('Delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
