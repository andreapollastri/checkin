<?php

use App\Access\EmailDomains;
use App\Access\PortalDomains;
use App\Branding\BrandImage;
use App\Branding\Branding;
use App\Branding\Color;
use App\Branding\DomainCheck;
use App\Branding\Font;
use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;
use App\Notifications\SecurityAlert;
use App\Settings\Settings;
use Flux\Flux;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Administration → Branding: the name, the logo and the icon, the colours, the typeface and the
 * picture of the sign-in page; the domain of the installation, and the e-mail domains that may
 * have an account. Everything typed here is validated before it is stored, and what reaches a
 * page is either escaped text, a value computed by App\Branding (a colour, a font of the list) or
 * a picture this installation drew again.
 */
new #[Title('Branding')] class extends Component {
    use WithFileUploads;

    public string $name = '';

    public string $primary = '';

    public string $secondary = '';

    public string $panel = '';

    public string $font = '';

    public string $headline = '';

    public string $caption = '';

    public string $privacyUrl = '';

    public string $termsUrl = '';

    /** @var TemporaryUploadedFile|null the picture beside the sign-in form */
    public $image = null;

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    /** @var TemporaryUploadedFile|null the logo where the page is dark */
    public $logoDark = null;

    /** @var TemporaryUploadedFile|null the icon of the browser tab */
    public $favicon = null;

    /** The upload fields of the page, and the picture each one is. */
    private const array UPLOADS = [
        'logo' => BrandImage::LOGO,
        'logoDark' => BrandImage::LOGO_DARK,
        'favicon' => BrandImage::FAVICON,
        'image' => BrandImage::SIGN_IN,
    ];

    public string $domain = '';

    public bool $confirmingDomain = false;

    public bool $understood = false;

    public string $emailDomains = '';

    public bool $confirmingEmailDomains = false;

    public function mount(Settings $settings, Branding $branding): void
    {
        $this->emailDomains = EmailDomains::text(EmailDomains::portal());
        $this->name = (string) $settings->string('brand.name');
        $this->primary = Color::normalize($settings->get('brand.primary')) ?? '';
        $this->secondary = Color::normalize($settings->get('brand.secondary')) ?? '';
        $this->panel = Color::normalize($settings->get('brand.panel')) ?? '';
        $this->font = $branding->font()->value;
        $this->headline = (string) $settings->string('brand.headline');
        $this->caption = (string) $settings->string('brand.caption');
        $this->privacyUrl = (string) $settings->string('brand.privacy_url');
        $this->termsUrl = (string) $settings->string('brand.terms_url');
        $this->domain = (string) $branding->domain();
    }

    public function branding(): Branding
    {
        return app(Branding::class);
    }

    /**
     * The colours as they would be used: what was typed when it is a colour, the current one otherwise.
     *
     * @return array{primary: string, secondary: string, panel: string, foreground: string}
     */
    #[Computed]
    public function preview(): array
    {
        $primary = Color::normalize($this->primary) ?? Branding::DEFAULT_PRIMARY;

        return [
            'primary' => $primary,
            'secondary' => Color::normalize($this->secondary) ?? Color::mix($primary, '#ffffff', 0.35),
            'panel' => Color::normalize($this->panel) ?? Branding::DEFAULT_PANEL,
            'foreground' => Color::foreground($primary),
        ];
    }

    /**
     * People whose passkeys stop answering when the domain changes, and those with nothing else.
     *
     * @return array{with: int, only: int}
     */
    #[Computed]
    public function passkeyPeople(): array
    {
        return [
            'with' => User::query()->whereHas('passkeys')->count(),
            'only' => User::query()->whereHas('passkeys')->whereNull('two_factor_confirmed_at')->whereNull('email_two_factor_at')->count(),
        ];
    }

    /**
     * A file is checked as soon as it arrives: its type by its content, its weight, its size.
     */
    public function updated(string $property): void
    {
        if (isset(self::UPLOADS[$property])) {
            $this->validateOnly($property, [$property => BrandImage::rules(self::UPLOADS[$property])], $this->uploadMessages());
        }
    }

    /**
     * @return array<string, string>
     */
    private function uploadMessages(): array
    {
        $messages = [];

        foreach (self::UPLOADS as $field => $kind) {
            $messages[$field.'.dimensions'] = __('The picture must be at least :width × :height pixels.', BrandImage::limits($kind));
            $messages[$field.'.max'] = __('The picture may weigh up to :megabytes MB.', BrandImage::limits($kind));
            $messages[$field.'.mimes'] = $messages[$field.'.mimetypes'] = __('A JPEG, PNG or WebP picture: no SVG, no ICO.');
        }

        return $messages;
    }

    public function save(Settings $settings): void
    {
        $validated = $this->validate([
            'name' => ['nullable', 'string', 'max:60', 'not_regex:/[\x00-\x1F\x7F<>]/u'],
            'primary' => ['nullable', 'string', 'regex:/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'secondary' => ['nullable', 'string', 'regex:/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'panel' => ['nullable', 'string', 'regex:/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'font' => ['required', Rule::enum(Font::class)],
            'headline' => ['nullable', 'string', 'max:120', 'not_regex:/[<>]/'],
            'caption' => ['nullable', 'string', 'max:240', 'not_regex:/[<>]/'],
            'privacyUrl' => ['nullable', 'url:http,https', 'max:500'],
            'termsUrl' => ['nullable', 'url:http,https', 'max:500'],
            ...array_map(fn (string $kind): array => BrandImage::rules($kind), self::UPLOADS),
        ], [
            'name.not_regex' => __('The name cannot contain < or > or control characters.'),
            'primary.regex' => __('A colour is written #rrggbb, like #db2777.'),
            'secondary.regex' => __('A colour is written #rrggbb, like #db2777.'),
            'panel.regex' => __('A colour is written #rrggbb, like #db2777.'),
            ...$this->uploadMessages(),
        ]);

        $values = [
            'brand.name' => trim((string) $validated['name']) ?: null,
            'brand.primary' => Color::normalize($validated['primary']),
            'brand.secondary' => Color::normalize($validated['secondary']),
            'brand.panel' => Color::normalize($validated['panel']),
            'brand.font' => $validated['font'] === Font::DEFAULT->value ? null : $validated['font'],
            'brand.headline' => trim((string) $validated['headline']) ?: null,
            'brand.caption' => trim((string) $validated['caption']) ?: null,
            'brand.privacy_url' => $validated['privacyUrl'] ?: null,
            'brand.terms_url' => $validated['termsUrl'] ?: null,
        ];

        // The default colour is not a choice: leaving it keeps following Checkin's own.
        if ($values['brand.primary'] === Branding::DEFAULT_PRIMARY && $values['brand.secondary'] === null && $values['brand.panel'] === null) {
            $values['brand.primary'] = null;
        }

        $changed = array_keys(array_filter($values, fn (mixed $value, string $key): bool => $settings->get($key) !== $value, ARRAY_FILTER_USE_BOTH));

        // Every picture is drawn again before anything is stored: if one cannot be, none is kept.
        $stored = [];

        foreach (self::UPLOADS as $field => $kind) {
            if (! $this->{$field} instanceof TemporaryUploadedFile) {
                continue;
            }

            try {
                $stored[$field] = BrandImage::store($this->{$field}, $kind);
            } catch (Throwable $exception) {
                array_map(fn (array $picture) => BrandImage::delete($picture['path']), $stored);
                $this->addError($field, __('The picture could not be used: :reason', ['reason' => $exception->getMessage()]));

                return;
            }
        }

        $replaced = [];

        foreach ($stored as $field => $picture) {
            $kind = self::UPLOADS[$field];
            $previous = $this->branding()->picture($kind);
            $values[BrandImage::setting($kind)] = $picture;
            $changed[] = BrandImage::setting($kind);

            if ($previous !== null && $previous['path'] !== $picture['path']) {
                $replaced[] = $previous['path'];
            }

            rescue(fn () => $this->{$field}->delete());
            $this->{$field} = null;
        }

        $settings->put($values);
        $this->branding()->refresh();
        array_map(BrandImage::delete(...), $replaced);

        if ($changed !== []) {
            AccessLog::action(AccessEvent::SettingsUpdated, context: ['changed' => array_map(fn (string $key): string => substr($key, 6), $changed)]);
        }

        $this->primary = (string) ($values['brand.primary'] ?? '');
        $this->secondary = (string) ($values['brand.secondary'] ?? '');
        $this->panel = (string) ($values['brand.panel'] ?? '');

        Flux::toast(variant: 'success', text: __('Branding saved.'));
    }

    public function removeImage(Settings $settings): void
    {
        $this->removePicture($settings, BrandImage::SIGN_IN);
    }

    /**
     * Takes a picture away: the page goes back to what Checkin draws by itself.
     */
    public function removePicture(Settings $settings, string $kind): void
    {
        if (! BrandImage::isKind($kind) || $this->branding()->picture($kind) === null) {
            return;
        }

        // A logo for the dark theme has no meaning without its logo: they leave together.
        $kinds = $kind === BrandImage::LOGO ? [BrandImage::LOGO, BrandImage::LOGO_DARK] : [$kind];
        $paths = [];

        foreach ($kinds as $one) {
            $paths[] = $this->branding()->picture($one)['path'] ?? null;
        }

        $settings->put(array_fill_keys(array_map(BrandImage::setting(...), $kinds), null));
        array_map(BrandImage::delete(...), $paths);
        $this->branding()->refresh();

        AccessLog::action(AccessEvent::SettingsUpdated, context: ['changed' => array_map(fn (string $one): string => substr(BrandImage::setting($one), 6), $kinds), 'removed' => true]);

        Flux::toast(variant: 'success', text: match ($kind) {
            BrandImage::SIGN_IN => __('The picture was removed: the sign-in page draws its own again.'),
            BrandImage::FAVICON => __('The icon was removed: the tab shows the padlock again.'),
            BrandImage::LOGO_DARK => __('The logo for the dark theme was removed: the other one is shown on both.'),
            default => __('The logo was removed: the padlock is back.'),
        });
    }

    /**
     * Asks for the domain typed: shows what changing it means before anything happens.
     */
    public function reviewDomain(): void
    {
        if (($domain = $this->domainTyped()) === null) {
            return;
        }

        $this->domain = $domain;
        $this->understood = false;
        $this->confirmingDomain = true;
    }

    /**
     * The domain in the field when it can be asked for: a plain public name, not the current one.
     * Checked again at every step — the field travels through the browser.
     */
    private function domainTyped(): ?string
    {
        $this->resetErrorBag('domain');
        $domain = Branding::hostname($this->domain);

        if ($domain === null || ! str_contains($domain, '.')) {
            $this->addError('domain', __('Write the domain alone, like login.example.com: no https://, no path, no port.'));

            return null;
        }

        if ($domain === $this->branding()->host()) {
            $this->addError('domain', __(':domain is already the address of this installation.', ['domain' => $domain]));

            return null;
        }

        return $domain;
    }

    /**
     * Makes the domain the address of this installation, once Checkin has seen itself answer there.
     */
    public function useDomain(DomainCheck $check): void
    {
        if (($domain = $this->domainTyped()) === null) {
            $this->confirmingDomain = false;

            return;
        }

        if (! $this->understood) {
            $this->addError('understood', __('Confirm that you have read what changes.'));

            return;
        }

        /** @var User $admin */
        $admin = auth()->user();

        // Passkeys are bound to the address: whoever changes it must be able to come back without one.
        if ($admin->passkeys()->exists() && ! $admin->hasEnabledTwoFactorAuthentication() && ! $admin->usesEmailCodes() && $admin->requiresSecondFactor()) {
            $this->addError('understood', __('Your only second factor is a passkey, and passkeys do not follow a change of domain: add an authenticator app or codes by email in Settings → Security first, or you could not sign in again.'));

            return;
        }

        if (($problem = $check->verify($domain)) !== null) {
            $this->confirmingDomain = false;
            $this->addError('domain', $problem);

            return;
        }

        $this->changeDomain($check, $domain);

        // The pages live at the new address from now on: this session stays behind.
        $this->redirect($this->branding()->url().'/login');
    }

    public function resetDomain(DomainCheck $check): void
    {
        if ($this->branding()->domain() === null) {
            return;
        }

        $this->changeDomain($check, null);
        $this->domain = '';

        $this->redirect($this->branding()->url().'/login');
    }

    /**
     * The accounts the list in the field would leave outside: how many, and a few of them.
     *
     * @return array{count: int, sample: string}
     */
    #[Computed]
    public function emailDomainOutsiders(): array
    {
        $outside = app(PortalDomains::class)->outside(EmailDomains::parse($this->emailDomains));

        return ['count' => $outside->count(), 'sample' => $outside->take(4)->implode(', ').($outside->count() > 4 ? '…' : '')];
    }

    /**
     * Asks for the list typed: stores it at once when it leaves nobody outside, and says who it
     * leaves outside first when it does.
     */
    public function reviewEmailDomains(PortalDomains $portal): void
    {
        if (($domains = $this->emailDomainsTyped($portal)) === null) {
            return;
        }

        $this->emailDomains = EmailDomains::text($domains);
        unset($this->emailDomainOutsiders);

        if ($portal->outside($domains)->isNotEmpty()) {
            $this->confirmingEmailDomains = true;

            return;
        }

        $this->saveEmailDomains($portal);
    }

    /**
     * Stores the list. Checked again here: the field travels through the browser.
     */
    public function saveEmailDomains(PortalDomains $portal): void
    {
        $this->confirmingEmailDomains = false;

        if (($domains = $this->emailDomainsTyped($portal)) === null) {
            return;
        }

        $changed = $domains !== $portal->current();
        $outside = $portal->store($domains);
        $this->emailDomains = EmailDomains::text($domains);

        // Who may have an account is what the whole installation rests on: the other administrators hear of it.
        if ($changed && config('checkin.security.alert_administrators', true)) {
            $entry = AccessLog::query()->where('event', AccessEvent::SettingsUpdated->value)->latest('id')->first();
            $others = User::query()->where('role', 'admin')->whereNull('suspended_at')->whereKeyNot(auth()->id())->get();

            if ($entry !== null && $others->isNotEmpty()) {
                rescue(fn () => Notification::send($others, new SecurityAlert($entry, headline: $domains === []
                    ? __('Every e-mail address may have an account again')
                    : __('Accounts are now kept to: :domains', ['domains' => EmailDomains::text($domains)]))));
            }
        }

        Flux::toast(variant: 'success', text: match (true) {
            $domains === [] => __('Every address may have an account.'),
            $outside > 0 => trans_choice('{1} Saved. :count account is outside the list and was signed out.|[2,*] Saved. :count accounts are outside the list and were signed out.', $outside, ['count' => $outside]),
            default => __('Saved: accounts are kept to these domains.'),
        });
    }

    /**
     * The list in the field when it can be stored: domains only, and none that locks an
     * administrator out — the one who is typing first of all.
     *
     * @return list<string>|null
     */
    private function emailDomainsTyped(PortalDomains $portal): ?array
    {
        $this->resetErrorBag('emailDomains');

        if (($rejected = EmailDomains::rejected($this->emailDomains)) !== []) {
            $this->addError('emailDomains', __('Not a domain: :entries. Write example.com, or *.example.com for its subdomains.', ['entries' => Str::limit(implode(', ', $rejected), 120)]));

            return null;
        }

        $domains = EmailDomains::parse($this->emailDomains);

        if (count($domains) > EmailDomains::MAX) {
            $this->addError('emailDomains', __('At most :max domains.', ['max' => EmailDomains::MAX]));

            return null;
        }

        /** @var User $admin */
        $admin = auth()->user();

        if (! EmailDomains::match($domains, $admin->email)) {
            $this->addError('emailDomains', __('Your own address, :email, is outside this list: you would be signed out and could not come back.', ['email' => $admin->email]));

            return null;
        }

        if (($others = $portal->administratorsOutside($domains))->isNotEmpty()) {
            $this->addError('emailDomains', __('These administrators could not sign in any more: :people. Add their domain, or change their role first.', ['people' => Str::limit($others->implode(', '), 160)]));

            return null;
        }

        return $domains;
    }

    private function changeDomain(DomainCheck $check, ?string $domain): void
    {
        $from = $this->branding()->host();
        $check->activate($domain);
        $this->confirmingDomain = false;

        $entry = AccessLog::action(AccessEvent::DomainChanged, context: ['from' => $from, 'to' => $this->branding()->host()]);

        // Every administrator hears of it: the address is what the applications and the passkeys trust.
        if ($entry !== null && config('checkin.security.alert_administrators', true)) {
            $administrators = User::query()->where('role', 'admin')->whereNull('suspended_at')->get();
            rescue(fn () => Notification::send($administrators, new SecurityAlert($entry)));
        }
    }
}; ?>

@php
    $branding = $this->branding();
    $stored = $branding->image();
    $preview = $this->preview;
    $configuredHost = parse_url($branding->configuredUrl(), PHP_URL_HOST);
@endphp

<div class="flex w-full flex-col gap-6">
    <x-admin.page-header :title="__('Branding')" :description="__('The name, the logo, the colours, the typeface and the picture of the sign-in page; the domain, and who may have an account.')" />

    <form wire:submit="save" class="grid gap-8 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Name') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('On every page, in the title of the browser and in the emails. Empty: :name.', ['name' => $branding->configuredName()]) }}</flux:text>
                <div class="mt-4">
                    <flux:input wire:model="name" :label="__('Name')" :placeholder="$branding->configuredName()" maxlength="60" data-test="brand-name" />
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="brand-logo-card">
                <flux:heading>{{ __('Logo and icon') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('Your logo in place of the padlock, at the top of every page, and your icon on the browser tab. JPEG, PNG or WebP — no SVG: each file is drawn again before it is stored, transparency kept, and served by this installation.') }}</flux:text>

                <div class="mt-4 grid gap-5 sm:grid-cols-2">
                    @foreach ([
                        'logo' => [BrandImage::LOGO, __('Logo'), __('Up to :megabytes MB, at least :width × :height. One at least twice as wide as tall is a wordmark: the name is not written beside it.', BrandImage::limits(BrandImage::LOGO)), 'bg-white'],
                        'logoDark' => [BrandImage::LOGO_DARK, __('Logo on dark'), __('Optional: shown with the dark theme. Without it the same logo is used on both.'), 'bg-zinc-900'],
                        'favicon' => [BrandImage::FAVICON, __('Icon'), __('The icon of the browser tab and of the home screen. Up to :megabytes KB, at least :width × :height; a picture that is not square is centred on one.', ['megabytes' => BrandImage::limits(BrandImage::FAVICON)['megabytes'] * 1024] + BrandImage::limits(BrandImage::FAVICON)), 'bg-white'],
                    ] as $field => [$kind, $label, $help, $ground])
                        <div wire:key="upload-{{ $field }}">
                            <flux:input type="file" wire:model="{{ $field }}" :label="$label" accept="image/jpeg,image/png,image/webp" :description="$help" data-test="brand-{{ $kind }}" />
                            <div wire:loading wire:target="{{ $field }}" class="mt-2 text-xs text-zinc-500">{{ __('Uploading…') }}</div>

                            @if ($branding->picture($kind) !== null)
                                <div class="mt-3 flex items-center gap-3">
                                    <span class="flex h-12 min-w-12 items-center justify-center rounded-lg px-2 ring-1 ring-black/10 dark:ring-white/15 {{ $ground }}">
                                        <img src="{{ $branding->pictureUrl($kind) }}" alt="" class="max-h-8 max-w-40 object-contain" data-test="brand-{{ $kind }}-preview" />
                                    </span>
                                    <flux:button type="button" size="sm" variant="ghost" icon="trash" wire:click="removePicture('{{ $kind }}')" wire:confirm="{{ $kind === BrandImage::LOGO ? __('Remove the logo? The padlock comes back, and the logo for the dark theme leaves with it.') : __('Remove it?') }}" data-test="remove-brand-{{ $kind }}">{{ __('Remove') }}</flux:button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Colours') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('One colour is enough: Checkin derives the shades for the light and the dark theme and keeps text readable on each (WCAG contrast). Empty: Checkin\'s own.') }}</flux:text>

                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    @foreach (['primary' => [__('Primary'), __('Buttons, links, focus.'), Branding::DEFAULT_PRIMARY], 'secondary' => [__('Second colour'), __('Glow of the sign-in panel.'), $preview['secondary']], 'panel' => [__('Panel background'), __('Ground of the sign-in panel.'), Branding::DEFAULT_PANEL]] as $field => [$label, $help, $fallback])
                        <div wire:key="colour-{{ $field }}">
                            <flux:input wire:model.live.debounce.400ms="{{ $field }}" :label="$label" :description="$help" :placeholder="$fallback" maxlength="7" class="font-mono" data-test="brand-{{ $field }}">
                                <x-slot name="iconTrailing">
                                    <span class="block size-5 rounded-md ring-1 ring-black/10 dark:ring-white/20" style="background: {{ $preview[$field] }}"></span>
                                </x-slot>
                            </flux:input>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Typeface') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('Every typeface of the list is served by this installation: no visitor is sent to a font host. "System" loads none.') }}</flux:text>
                <div class="mt-4 max-w-sm">
                    <flux:select wire:model="font" :label="__('Typeface')" data-test="brand-font">
                        @foreach (Font::cases() as $case)
                            <flux:select.option :value="$case->value">{{ $case->label() }}{{ $case === Font::DEFAULT ? ' — '.__('default') : '' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Sign-in page') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('Beside the form, from 1024 pixels: a picture of yours instead of the drawing, and the words over it.') }}</flux:text>

                <div class="mt-4 grid gap-4">
                    <div>
                        <flux:input type="file" wire:model="image" :label="__('Picture')" accept="image/jpeg,image/png,image/webp" :description="__('JPEG, PNG or WebP, up to :size MB, at least :width × :height. It is drawn again before it is stored: nothing hidden in the file, and no trace of where it was taken, stays in it.', ['size' => intdiv(BrandImage::MAX_KILOBYTES, 1024), 'width' => BrandImage::MIN_WIDTH, 'height' => BrandImage::MIN_HEIGHT])" data-test="brand-image" />
                        <div wire:loading wire:target="image" class="mt-2 text-xs text-zinc-500">{{ __('Uploading…') }}</div>

                        @if ($stored !== null)
                            <div class="mt-3 flex items-center gap-3">
                                <img src="{{ $branding->imageUrl() }}" alt="" class="h-16 w-28 rounded-lg object-cover ring-1 ring-black/10 dark:ring-white/10" />
                                <flux:button type="button" size="sm" variant="ghost" icon="trash" wire:click="removeImage" wire:confirm="{{ __('Remove the picture? The sign-in page draws its own again.') }}" data-test="remove-brand-image">{{ __('Remove') }}</flux:button>
                            </div>
                        @endif
                    </div>

                    <flux:textarea wire:model="headline" :label="__('Motto')" rows="2" maxlength="120" :placeholder="__('One account.').PHP_EOL.__('Every app.')" :description="__('Two lines: the second takes the brand colours.')" />
                    <flux:textarea wire:model="caption" :label="__('Words under the motto')" rows="2" maxlength="240" :placeholder="__('Sign in once, with a passkey, and open every app of the family you may use.')" />
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading>{{ __('Privacy and terms') }}</flux:heading>
                <flux:text class="mt-1 text-xs">{{ __('Linked under the sign-in form, where people can read how their data is used before they type anything (GDPR, art. 13).') }}</flux:text>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="privacyUrl" type="url" :label="__('Privacy notice')" placeholder="https://example.com/privacy" />
                    <flux:input wire:model="termsUrl" type="url" :label="__('Terms of use')" placeholder="https://example.com/terms" />
                </div>
            </div>

            <div class="flex items-center gap-3">
                <flux:button type="submit" variant="primary" data-test="save-branding">{{ __('Save') }}</flux:button>
                <flux:text class="text-xs">{{ __('Changes are written to the audit log.') }}</flux:text>
            </div>
        </div>

        <div class="flex flex-col gap-4">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:heading size="sm">{{ __('Preview') }}</flux:heading>
                <div class="mt-3 overflow-hidden rounded-xl p-5" style="background: {{ $preview['panel'] }}; background-image: radial-gradient(60% 70% at 20% 10%, {{ $preview['primary'] }}b3, transparent 70%), radial-gradient(50% 60% at 95% 90%, {{ $preview['secondary'] }}66, transparent 70%);">
                    <p class="text-lg font-semibold leading-tight text-white">{{ $this->headline !== '' ? strtok($this->headline, "\n") : __('One account.') }}</p>
                    <p class="text-lg font-semibold leading-tight" style="color: {{ $preview['secondary'] }}">{{ $this->headline !== '' ? trim((string) substr($this->headline, strlen((string) strtok($this->headline, "\n")))) : __('Every app.') }}</p>
                    <span class="mt-4 inline-flex rounded-lg px-3 py-1.5 text-sm font-medium" style="background: {{ $preview['primary'] }}; color: {{ $preview['foreground'] }}">{{ __('Log in') }}</span>
                </div>
                <flux:text class="mt-3 text-xs">{{ __('Open the sign-in page in a private window to see it whole.') }}</flux:text>
            </div>
        </div>
    </form>

    <flux:separator />

    <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="brand-domain">
        <flux:heading>{{ __('Domain') }}</flux:heading>
        <flux:text class="mt-1 text-xs">
            {{ __('The address of this installation: the one in every link and email, the issuer the applications trust, and the one passkeys are bound to. Now:') }}
            <span class="font-mono">{{ $branding->url() }}</span>
            @if ($branding->domain() !== null)
                · {{ __('configured as :host, which keeps answering for the applications.', ['host' => $configuredHost]) }}
            @endif
        </flux:text>

        <div class="mt-4 flex flex-wrap items-end gap-3">
            <div class="min-w-64 flex-1">
                <flux:input wire:model="domain" :label="__('Domain')" placeholder="login.example.com" class="font-mono" autocomplete="off" data-test="brand-domain-input" />
            </div>
            <flux:button type="button" variant="filled" wire:click="reviewDomain" data-test="review-domain">{{ __('Use this domain…') }}</flux:button>
            @if ($branding->domain() !== null)
                <flux:button type="button" variant="ghost" wire:click="resetDomain" wire:confirm="{{ __('Go back to :host? Links, the issuer and passkeys follow it again; update the applications that were given the other address.', ['host' => $configuredHost]) }}" data-test="reset-domain">{{ __('Back to :host', ['host' => $configuredHost]) }}</flux:button>
            @endif
        </div>

        <flux:text class="mt-3 text-xs">{{ __('Point the DNS record and the web server (with its certificate) to this installation first: Checkin asks for itself at the domain, over HTTPS, and changes nothing unless it answers. From the server: php artisan checkin:domain.') }}</flux:text>
    </div>

    <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="email-domains">
        <flux:heading>{{ __('Allowed e-mail domains') }}</flux:heading>
        <flux:text class="mt-1 text-xs">{{ __('Who may have an account here, by the domain of their address. Empty: any address. With a list, an address outside it cannot be registered, invited or chosen, and the accounts that already have one are signed out and cannot sign in until the list admits them again. Each application can be kept to fewer domains on its own page.') }}</flux:text>

        <div class="mt-4 flex flex-wrap items-end gap-3">
            <div class="min-w-64 flex-1">
                <flux:input wire:model="emailDomains" :label="__('E-mail domains')" placeholder="example.com, *.example.org" class="font-mono" autocomplete="off" data-test="email-domains-input" />
            </div>
            <flux:button type="button" variant="filled" wire:click="reviewEmailDomains" data-test="save-email-domains">{{ __('Save domains') }}</flux:button>
        </div>

        <flux:text class="mt-3 text-xs">{{ __('Separated by commas. example.com is that domain alone; *.example.com is every name under it. From the server: php artisan checkin:email-domains.') }}</flux:text>
    </div>

    <flux:modal name="confirm-email-domains" wire:model="confirmingEmailDomains" class="max-w-lg md:min-w-lg">
        <div class="space-y-5">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Keep accounts to these domains?') }}</flux:heading>
                <flux:text class="font-mono text-xs">{{ $emailDomains }}</flux:text>
            </div>

            <flux:text data-test="email-domains-outside">
                {{ trans_choice('{1} :count account has an address outside the list (:sample).|[2,*] :count accounts have an address outside the list (:sample).', $this->emailDomainOutsiders['count'], $this->emailDomainOutsiders) }}
                {{ __('They are signed out everywhere, now, and cannot sign in. Nothing of theirs is deleted: they come back when the list admits them again, or when an administrator changes their address.') }}
            </flux:text>

            <div class="flex justify-end gap-3">
                <flux:button variant="outline" wire:click="$set('confirmingEmailDomains', false)">{{ __('Cancel') }}</flux:button>
                <flux:button variant="primary" wire:click="saveEmailDomains" data-test="confirm-email-domains">{{ __('Save and sign them out') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="confirm-domain" wire:model="confirmingDomain" class="max-w-lg md:min-w-lg">
        <div class="space-y-5">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Move to :domain?', ['domain' => $domain]) }}</flux:heading>
                <flux:text>{{ __('Checkin first asks for itself at https://:domain. If it answers, from that moment:', ['domain' => $domain]) }}</flux:text>
            </div>

            <ul class="list-disc space-y-2 ps-5 text-sm text-zinc-700 dark:text-zinc-300">
                <li>{{ __('The issuer becomes https://:domain: update it in every application (SSO_OIDC_ISSUER, CHECKIN_URL, or the discovery address). Until then their sign-ins may be refused.', ['domain' => $domain]) }}</li>
                <li>{{ __('Passkeys are bound to the address and stop answering: :with people have one and add it again after signing in; :only have nothing else as a second factor and will need theirs reset from their page.', $this->passkeyPeople) }}</li>
                <li>{{ __('Everyone signs in again, you included; pages asked at the old address lead to the new one.') }}</li>
                <li>{{ __('If the domain ever stops answering: php artisan checkin:domain --reset, from the server.') }}</li>
            </ul>

            <flux:checkbox wire:model="understood" :label="__('I have read this, and the applications can be updated now.')" data-test="understand-domain" />
            <flux:error name="understood" />

            <div class="flex justify-end gap-3">
                <flux:button variant="outline" wire:click="$set('confirmingDomain', false)">{{ __('Cancel') }}</flux:button>
                <flux:button variant="primary" wire:click="useDomain" data-test="confirm-domain">{{ __('Verify and move') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
