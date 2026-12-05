<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\SecurityBlock;
use App\Models\User;
use App\Security\BruteForce;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Security')] class extends Component {
    /**
     * Accounts locked and addresses blocked right now.
     *
     * @return Collection<int, SecurityBlock>
     */
    #[Computed]
    public function blocks(): Collection
    {
        return SecurityBlock::query()->active()->orderByDesc('blocked_until')->get();
    }

    /**
     * Failed attempts of the last day, by address: where an attack would show first.
     *
     * @return Collection<int, object{ip_address: ?string, attempts: int, accounts: int, last: string}>
     */
    #[Computed]
    public function addresses(): Collection
    {
        return AccessLog::query()
            ->toBase()
            ->selectRaw('ip_address, COUNT(*) AS attempts, COUNT(DISTINCT email) AS accounts, MAX(created_at) AS last')
            ->whereIn('event', [AccessEvent::Failed->value, AccessEvent::TwoFactorFailed->value])
            ->where('created_at', '>=', now()->subDay())
            ->groupBy('ip_address')
            ->orderByDesc('attempts')
            ->limit(10)
            ->get();
    }

    /**
     * Sign-ins the people said were not theirs.
     *
     * @return Collection<int, AccessLog>
     */
    #[Computed]
    public function reports(): Collection
    {
        return AccessLog::query()->with('user:id,name,email')->where('event', AccessEvent::Reported->value)->latest('id')->limit(10)->get();
    }

    /**
     * People without a second factor.
     */
    #[Computed]
    public function withoutSecondFactor(): int
    {
        return User::query()
            ->whereNull('two_factor_confirmed_at')
            ->whereNull('email_two_factor_at')
            ->whereDoesntHave('passkeys')
            ->count();
    }

    public function lift(int $id, BruteForce $guard): void
    {
        $block = SecurityBlock::query()->findOrFail($id);
        $guard->lift($block);

        unset($this->blocks);

        Flux::toast(variant: 'success', text: $block->kind === SecurityBlock::ACCOUNT
            ? __(':value can sign in again.', ['value' => $block->value])
            : __(':value is no longer blocked.', ['value' => $block->value]));
    }
}; ?>

<div class="flex w-full flex-col gap-6" wire:poll.30s.visible>
    <x-admin.page-header :title="__('Security')" :description="__('Brute-force protection, the second factors and the sign-ins people reported as not theirs.')" />

    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="sm">{{ __('Brute force') }}</flux:heading>
            <flux:text class="mt-1 text-sm">
                {{ __('An account is locked after :account failed attempts in :window minutes, an address after :address. Every new lock within a day lasts twice as long, from :min minutes.', [
                    'account' => (int) config('checkin.security.account_failures'),
                    'address' => (int) config('checkin.security.address_failures'),
                    'window' => (int) config('checkin.security.window_minutes'),
                    'min' => (int) config('checkin.security.lock_minutes'),
                ]) }}
            </flux:text>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="sm">{{ __('Second factor') }}</flux:heading>
            <flux:text class="mt-1 text-sm">
                {{ match ((string) config('checkin.security.require_second_factor')) {
                    'everyone', 'all' => __('Required of everyone.'),
                    'admins', 'administrators' => __('Required of the administrators.'),
                    default => __('Optional.'),
                } }}
                {{ trans_choice(':count person has none yet.|:count people have none yet.', $this->withoutSecondFactor) }}
            </flux:text>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="sm">{{ __('Emails') }}</flux:heading>
            <flux:text class="mt-1 text-sm">
                {{ config('checkin.security.notify_new_device') ? __('People hear of sign-ins from new devices.') : __('No email for new devices.') }}
                {{ config('checkin.security.alert_administrators') ? __('Administrators hear of locks and reports.') : '' }}
            </flux:text>
        </div>
    </div>

    <section class="flex flex-col gap-3">
        <flux:heading>{{ __('Locked now') }}</flux:heading>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Account or address') }}</flux:table.column>
                <flux:table.column>{{ __('Until') }}</flux:table.column>
                <flux:table.column>{{ __('Lock') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->blocks as $block)
                    <flux:table.row :key="$block->id" data-test="block-row">
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$block->kind === 'account' ? 'amber' : 'red'" :icon="$block->kind === 'account' ? 'user' : 'globe-alt'">{{ $block->kind === 'account' ? __('account') : __('address') }}</flux:badge>
                            <span class="ms-2 font-mono text-sm">{{ $block->value }}</span>
                        </flux:table.cell>
                        <flux:table.cell><span title="{{ $block->blocked_until->toDayDateTimeString() }}">{{ $block->blocked_until->diffForHumans() }}</span></flux:table.cell>
                        <flux:table.cell>{{ __('number :level, after :failures attempts', ['level' => $block->level, 'failures' => $block->failures]) }}</flux:table.cell>
                        <flux:table.cell class="text-end">
                            <flux:button size="sm" variant="ghost" icon="lock-open" wire:click="lift({{ $block->id }})" wire:confirm="{{ __('Lift the lock of :value?', ['value' => $block->value]) }}">{{ __('Unlock') }}</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4"><flux:text class="py-4 text-center">{{ __('Nothing is locked.') }}</flux:text></flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="flex flex-col gap-3">
            <flux:heading>{{ __('Failed attempts by address, last 24 hours') }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Address') }}</flux:table.column>
                    <flux:table.column>{{ __('Attempts') }}</flux:table.column>
                    <flux:table.column>{{ __('Accounts') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->addresses as $row)
                        <flux:table.row>
                            <flux:table.cell><flux:link :href="route('admin.access-logs.index', ['q' => $row->ip_address])" wire:navigate class="font-mono text-sm">{{ $row->ip_address ?? '—' }}</flux:link></flux:table.cell>
                            <flux:table.cell>{{ $row->attempts }}</flux:table.cell>
                            <flux:table.cell>{{ $row->accounts }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="3"><flux:text class="py-4 text-center">{{ __('No failed attempt.') }}</flux:text></flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </section>

        <section class="flex flex-col gap-3">
            <flux:heading>{{ __('Reported as not theirs') }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Person') }}</flux:table.column>
                    <flux:table.column>{{ __('When') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->reports as $report)
                        <flux:table.row :key="$report->id">
                            <flux:table.cell>{{ $report->user?->name ?? $report->email }}</flux:table.cell>
                            <flux:table.cell>{{ $report->created_at->diffForHumans() }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="2"><flux:text class="py-4 text-center">{{ __('No report.') }}</flux:text></flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </section>
    </div>
</div>
