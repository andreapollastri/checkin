<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Enums\UserRole;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('People')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $role = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $factor = '';

    #[Url]
    public string $sortBy = 'name';

    #[Url]
    public string $sortDirection = 'asc';

    public bool $confirmingDelete = false;

    #[Locked]
    public ?int $deletingId = null;

    public string $deletingName = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status', 'factor'], true)) {
            $this->resetPage();
        }
    }

    public function sort(string $column): void
    {
        if (! in_array($column, ['name', 'role', 'last_login_at', 'created_at'], true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->withCount(['passkeys', 'clients'])
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('email', 'like', '%'.$this->search.'%')
                ->orWhere('username', 'like', '%'.$this->search.'%')))
            ->when($this->role !== '', fn (Builder $query) => $query->where('role', $this->role))
            ->when($this->status === 'active', fn (Builder $query) => $query->whereNull('suspended_at'))
            ->when($this->status === 'suspended', fn (Builder $query) => $query->whereNotNull('suspended_at'))
            ->when($this->factor === 'yes', fn (Builder $query) => $query->withSecondFactor())
            ->when($this->factor === 'no', fn (Builder $query) => $query->withoutSecondFactor())
            // The column comes from the address of the page: only the ones the table offers.
            ->orderBy(in_array($this->sortBy, ['name', 'role', 'last_login_at', 'created_at'], true) ? $this->sortBy : 'name', $this->sortDirection === 'desc' ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate(20);
    }

    public function sendPasswordLink(int $id): void
    {
        $user = User::query()->findOrFail($id);

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        if ($status === Password::RESET_LINK_SENT) {
            AccessLog::action(AccessEvent::PasswordLinkSent, $user);
            Flux::toast(variant: 'success', text: __('A password link was sent to :email.', ['email' => $user->email]));
        } else {
            Flux::toast(variant: 'danger', text: is_string($message = __($status)) ? $message : __('The link could not be sent.'));
        }
    }

    public function confirmDelete(int $id): void
    {
        $user = User::query()->findOrFail($id);

        if ($user->is(auth()->user())) {
            return;
        }

        $this->deletingId = $user->id;
        $this->deletingName = $user->name;
        $this->confirmingDelete = true;
    }

    public function deleteUser(): void
    {
        if ($this->deletingId === null) {
            return;
        }

        $user = User::query()->findOrFail($this->deletingId);

        if (! $user->is(auth()->user())) {
            $user->delete();
            AccessLog::action(AccessEvent::UserDeleted, context: ['account' => AccessLog::alias($user)]);
            Flux::toast(variant: 'success', text: __(':name was deleted.', ['name' => $user->name]));
        }

        $this->closeDelete();
        unset($this->users);
    }

    public function closeDelete(): void
    {
        $this->confirmingDelete = false;
        $this->deletingId = null;
        $this->deletingName = '';
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-admin.page-header :title="__('People')" :description="__('Everyone with a Checkin account, their second factor and the applications they may use.')">
        <x-slot name="actions">
            <flux:button :href="route('admin.users.create')" variant="primary" icon="plus" wire:navigate>{{ __('Add person') }}</flux:button>
        </x-slot>
    </x-admin.page-header>

    <div class="grid gap-3 md:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search name, e-mail, username')" clearable />
        <flux:select wire:model.live="role" :placeholder="__('Any role')">
            <flux:select.option value="">{{ __('Any role') }}</flux:select.option>
            @foreach (UserRole::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status">
            <flux:select.option value="">{{ __('Active and suspended') }}</flux:select.option>
            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
            <flux:select.option value="suspended">{{ __('Suspended') }}</flux:select.option>
        </flux:select>
        <flux:select wire:model.live="factor">
            <flux:select.option value="">{{ __('Any second factor') }}</flux:select.option>
            <flux:select.option value="yes">{{ __('With a second factor') }}</flux:select.option>
            <flux:select.option value="no">{{ __('Without a second factor') }}</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->users">
        <flux:table.columns>
            <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">{{ __('Person') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'role'" :direction="$sortDirection" wire:click="sort('role')">{{ __('Role') }}</flux:table.column>
            <flux:table.column>{{ __('Second factor') }}</flux:table.column>
            <flux:table.column align="center">{{ __('Apps') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'last_login_at'" :direction="$sortDirection" wire:click="sort('last_login_at')">{{ __('Last sign-in') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->users as $user)
                <flux:table.row :key="$user->id" data-test="user-row">
                    <flux:table.cell>
                        <div class="flex items-center gap-3">
                            <flux:avatar :name="$user->name" :initials="$user->initials()" size="sm" />
                            <div class="min-w-0">
                                <flux:link :href="route('admin.users.edit', $user)" class="font-medium" wire:navigate>{{ $user->name }}</flux:link>
                                <flux:text class="truncate text-xs">{{ $user->email }}@if ($user->username) · {{ $user->username }}@endif</flux:text>
                            </div>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$user->role->color()">{{ $user->role->label() }}</flux:badge></flux:table.cell>
                    <flux:table.cell>
                        <div class="flex items-center gap-1.5">
                            @if ($user->two_factor_confirmed_at)
                                <flux:badge size="sm" color="emerald" icon="device-phone-mobile">{{ __('2FA') }}</flux:badge>
                            @endif
                            @if ($user->passkeys_count > 0)
                                <flux:badge size="sm" color="emerald" icon="key">{{ trans_choice(':count passkey|:count passkeys', $user->passkeys_count) }}</flux:badge>
                            @endif
                            @if ($user->email_two_factor_at)
                                <flux:badge size="sm" color="emerald" icon="envelope">{{ __('Email codes') }}</flux:badge>
                            @endif
                            @if (! $user->two_factor_confirmed_at && ! $user->email_two_factor_at && $user->passkeys_count === 0)
                                <flux:badge size="sm" color="amber">{{ __('None') }}</flux:badge>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell align="center">{{ $user->clients_count }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($user->last_login_at)
                            <span title="{{ $user->last_login_at->toDayDateTimeString() }}">{{ $user->last_login_at->diffForHumans() }}</span>
                        @else
                            <flux:text class="text-xs">{{ __('Never') }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($user->isSuspended())
                            <flux:badge size="sm" color="red" icon="no-symbol">{{ __('Suspended') }}</flux:badge>
                        @elseif ($user->barredFor() === 'domain')
                            <flux:badge size="sm" color="red" icon="at-symbol" data-test="outside-domains">{{ __('Outside the allowed domains') }}</flux:badge>
                        @elseif (! $user->hasVerifiedEmail())
                            <flux:badge size="sm" color="amber">{{ __('Unverified') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="emerald">{{ __('Active') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" :href="route('admin.users.edit', $user)" wire:navigate>{{ __('Edit') }}</flux:menu.item>
                                <flux:menu.item icon="envelope" wire:click="sendPasswordLink({{ $user->id }})">{{ __('Send password link') }}</flux:menu.item>
                                @unless ($user->is(auth()->user()))
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $user->id }})">{{ __('Delete') }}</flux:menu.item>
                                @endunless
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7">
                        <div class="py-10 text-center">
                            <flux:heading>{{ __('No people found') }}</flux:heading>
                            <flux:text class="mt-1">{{ __('Change the filters, or add a person.') }}</flux:text>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="delete-user" wire:model="confirmingDelete" class="max-w-md md:min-w-md" @close="closeDelete">
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Delete :name', ['name' => $deletingName]) }}</flux:heading>
                <flux:text>{{ __('Their passkeys, tokens and application assignments go with them. The applications keep their own local accounts.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-3">
                <flux:button variant="outline" wire:click="closeDelete">{{ __('Cancel') }}</flux:button>
                <flux:button variant="danger" wire:click="deleteUser" data-test="confirm-delete-user">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
