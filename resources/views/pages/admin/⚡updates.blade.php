<?php

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Updates\UpdateFailed;
use App\Updates\Updater;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administration → Updates: the installed release, the channel, the nightly update,
 * and an update now. The scheduler runs what is asked here (app:update pending).
 */
new #[Title('Updates')] class extends Component {
    public function updater(): Updater
    {
        return app(Updater::class);
    }

    public function check(): void
    {
        try {
            $this->updater()->check();
        } catch (UpdateFailed $e) {
            Flux::toast(variant: 'danger', text: $this->updater()->waiting() ?? $e->getMessage());

            return;
        }

        $available = $this->updater()->available();

        Flux::toast(
            variant: $available !== null ? 'warning' : 'success',
            text: $available !== null
                ? __(':build is available.', ['build' => $available])
                : __(':app is on the newest build of its channel.', ['app' => config('app.name')]),
        );
    }

    public function update(bool $force = false): void
    {
        $updater = $this->updater();

        if (! $updater->managed()) {
            return;
        }

        if ($updater->running() || $updater->requested()) {
            Flux::toast(variant: 'danger', text: __('An update is already under way.'));

            return;
        }

        $updater->request($force, auth()->user()?->email);
        AccessLog::action(AccessEvent::UpdateRequested, context: ['force' => $force ?: null, 'channel' => $updater->channel(), 'installed' => $updater->version()]);

        Flux::toast(variant: 'success', text: __('The update starts within a minute.'));
    }

    public function setChannel(string $channel): void
    {
        if (! in_array($channel, ['stable', 'beta'], true)) {
            return;
        }

        $this->updater()->setChannel($channel);
        AccessLog::action(AccessEvent::UpdateSettingsChanged, context: ['channel' => $channel]);

        Flux::toast(variant: 'success', text: $channel === 'beta'
            ? __(':app now follows the main branch.', ['app' => config('app.name')])
            : __(':app now follows the release tags.', ['app' => config('app.name')]));
    }

    public function toggleAutomatic(): void
    {
        $this->updater()->setAutomatic(! $this->updater()->automatic());
        AccessLog::action(AccessEvent::UpdateSettingsChanged, context: ['automatic' => $this->updater()->automatic()]);

        Flux::toast(variant: 'success', text: $this->updater()->automatic() ? __('Automatic updates are on.') : __('Automatic updates are off.'));
    }

    public function when(?string $time): ?string
    {
        return $time ? Carbon::parse($time)->diffForHumans() : null;
    }
}; ?>

@php
    $updater = $this->updater();
    $state = $updater->state();
    $managed = $updater->managed();
    $busy = $updater->running() || $updater->requested();
    $channel = $updater->channel();
    $available = $updater->available();
    $waiting = $updater->waiting();
    $installed = $state['current'] ?? $updater->installed();
    $newest = $channel === 'beta' ? ($state['main'] ?? null) : ($state['latest'] ?? null);
    $app = config('app.name');
@endphp

<div class="flex w-full flex-col gap-6">
    <x-admin.page-header :title="__('Updates')" :description="__('The release :app runs, the builds it follows and its nightly update.', ['app' => $app])">
        <x-slot name="actions">
            <flux:button wire:click="check" variant="filled" icon="arrow-path" :disabled="! $managed">{{ __('Check now') }}</flux:button>
            <flux:button wire:click="update(true)" variant="filled" :disabled="! $managed || $busy"
                wire:confirm="{{ __('Force an update now? :app installs the newest build of its channel even when it is the one already installed, with the same database backup and rollback as every update. It never goes back to an older build.', ['app' => $app]) }}">
                {{ __('Force update') }}
            </flux:button>
            @if ($available)
                <flux:button wire:click="update(false)" variant="primary" :disabled="! $managed || $busy"
                    wire:confirm="{{ __('Update :app to :build now? It backs up the database, installs and migrates the new build, and puts everything back if a step fails. :app is in maintenance for a moment.', ['app' => $app, 'build' => $available]) }}">
                    {{ __('Update to :build', ['build' => $available]) }}
                </flux:button>
            @endif
        </x-slot>
    </x-admin.page-header>

    @unless ($managed)
        <flux:callout icon="information-circle">
            <flux:callout.text>
                @if (! config('updates.enabled'))
                    {{ __('Updates are off on this installation (a local environment, or APP_UPDATES=false): update it with git.') }}
                @else
                    {{ __(':app updates itself when it is a git checkout, or a release of a deploy (releases/, current, shared/, as Cipi and Deployer make them). This installation is neither: update it the way it was installed.', ['app' => $app]) }}
                @endif
            </flux:callout.text>
        </flux:callout>
    @elseif (! $updater->schedulerRunning())
        <flux:callout icon="exclamation-triangle" variant="warning">
            <flux:callout.text>{{ __('The scheduler has not run in the last few minutes. Updates asked for here, and the nightly one, start from it: add "* * * * * php artisan schedule:run" to the crontab of the user that runs :app.', ['app' => $app]) }}</flux:callout.text>
        </flux:callout>
    @endunless

    @if ($busy)
        <div
            x-data="{ message: @js($updater->running() ? ($state['message'] ?? __('The update is running…')) : __('The update starts within a minute…')) }"
            x-init="setInterval(async () => {
                try {
                    const response = await fetch(@js(route('admin.updates.status')), { headers: { Accept: 'application/json' } });
                    if (! response.ok) { message = @js(__(':app is switching to the new build…', ['app' => $app])); return; }
                    const status = await response.json();
                    if (! status.busy) { window.location.reload(); return; }
                    message = status.status === 'running' ? (status.message || message) : message;
                } catch (e) { message = @js(__(':app is switching to the new build…', ['app' => $app])); }
            }, 3000)"
            class="flex items-center gap-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200"
            role="status"
        >
            <flux:icon.arrow-path class="size-5 shrink-0 animate-spin" />
            <span class="flex-1" x-text="message"></span>
            <span class="text-xs opacity-70">{{ __('This page reloads itself when it is done.') }}</span>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text class="text-xs font-medium uppercase tracking-wide">{{ __('Installed') }}</flux:text>
            <flux:heading size="xl" class="mt-1">{{ $updater->version() }}</flux:heading>
            <flux:text class="mt-1 text-xs">{{ __('Build') }} <flux:link :href="$updater->releaseUrl($installed)" target="_blank" rel="noopener" class="font-mono">{{ $installed }}</flux:link></flux:text>
        </div>

        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text class="text-xs font-medium uppercase tracking-wide">{{ $channel === 'beta' ? __('Newest on main') : __('Newest release') }}</flux:text>
            <div class="mt-1 flex items-center gap-2">
                <flux:heading size="xl">
                    @if ($newest)
                        <flux:link :href="$updater->releaseUrl($newest)" target="_blank" rel="noopener">{{ $newest }}</flux:link>
                    @else
                        <span class="text-zinc-400">—</span>
                    @endif
                </flux:heading>
                @if ($available)
                    <flux:badge size="sm" color="amber">{{ __('update available') }}</flux:badge>
                @elseif (isset($state['checked_at']) && ! $waiting)
                    <flux:badge size="sm" color="emerald">{{ __('up to date') }}</flux:badge>
                @endif
            </div>
            <flux:text class="mt-1 text-xs">{{ isset($state['checked_at']) ? __('Checked :when', ['when' => $this->when($state['checked_at'])]) : __('Not checked yet') }}</flux:text>
            @if ($waiting)
                <flux:text class="mt-2 text-xs">{{ $waiting }}</flux:text>
            @endif
        </div>

        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text class="text-xs font-medium uppercase tracking-wide">{{ __('Automatic updates') }}</flux:text>
            <div class="mt-2 flex items-center justify-between gap-3">
                <flux:heading>{{ $updater->automatic() ? __('Every night at :time', ['time' => config('updates.time')]) : __('Off') }}</flux:heading>
                <flux:button wire:click="toggleAutomatic" size="sm" variant="filled" :disabled="! $managed">{{ $updater->automatic() ? __('Turn off') : __('Turn on') }}</flux:button>
            </div>
            <flux:text class="mt-2 text-xs">{{ __('The nightly run installs the newest build of the channel when there is one.') }}</flux:text>
        </div>
    </div>

    <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 flex-1 basis-72">
                <flux:heading>{{ __('Channel') }}</flux:heading>
                <flux:text class="mt-1 text-xs">
                    @if ($channel === 'beta')
                        {{ __('Beta tester mode: :app follows the main branch and installs every new commit on it, before it becomes a release.', ['app' => $app]) }}
                    @else
                        {{ __('Stable: :app installs the release tags (MAJOR.MINOR.PATCH) and nothing in between.', ['app' => $app]) }}
                    @endif
                </flux:text>
            </div>
            <flux:button.group>
                <flux:button wire:click="setChannel('stable')" size="sm" :variant="$channel === 'stable' ? 'primary' : 'filled'" :disabled="! $managed || $busy">{{ __('Stable releases') }}</flux:button>
                <flux:button wire:click="setChannel('beta')" size="sm" :variant="$channel === 'beta' ? 'primary' : 'filled'" :disabled="! $managed || $busy">{{ __('Beta (main branch)') }}</flux:button>
            </flux:button.group>
        </div>
        <flux:text class="mt-3 text-xs">{{ __('Neither channel goes backwards: back on stable after beta, :app keeps its main build until a release contains it.', ['app' => $app]) }}</flux:text>
    </div>

    @if (isset($state['status']) && $state['status'] !== 'running')
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" x-data="{ open: {{ ($state['status'] ?? '') === 'failed' ? 'true' : 'false' }} }">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <flux:heading>{{ __('Last update') }}</flux:heading>
                    <flux:badge size="sm" :color="match ($state['status']) { 'ok', 'up-to-date' => 'emerald', 'failed' => 'red', default => 'zinc' }">
                        {{ match ($state['status']) { 'ok' => __('updated'), 'up-to-date' => __('up to date'), 'failed' => __('failed'), default => $state['status'] } }}
                    </flux:badge>
                    @if ($state['triggered_automatically'] ?? false)
                        <flux:text class="text-xs">{{ __('nightly') }}</flux:text>
                    @endif
                </div>
                <flux:text class="text-xs">{{ $this->when($state['finished_at'] ?? null) }}</flux:text>
            </div>
            <flux:text class="mt-3">{{ $state['message'] ?? '' }}</flux:text>
            @if (! empty($state['log']))
                <div class="mt-3">
                    <flux:button size="sm" variant="ghost" x-on:click="open = ! open"><span x-text="open ? @js(__('Hide the log')) : @js(__('Show the log'))"></span></flux:button>
                    <pre x-show="open" x-cloak class="mt-2 max-h-96 overflow-auto rounded-lg bg-zinc-900 p-3 font-mono text-[11px] leading-relaxed text-zinc-100">{{ implode("\n", $state['log']) }}</pre>
                </div>
            @endif
            @if (($state['status'] ?? '') === 'failed')
                <flux:text class="mt-3 text-xs">{{ __('The previous build and its database are back in place. The full log is in storage/app/updates/update.log.') }}</flux:text>
            @endif
        </div>
    @endif

    <flux:text class="text-xs">
        {{ __('Each update backs up the database, installs the new build (in place for a git checkout, next to the running release for a deploy), installs its dependencies, migrates and checks that :app boots; if a step fails, the previous build and the database come back.', ['app' => $app]) }}
    </flux:text>
</div>
