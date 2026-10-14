<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Access log')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $event = '';

    #[Url]
    public string $user = '';

    #[Url]
    public string $client = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'event', 'user', 'client'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, AccessLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        return AccessLog::query()
            ->with(['user:id,name,email', 'client:id,name'])
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('email', 'like', '%'.$this->search.'%')
                ->orWhere('ip_address', 'like', $this->search.'%')
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', '%'.$this->search.'%')->orWhere('email', 'like', '%'.$this->search.'%'))))
            ->when($this->event !== '', fn (Builder $query) => $query->where('event', $this->event))
            ->when($this->user !== '', fn (Builder $query) => $query->where('user_id', $this->user))
            ->when($this->client !== '', fn (Builder $query) => $query->where('client_id', $this->client))
            ->latest('created_at')
            ->latest('id')
            ->paginate(25);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function people(): Collection
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function applications(): Collection
    {
        return Client::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public function describe(?array $context): string
    {
        if ($context === null || $context === []) {
            return '';
        }

        return collect($context)
            ->map(fn (mixed $value, string $key): string => $key.': '.(is_scalar($value) ? (string) $value : json_encode($value)))
            ->implode(' · ');
    }
}; ?>

<div class="flex w-full flex-col gap-6" wire:poll.60s.visible>
    <x-admin.page-header :title="__('Access log')" :description="__('Sign-ins, failures, passkeys, 2FA changes and tokens issued to applications.')" />

    <div class="grid gap-3 md:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search person, e-mail or IP')" clearable />
        <flux:select wire:model.live="event">
            <flux:select.option value="">{{ __('Any event') }}</flux:select.option>
            @foreach (AccessEvent::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="user">
            <flux:select.option value="">{{ __('Any person') }}</flux:select.option>
            @foreach ($this->people as $person)
                <flux:select.option :value="$person->id">{{ $person->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="client">
            <flux:select.option value="">{{ __('Any application') }}</flux:select.option>
            @foreach ($this->applications as $application)
                <flux:select.option :value="$application->id">{{ $application->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->logs">
        <flux:table.columns>
            <flux:table.column>{{ __('When') }}</flux:table.column>
            <flux:table.column>{{ __('Event') }}</flux:table.column>
            <flux:table.column>{{ __('Person') }}</flux:table.column>
            <flux:table.column>{{ __('Application') }}</flux:table.column>
            <flux:table.column>{{ __('IP') }}</flux:table.column>
            <flux:table.column>{{ __('Details') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->logs as $log)
                <flux:table.row :key="$log->id" data-test="log-row">
                    <flux:table.cell><span title="{{ $log->created_at->toDayDateTimeString() }}">{{ $log->created_at->diffForHumans() }}</span></flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$log->event->color()">{{ $log->event->label() }}</flux:badge></flux:table.cell>
                    <flux:table.cell>
                        @if ($log->user)
                            <flux:link :href="route('admin.users.edit', $log->user)" wire:navigate>{{ $log->user->name }}</flux:link>
                            <flux:text class="text-xs">{{ $log->user->email }}</flux:text>
                        @else
                            <span class="text-zinc-500">{{ $log->email ?? '—' }}</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $log->client?->name ?? '—' }}</flux:table.cell>
                    <flux:table.cell><code class="text-xs">{{ $log->ip_address ?? '—' }}</code></flux:table.cell>
                    <flux:table.cell>
                        <flux:text class="max-w-xs truncate text-xs" title="{{ $log->user_agent }}">{{ $this->describe($log->context) ?: ($log->user_agent ? Str::limit($log->user_agent, 48) : '—') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">
                        <div class="py-10 text-center">
                            <flux:heading>{{ __('Nothing logged yet') }}</flux:heading>
                            <flux:text class="mt-1">{{ __('Sign-ins and security events will appear here.') }}</flux:text>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
