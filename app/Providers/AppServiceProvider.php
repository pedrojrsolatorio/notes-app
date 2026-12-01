<?php

namespace App\Providers;

use App\Models\Folder;
use App\Models\Note;
use App\Models\NoteAttachment;
use App\Models\User;
use App\Observers\FolderObserver;
use App\Observers\NoteAttachmentObserver;
use App\Observers\NoteObserver;
use App\Observers\UserObserver;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        RedirectIfAuthenticated::redirectUsing(function (Request $request): string {
            if ($request->query('redirect') === '/app') {
                return route('pwa.notes');
            }

            return route('notes.index');
        });
        User::observe(UserObserver::class);
        Note::observe(NoteObserver::class);
        Folder::observe(FolderObserver::class);
        NoteAttachment::observe(NoteAttachmentObserver::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
                ? Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised()
                : null,
        );
    }
}
