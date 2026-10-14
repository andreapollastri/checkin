<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use App\Updates\Updater;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Overview')] class extends Component {
    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'people' => User::query()->count(),
            'suspended' => User::query()->whereNotNull('suspended_at')->count(),
            'applications' => Client::query()->where('revoked', false)->count(),
            'trusted' => Client::query()->where('revoked', false)->where('trusted', true)->count(),
            'logins' => AccessLog::query()->where('event', AccessEvent::Login)->where('created_at', '>=', now()->subDays(7))->count(),
            'failed' => AccessLog::query()->whereIn('event', [AccessEvent::Failed, AccessEvent::Lockout])->where('created_at', '>=', now()->subDay())->count(),
            'unprotected' => User::query()->whereNull('two_factor_confirmed_at')->whereDoesntHave('passkeys')->count(),
        ];
    }

    /**
     * @return Collection<int, AccessLog>
     */
    #[Computed]
    public function latest(): Collection
    {
        return AccessLog::query()->with(['user:id,name,email', 'client:id,name'])->latest('created_at')->latest('id')->limit(15)->get();
    }

    #[Computed]
    public function updateAvailable(): ?string
    {
        return app(Updater::class)->available();
    }
}; ?>

<div class="flex w-full flex-col gap-6" wire:poll.60s.visible>
    <x-admin.page-header :title="__('Overview')" :description="__('How Checkin is doing: people, applications and the last few days of sign-ins.')" />

    @if ($this->updateAvailable)
        <flux:callout icon="arrow-path" variant="secondary">
            <flux:callout.heading>{{ __('Update available: :build', ['build' => $this->updateAvailable]) }}</flux:callout.heading>
            <x-slot name="actions">
                <flux:button :href="route('admin.updates.index')" size="sm" wire:navigate>{{ __('Updates') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat :label="__('People')" :value="$this->stats['people']" :hint="trans_choice(':count suspended|:count suspended', $this->stats['suspended'])" icon="users" />
        <x-admin.stat :label="__('Applications')" :value="$this->stats['applications']" :hint="trans_choice(':count trusted|:count trusted', $this->stats['trusted'])" icon="rectangle-stack" />
        <x-admin.stat :label="__('Sign-ins, last 7 days')" :value="$this->stats['logins']" :hint="trans_choice(':count failed in the last 24h|:count failed in the last 24h', $this->stats['failed'])" icon="arrow-right-end-on-rectangle" :color="$this->stats['failed'] > 10 ? 'red' : 'emerald'" />
        <x-admin.stat :label="__('Without a second factor')" :value="$this->stats['unprotected']" :hint="__('No passkey and no 2FA')" icon="shield-exclamation" :color="$this->stats['unprotected'] > 0 ? 'amber' : 'emerald'" />
    </div>

    <div class="flex flex-col gap-3">
        <div class="flex items-center justify-between">
            <flux:heading>{{ __('Latest activity') }}</flux:heading>
            <flux:link :href="route('admin.access-logs.index')" class="text-sm" wire:navigate>{{ __('Full access log') }}</flux:link>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('When') }}</flux:table.column>
                <flux:table.column>{{ __('Event') }}</flux:table.column>
                <flux:table.column>{{ __('Person') }}</flux:table.column>
                <flux:table.column>{{ __('Application') }}</flux:table.column>
                <flux:table.column>{{ __('IP') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->latest as $log)
                    <flux:table.row :key="$log->id">
                        <flux:table.cell><span title="{{ $log->created_at->toDayDateTimeString() }}">{{ $log->created_at->diffForHumans() }}</span></flux:table.cell>
                        <flux:table.cell><flux:badge size="sm" :color="$log->event->color()">{{ $log->event->label() }}</flux:badge></flux:table.cell>
                        <flux:table.cell>{{ $log->user?->name ?? $log->email ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $log->client?->name ?? '—' }}</flux:table.cell>
                        <flux:table.cell><code class="text-xs">{{ $log->ip_address ?? '—' }}</code></flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5"><flux:text class="py-6 text-center">{{ __('Nothing logged yet.') }}</flux:text></flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>
</div>
