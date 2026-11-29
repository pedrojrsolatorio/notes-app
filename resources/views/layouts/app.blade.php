@if (request()->routeIs('notes.*'))
    <x-layouts::app.notes :title="$title ?? null">
        <flux:main id="main-content" role="main" tabindex="-1">
            {{ $slot }}
        </flux:main>
    </x-layouts::app.notes>
@else
    <x-layouts::app.sidebar :title="$title ?? null">
        <flux:main id="main-content" role="main" tabindex="-1">
            {{ $slot }}
        </flux:main>
    </x-layouts::app.sidebar>
@endif
