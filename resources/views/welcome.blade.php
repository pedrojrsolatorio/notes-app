<x-layouts::auth :title="__('Welcome')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="config('app.name', 'Notes')"
            :description="__('Capture your thoughts and pick them up on any device — online or offline.')"
        />

        @auth
            <flux:button variant="primary" href="{{ route('notes.index') }}" class="w-full" wire:navigate
                data-test="open-notes-button">
                {{ __('Open Notes') }}
            </flux:button>

            <div class="space-x-1 text-center text-sm text-zinc-600 rtl:space-x-reverse dark:text-zinc-400">
                <span>{{ __('Need to capture fast?') }}</span>
                <flux:link :href="route('pwa.notes')" wire:navigate>{{ __('Open the app') }}</flux:link>
            </div>
        @else
            <flux:button variant="primary" href="{{ route('login') }}" class="w-full" wire:navigate
                data-test="login-button">
                {{ __('Log in') }}
            </flux:button>

            <flux:button href="{{ route('register') }}" class="w-full" wire:navigate data-test="register-button">
                {{ __('Sign up') }}
            </flux:button>
        @endauth
    </div>
</x-layouts::auth>
