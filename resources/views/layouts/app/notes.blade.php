<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        <style>
            @media (min-width: 768px) {
                html { height: 100dvh; overflow: hidden; }
                body[data-notes-shell] { display: flex; flex-direction: column; height: 100dvh; max-height: 100dvh; min-height: 0; overflow: hidden; }
                body[data-notes-shell] #main-content { display: flex; flex: 1 1 auto; height: 100%; max-height: 100%; min-height: 0; overflow: hidden; }
                body[data-notes-shell] [data-notes-root] { display: flex; flex: 1 1 auto; width: 100%; height: 100%; max-height: 100%; flex-direction: column; min-height: 0; overflow: hidden; }
                body[data-notes-shell] [data-notes-columns] { display: flex; flex: 1 1 auto; height: 100%; max-height: 100%; flex-direction: row; min-height: 0; overflow: hidden; }
                body[data-notes-shell] [data-notes-folders] { min-height: 0; overflow-y: auto; }
                body[data-notes-shell] [data-notes-section] { flex: 1 1 auto; align-self: stretch; height: 100%; max-height: 100%; min-height: 0; overflow-y: auto; }
            }

            @media (min-width: 1024px) {
                body[data-notes-shell] [data-notes-section] { display: grid; grid-template-columns: minmax(16rem, 22rem) minmax(0, 1fr); grid-template-rows: minmax(0, 1fr); align-items: stretch; gap: 1.5rem; overflow: hidden; }
                body[data-notes-shell] [data-notes-list],
                body[data-notes-shell] [data-notes-view],
                body[data-notes-shell] [data-notes-editor] { height: 100%; max-height: 100%; min-height: 0; overflow-y: auto; }
            }
        </style>
    </head>
    <body data-notes-shell class="min-h-screen bg-white dark:bg-zinc-800">
        <a href="#main-content"
            class="fixed start-4 top-4 z-[100] -translate-y-24 rounded-lg bg-black px-4 py-3 text-sm font-medium text-white shadow-lg transition-transform focus:translate-y-0 focus:outline-3 focus:outline-offset-2 focus:outline-white">
            {{ __('Skip to content') }}
        </a>

        <flux:header class="sticky top-0 z-40 border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <a href="{{ route('notes.index') }}" wire:navigate
                class="text-sm font-semibold text-zinc-900 dark:text-zinc-50">
                {{ __('Notes') }}
            </a>

            <flux:spacer />

            <div x-data="{ connectionStatus: navigator.onLine ? '{{ __('Online') }}' : '{{ __('Offline') }}' }"
                x-on:online.window="connectionStatus = '{{ __('Online') }}'"
                x-on:offline.window="connectionStatus = '{{ __('Offline') }}'"
                class="inline-flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                <span class="h-2 w-2 rounded-full"
                    :class="connectionStatus === '{{ __('Online') }}' ? 'bg-emerald-600' : 'bg-amber-600'"
                    aria-hidden="true"></span>
                <span x-text="connectionStatus"></span>
            </div>

            <x-user-menu />
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
