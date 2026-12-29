{{-- The door: the form on one side, an abstract composition in Checkin's colours on the other (from 1024px) — the sign-in of every product of the family looks like this. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-neutral-950">
        <div class="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
            <div class="flex min-w-0 flex-col gap-4 p-6 md:p-10">
                <header>
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-2 font-semibold tracking-tight text-zinc-900 dark:text-white" wire:navigate>
                        <x-app-logo-icon size="7" />
                        {{-- A wordmark already says the name. --}}
                        @unless (app(\App\Branding\Branding::class)->logoIsWide())
                            {{ app(\App\Branding\Branding::class)->name() }}
                        @endunless
                    </a>
                </header>

                <main class="flex flex-1 items-center justify-center">
                    <div class="flex w-full max-w-sm flex-col gap-6">
                        {{ $slot }}
                    </div>
                </main>

                <footer class="flex flex-col items-center gap-1 text-center text-xs text-zinc-500 dark:text-zinc-400">
                    @php($brand = app(\App\Branding\Branding::class))
                    @if ($brand->privacyUrl() !== null || $brand->termsUrl() !== null)
                        <nav class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1" aria-label="{{ __('Legal') }}">
                            @if ($brand->privacyUrl() !== null)
                                <a href="{{ $brand->privacyUrl() }}" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2 hover:text-zinc-700 dark:hover:text-zinc-200">{{ __('Privacy notice') }}</a>
                            @endif
                            @if ($brand->termsUrl() !== null)
                                <a href="{{ $brand->termsUrl() }}" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2 hover:text-zinc-700 dark:hover:text-zinc-200">{{ __('Terms of use') }}</a>
                            @endif
                        </nav>
                    @endif
                    @if ($brand->hasCustomName())
                        <span>{{ $brand->name() }} · {{ __('Single sign-on by Checkin :version', ['version' => app(\App\Updates\Updater::class)->version()]) }}</span>
                    @else
                        <span>Checkin {{ app(\App\Updates\Updater::class)->version() }} · {{ __('Single sign-on and second factors for the whole family.') }}</span>
                    @endif
                </footer>
            </div>

            @include('partials.door')
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
    </body>
</html>
