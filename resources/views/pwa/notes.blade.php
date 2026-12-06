<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="theme-color" content="#1c1917" />

    <title>{{ __('Notes') }} - {{ config('app.name', 'Laravel') }}</title>

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">

    @fonts

    @vite(['resources/css/app.css', 'resources/js/offline-app.js'])
    <style>
        @media (min-width: 768px) {
            html { height: 100dvh; overflow: hidden; }
            body[data-app-shell] { height: 100dvh; overflow: hidden; }
            body[data-app-shell] #offline-shell { height: 100dvh; max-height: 100dvh; min-height: 0; overflow: hidden; }
            body[data-app-shell] #offline-shell #main-content { display: flex; flex: 1 1 0%; height: 0; max-height: 100%; min-height: 0; overflow: hidden; }
            body[data-app-shell] #app-sidebar { min-height: 0; overflow-y: auto; }
            body[data-app-shell] #offline-shell #main-content > section { flex: 1 1 auto; align-self: stretch; height: 100%; max-height: 100%; min-height: 0; overflow-y: auto; }
        }

        @media (min-width: 1024px) {
            body[data-app-shell] #offline-shell #main-content > section { display: grid; grid-template-columns: minmax(16rem, 22rem) minmax(0, 1fr); grid-template-rows: minmax(0, 1fr); align-items: stretch; gap: 1.5rem; overflow: hidden; }
            body[data-app-shell] #note-list-wrapper,
            body[data-app-shell] #editor-panel { height: 100%; max-height: 100%; min-height: 0; overflow-y: auto; }
            body[data-app-shell] #note-list { max-height: none; overflow: visible; }
        }

        #app-sidebar,
        #note-list-wrapper,
        #editor-panel {
            scrollbar-width: thin;
            scrollbar-color: var(--color-zinc-300) transparent;
        }

        #app-sidebar::-webkit-scrollbar,
        #note-list-wrapper::-webkit-scrollbar,
        #editor-panel::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        #app-sidebar::-webkit-scrollbar-track,
        #note-list-wrapper::-webkit-scrollbar-track,
        #editor-panel::-webkit-scrollbar-track {
            background: transparent;
        }

        #app-sidebar::-webkit-scrollbar-thumb,
        #note-list-wrapper::-webkit-scrollbar-thumb,
        #editor-panel::-webkit-scrollbar-thumb {
            background: var(--color-zinc-300);
            border-radius: 9999px;
        }
    </style>
</head>
<body data-app-shell class="min-h-screen bg-zinc-900 text-zinc-100" data-user-id="{{ auth()->id() }}">
    <div id="offline-app">
        <div class="flex min-h-screen items-center justify-center p-6 text-sm text-zinc-400">
            Loading your notes…
        </div>
    </div>
    <noscript>
        <div class="flex min-h-screen items-center justify-center p-6 text-center text-sm">
            {{ __('This view needs JavaScript to load your local notes. Open Notes in your browser instead.') }}
        </div>
    </noscript>
</body>
</html>
