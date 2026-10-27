<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-neutral-950">
        <div class="grid min-h-dvh lg:grid-cols-3">
            <div class="relative hidden overflow-hidden lg:col-span-2 lg:flex lg:flex-col lg:p-12">
                <x-auth-artwork />

                <a href="{{ route('home') }}" class="relative z-20 flex items-center gap-2 text-lg font-medium text-white" wire:navigate>
                    <x-app-logo-icon class="size-7 fill-current text-white" />
                    {{ config('app.name', 'Laravel') }}
                </a>

                <div class="relative z-20 mt-auto max-w-md space-y-3">
                    <flux:heading size="xl" class="!text-3xl !font-semibold !leading-tight !text-white">
                        {{ __('One account. Every app.') }}
                    </flux:heading>
                    <flux:text class="!text-base !text-neutral-300">
                        {{ __('Sign in once with passkeys or two-factor authentication and access all your applications securely.') }}
                    </flux:text>
                </div>
            </div>

            <div class="flex min-h-dvh flex-col justify-center px-6 py-10 sm:px-12">
                <div class="mx-auto flex w-full max-w-sm flex-col gap-6">
                    <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium lg:hidden" wire:navigate>
                        <span class="flex h-9 w-9 items-center justify-center rounded-md">
                            <x-app-logo-icon class="size-9 fill-current text-black dark:text-white" />
                        </span>
                        <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
                    </a>

                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
