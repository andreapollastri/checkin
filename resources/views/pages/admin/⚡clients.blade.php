<?php

use App\Enums\ClientAccess;
use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Applications')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $access = '';

    #[Url]
    public string $status = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'access', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Client>
     */
    #[Computed]
    public function clients(): LengthAwarePaginator
    {
        return Client::query()
            ->withCount(['users', 'accessLogs'])
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('slug', 'like', '%'.$this->search.'%')
                ->orWhere('id', $this->search)))
            ->when($this->access !== '', fn (Builder $query) => $query->where('access', $this->access))
            ->when($this->status === 'enabled', fn (Builder $query) => $query->where('revoked', false))
            ->when($this->status === 'disabled', fn (Builder $query) => $query->where('revoked', true))
            ->orderBy('sort')
            ->orderBy('name')
            ->paginate(20);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-admin.page-header :title="__('Applications')" :description="__('The applications people sign in to with Checkin (OAuth 2.0 / OpenID Connect clients).')">
        <x-slot name="actions">
            <flux:button :href="route('admin.clients.create')" variant="primary" icon="plus" wire:navigate>{{ __('Register application') }}</flux:button>
        </x-slot>
    </x-admin.page-header>

    <div class="grid gap-3 md:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search name, slug or client id')" clearable />
        <flux:select wire:model.live="access">
            <flux:select.option value="">{{ __('Any access') }}</flux:select.option>
            @foreach (ClientAccess::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status">
            <flux:select.option value="">{{ __('Enabled and disabled') }}</flux:select.option>
            <flux:select.option value="enabled">{{ __('Enabled') }}</flux:select.option>
            <flux:select.option value="disabled">{{ __('Disabled') }}</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->clients">
        <flux:table.columns>
            <flux:table.column>{{ __('Application') }}</flux:table.column>
            <flux:table.column>{{ __('Client ID') }}</flux:table.column>
            <flux:table.column>{{ __('Access') }}</flux:table.column>
            <flux:table.column align="center">{{ __('People') }}</flux:table.column>
            <flux:table.column align="center">{{ __('Sign-ins') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->clients as $client)
                <flux:table.row :key="$client->id" data-test="client-row">
                    <flux:table.cell>
                        <div class="flex items-center gap-3">
                            <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-sm font-semibold uppercase dark:bg-zinc-800">{{ Str::substr($client->name, 0, 1) }}</div>
                            <div class="min-w-0">
                                <flux:link :href="route('admin.clients.edit', $client)" class="font-medium" wire:navigate>{{ $client->name }}</flux:link>
                                <flux:text class="truncate text-xs">{{ $client->description ?: $client->slug }}</flux:text>
                            </div>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell><code class="text-xs" title="{{ $client->id }}">{{ Str::limit($client->id, 13) }}</code></flux:table.cell>
                    <flux:table.cell>
                        <div class="flex items-center gap-1.5">
                            <flux:badge size="sm" :color="$client->access->color()">{{ $client->access->label() }}</flux:badge>
                            @if ($client->trusted)
                                <flux:badge size="sm" color="emerald" icon="check-badge">{{ __('Trusted') }}</flux:badge>
                            @endif
                            @if (($domains = $client->emailDomains()) !== [])
                                <flux:badge size="sm" color="sky" icon="at-symbol" title="{{ implode(', ', $domains) }}" data-test="client-domains">{{ count($domains) === 1 ? $domains[0] : trans_choice('{1} :count domain|[2,*] :count domains', count($domains), ['count' => count($domains)]) }}</flux:badge>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell align="center">{{ $client->isOpenToEveryone() ? '—' : $client->users_count }}</flux:table.cell>
                    <flux:table.cell align="center">{{ $client->access_logs_count }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($client->revoked)
                            <flux:badge size="sm" color="red" icon="no-symbol">{{ __('Disabled') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="emerald">{{ __('Enabled') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" :href="route('admin.clients.edit', $client)" wire:navigate>{{ __('Edit') }}</flux:menu.item>
                                @if ($client->launch_url)
                                    <flux:menu.item icon="arrow-top-right-on-square" :href="$client->launch_url" target="_blank">{{ __('Open') }}</flux:menu.item>
                                @endif
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7">
                        <div class="py-10 text-center">
                            <flux:heading>{{ __('No applications yet') }}</flux:heading>
                            <flux:text class="mt-1">{{ __('Register an application to let people sign in to it with Checkin.') }}</flux:text>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
