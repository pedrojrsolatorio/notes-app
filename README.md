# Notes App

A personal notes app built on the Laravel Livewire starter kit. Users organize notes into folders, search across titles and content, write rich text, work offline, and manage their account (password, two-factor authentication, passkeys).

## Features

- **Authentication** — email registration/login plus "Continue with Google" (Socialite OAuth), email verification, password reset, 2FA, and passkeys.
- **Google account linking** — logins match by `google_id`, falling back to email; existing accounts get linked automatically, no duplicates.
- **Folders** — every new user gets seeded defaults (Work, School, Personal, Projects) via `UserObserver`.
- **Notes** — create, view, and edit notes in a single Livewire component (`resources/views/components/notes/⚡index.blade.php`). Clicking a note opens a read only rich text view with an Edit button; new notes open directly in edit mode.
- **Rich text editor** — Tiptap 3 with formatting, lists, tables, links, colors, and a responsive toolbar that moves secondary controls into a More menu on small screens.
- **Search and organization** — debounced as-you-type search across titles and content, four sort orders, 50 row cursor paging, All Notes/Trash smart lists, and restore from Trash. Every query is scoped to the signed in user.
- **Quick capture** — a modal on desktop and a floating action button on mobile turn a first line plus body into a note.
- **Attachments** — private per-user uploads with explicit mime and size validation and an owner checked download route.
- **Reminders** — server only reminder fields, a per minute scheduler, a queued mail job, and a generic reminder email that never includes note content.
- **Backup and restore** — zip export and validated import with sanitization and staged restore.
- **Offline PWA** — the public `/app` shell uses a per-user Dexie database and a service worker that caches the shell and built assets. Sign in there to sync; notes remain available offline and changes queue for the next sync.
- **Sync** — a session and CSRF protected `/sync` API with a change log cursor, full snapshot for `since=0`, conflict copies for stale note content, and folder delete moving notes to All Notes.
- **Account settings** — profile, password, 2FA (TOTP + recovery codes), passkey management, appearance, and backup/restore pages.
- **UI** — Flux components with Tailwind styling, warm neutral tokens in both themes, a slim top bar on `/notes` with connection status and the account menu, and responsive master/detail layouts.

## Tech Stack

- **Laravel 13 / PHP 8.3** — backend framework.
- **Livewire 4** — server-side reactivity via single-file page components (`⚡`) registered with `Route::livewire()`.
- **Flux 2 + Tailwind 4 + Alpine.js** — UI components, styling utilities, and client-side interactivity.
- **Tiptap 3** — rich text editing on `/notes` and in the offline client.
- **Dexie 4** — per-user IndexedDB store in the offline client; `public/sw.js` handles caching.
- **Fortify (headless)** — auth logic (routes, 2FA, passkeys, rate limiting); Livewire provides the views.
- **Socialite** — Google OAuth driver.
- **Database queue and scheduler** — reminder delivery through `DispatchDueNoteReminders` and `SendNoteReminder`.
- **Pest + Mockery** — tests (in-memory SQLite); **Pint** — code style; **PHPStan/Larastan** — static analysis.

## Architecture Notes

The codebase splits responsibilities deliberately:

| Layer | Owns |
|-------|------|
| Livewire | UI behavior on `/notes`: state, actions, reactivity (`wire:`) |
| Fortify | Auth logic: hashing, tokens, 2FA, throttling |
| Flux | Appearance: inputs, buttons, modals, toasts |
| Tiptap / Dexie | Rich text rendering and editing; offline note storage in `/app` |
| Sync | `SyncController`, `SyncChange` cursor, and `ChangeRecorder` write the sync log and apply client changes |
| Queue and mail | Reminder scheduling, the queued reminder job, and the generic notification email |
| NoteBackups | Archive validation, sanitization, staging, and restore |

Other non-obvious decisions:

- `users.google_id` (nullable, unique) is mass-assignable (`#[Fillable]`) so the Google callback can persist it, and serialized-hidden (`#[Hidden]`) for privacy hygiene.
- `UserObserver` is registered via `User::observe()` in `AppServiceProvider::boot()` — do not also add `#[ObservedBy]` to the model (double registration would seed duplicate folders).
- Eloquent silently discards non-fillable attributes by default (no exception unless strict mode is enabled) — see `GoogleController` history.
- Note, folder, and attachment queries are scoped to `auth()->user()`; there are no separate policies.
- Reminder fields are server only and stay out of sync payloads and backups.
- The service worker caches only the `/app` shell and built assets; it never caches `/sync` or `/note-attachments/`.
- Authenticated visits to `/login?redirect=/app` return to `/app`; ordinary `/login` visits go to `/notes`.

## Getting Started

Requirements: PHP 8.3, Composer, Node.js.

```bash
composer setup      # install deps, app key, migrate, frontend build
composer run dev    # start the dev server
```

Google OAuth needs credentials in `.env` (see `config/services.php`):

```env
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

The offline app is served at **/app** without authentication, but sync requires a signed in, verified user. Production installs need HTTPS for the service worker and a correct `APP_URL`.

## Running the App

```bash
composer run dev
```

This starts everything concurrently — open the app at **http://localhost:8000**:

| Process | Command | Purpose |
|---------|---------|---------|
| server | `php artisan serve` | Serves the app |
| queue | `php artisan queue:listen` | Processes queued jobs (DB queue) |
| logs | `php artisan pail` | Tails logs in a tab |
| vite | `npm run dev` | Frontend hot-reload (HMR) |

Notes:

- **Manual alternative:** run `php artisan serve` and `npm run dev` in separate terminals.
- **Frontend changes not showing?** Restart the Vite process, or run `npm run build` for a production bundle (required before `serve`-only runs pick up new assets).
- **Flags:** `php artisan dev --stream` (single merged log) or `--inline`; `php artisan dev:list` shows the registered processes.
- **Production-like preview:** `npm run build`, then `php artisan serve` (no Vite needed).
- **Moving between surfaces:** `Open app` on `/notes` opens `/app`; `Open in browser` on `/app` opens `/notes` in a new tab. `Sign in to sync` returns to `/app` after login.

## Testing

```bash
php artisan test --compact                               # full suite
vendor/bin/pest tests/Feature/Auth/GoogleControllerTest.php  # single file
node --test tests/js/*.test.js                          # offline client unit tests
vendor/bin/pint --dirty --format agent                  # code style (run after PHP changes)
composer types:check                                    # PHPStan / Larastan
```

Tests run against an in-memory SQLite database (`phpunit.xml`) with `RefreshDatabase` (`tests/Pest.php`), so no manual cleanup is ever needed. Key suites: `tests/Feature/NotesTest.php`, `tests/Feature/AccessibilityTest.php`, `tests/Feature/Auth/`, the offline sync tests, and the JavaScript tests in `tests/js/`. The note list performance test belongs to the `performance` group.

## Project Structure

```text
app/
  Actions/Fortify/                            # account creation and password reset
  Console/Commands/DispatchDueNoteReminders.php
  Http/Controllers/Auth/GoogleController.php  # Google OAuth redirect + callback
  Http/Controllers/                           # attachment download, backups, sync API
  Jobs/SendNoteReminder.php                   # queued reminder delivery
  Livewire/Actions/Logout.php                 # reusable logout action
  Mail/NoteReminderMail.php                   # generic reminder email
  Models/                                     # User, Folder, Note, NoteAttachment, SyncChange
  Observers/                                  # seeds folders and records sync changes
  Services/NoteBackups/                       # archive validation, staging, restore
  Sync/ChangeRecorder.php                     # suppresses duplicate change rows
resources/
  css/app.css                                 # theme tokens and base styles
  js/                                         # app.js, tiptap.js, offline-app.js, reminder time
  views/components/notes/⚡index.blade.php    # notes UI (folders, list, editor, search)
  views/pwa/notes.blade.php                   # public offline app shell
  views/pages/auth/                           # login, register, 2FA, password pages
  views/pages/settings/                       # profile, security, appearance, backups
public/sw.js                                  # offline shell and asset cache
routes/
  web.php                                     # home, /app, Google OAuth, /notes, /sync
  settings.php                                # Route::livewire() settings pages
  console.php                                 # reminder schedule
tests/
  Feature/                                    # HTTP, Livewire, auth, sync, offline flows
  js/                                         # offline client unit tests
```
