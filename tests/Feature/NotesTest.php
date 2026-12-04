<?php

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * Point the `local` disk at a healthy container-local temp dir.
 *
 * Must be called first inside each test that touches storage. (The sandbox
 * filesystem mount corrupts newly created directories under the project
 * tree, so the default `storage/framework/testing` fake location is
 * unusable here. On a healthy machine this is equivalent to a plain fake.)
 */
function notesTestTmpDisk(): void
{
    $root = sys_get_temp_dir().'/notes-app-tests/'.uniqid();
    mkdir($root, 0777, true);
    config()->set('filesystems.disks.local.root', $root);
    // Livewire stores test-upload temp files on its own `tmp-for-tests` disk.
    config()->set('filesystems.disks.tmp-for-tests', [
        'driver' => 'local',
        'root' => $root.'/livewire-tmp',
        'throw' => false,
    ]);
}

function encodeNotesTestCursor(array $cursor): string
{
    return rtrim(strtr(base64_encode(json_encode($cursor, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
}

test('saves note edits with content and folder', function () {
    $user = User::factory()->create();
    $folder = $user->folders()->create(['name' => 'Hobbies']);
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('title', 'New title')
        ->set('noteFolderId', $folder->id)
        ->call('saveNote', '<p>New content</p>');

    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'title' => 'New title',
        'content' => '<p>New content</p>',
        'folder_id' => $folder->id,
    ]);
});

test('opening a note shows a read only view until edit is requested', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Read first', 'content' => '<p>Body</p>']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->assertSet('isEditing', false)
        ->assertSeeHtml('wire:click="editNote"')
        ->assertSeeHtml('data-notes-editor style="display: none"')
        ->call('editNote')
        ->assertSet('isEditing', true)
        ->assertSeeHtml('data-notes-editor style="display: block"')
        ->call('saveNote', '<p>Body</p>')
        ->assertSet('isEditing', false);
});

test('saving a note with no folder stores null folder', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('noteFolderId', '') // exactly what the browser sends for <option value="">
        ->call('saveNote', '<p>New content</p>');

    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'folder_id' => null,
    ]);
});

test('moves a note to trash and hides it from the list', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Trash me', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->call('deleteNote')
        ->assertDontSee('Trash me');

    $this->assertSoftDeleted('notes', ['id' => $note->id]);
});

test('restores a trashed note', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Gone', 'content' => 'old']);
    $note->delete();

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('showTrash')
        ->assertSee('Gone')
        ->call('restoreNote', $note->id);

    expect($note->fresh()->trashed())->toBeFalse();
});

test('permanently deletes a trashed note', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Gone forever', 'content' => 'old']);
    $note->delete();

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('showTrash')
        ->assertSee('Gone forever')
        ->call('forceDeleteNote', $note->id);

    $this->assertDatabaseMissing('notes', ['id' => $note->id]);
});

test('cannot restore another users trashed note', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $note = $owner->notes()->create(['title' => 'Gone', 'content' => 'old']);
    $note->delete();

    $this->actingAs($intruder);

    try {
        Livewire::test('notes.index')
            ->call('showTrash')
            ->call('restoreNote', $note->id);

        $this->fail('Restoring another users note should fail.');
    } catch (ModelNotFoundException) {
        // Expected: trashed notes are only visible within the owner's scope.
    }

    expect($note->fresh()->trashed())->toBeTrue();
});

test('filters notes by folder', function () {
    $user = User::factory()->create();
    $folder = $user->folders()->create(['name' => 'Hobbies']);
    $user->notes()->create(['title' => 'Folder note', 'content' => 'old', 'folder_id' => $folder->id]);
    $user->notes()->create(['title' => 'Loose note', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectFolder', $folder->id)
        ->assertSee('Folder note')
        ->assertDontSee('Loose note');
});

test('[AC-5] redirects guests from the notes page to login', function () {
    $this->get('/notes')->assertRedirect(route('login'));
});

test('[AC-5] redirects unverified users from the notes page to email verification', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/notes')
        ->assertRedirect(route('verification.notice'));
});

test('[AC-3] displays folder names as escaped text', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $name = '<script>alert("xss")</script>';

    Livewire::test('notes.index')
        ->call('openCreateFolderModal')
        ->set('folderName', $name)
        ->call('saveFolder')
        ->assertHasNoErrors()
        ->assertSee($name)
        ->assertDontSee($name, false);
});

test('[AC-1, AC-3, AC-6] creates a normalized empty folder and keeps the open note state', function () {
    $user = User::factory()->create();
    $workFolder = $user->folders()->where('name', 'Work')->firstOrFail();
    $schoolFolder = $user->folders()->where('name', 'School')->firstOrFail();
    $note = $user->notes()->create([
        'title' => 'Work note',
        'content' => '<p>Saved content</p>',
        'folder_id' => $workFolder->id,
    ]);
    $otherUser = User::factory()->create();

    $this->actingAs($user);

    $component = Livewire::test('notes.index')
        ->call('selectFolder', $schoolFolder->id)
        ->call('selectNote', $note->id)
        ->set('title', 'Unsaved title')
        ->set('content', '<p>Unsaved editor content</p>')
        ->call('openCreateFolderModal')
        ->set('folderName', "\u{2003}Café\u{00A0}")
        ->call('saveFolder')
        ->assertHasNoErrors()
        ->assertSet('showFolderModal', false)
        ->assertSet('selectedNoteId', $note->id)
        ->assertSet('noteFolderId', $workFolder->id)
        ->assertSet('title', 'Unsaved title')
        ->assertSet('content', '<p>Unsaved editor content</p>')
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['slots']['text'] === 'Folder created.'
                && $params['dataset']['variant'] === 'success';
        });

    $folder = $user->folders()->where('name', 'Café')->firstOrFail();

    $this->assertDatabaseHas('folders', [
        'id' => $folder->id,
        'name' => 'Café',
        'name_key' => 'café',
    ]);
    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'title' => 'Work note',
        'folder_id' => $workFolder->id,
    ]);

    $user->folders()->create(['name' => 'Cafe']);
    $otherUserFolder = $otherUser->folders()->create(['name' => 'Café']);

    $this->assertDatabaseHas('folders', [
        'id' => $otherUserFolder->id,
        'user_id' => $otherUser->id,
        'name' => 'Café',
        'name_key' => 'café',
    ]);

    expect($component->get('selectedFolderId'))->toBe($folder->id);
});

test('[AC-3] rejects a folder name containing only Unicode whitespace', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('openCreateFolderModal')
        ->set('folderName', "\u{3000}\t")
        ->call('saveFolder')
        ->assertHasErrors(['folderName' => 'required'])
        ->assertSet('folderName', "\u{3000}\t")
        ->assertSet('showFolderModal', true)
        ->assertSee('Enter a folder name.')
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['dataset']['variant'] === 'danger';
        })
        ->assertNotDispatched('toast-show', function (string $name, array $params) {
            return $params['dataset']['variant'] === 'success';
        });

    $this->assertDatabaseCount('folders', 4);
});

test('[AC-3] accepts a folder name at the 255 code point limit', function () {
    $user = User::factory()->create();
    $name = str_repeat('é', 255);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('openCreateFolderModal')
        ->set('folderName', $name)
        ->call('saveFolder')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('folders', [
        'user_id' => $user->id,
        'name' => $name,
        'name_key' => $name,
    ]);
});

test('[AC-3] rejects a folder name over the 255 code point limit', function () {
    $user = User::factory()->create();
    $name = str_repeat('é', 256);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('openCreateFolderModal')
        ->set('folderName', $name)
        ->call('saveFolder')
        ->assertHasErrors(['folderName' => 'max'])
        ->assertSet('folderName', $name)
        ->assertSet('showFolderModal', true)
        ->assertSee('Folder names cannot exceed 255 characters.');

    $this->assertDatabaseCount('folders', 4);
});

test('[AC-3] rejects a folder name that differs only by capitalization', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('openCreateFolderModal')
        ->set('folderName', 'wOrK')
        ->call('saveFolder')
        ->assertHasErrors('folderName')
        ->assertSet('folderName', 'wOrK')
        ->assertSet('showFolderModal', true)
        ->assertSee('A folder with this name already exists.')
        ->assertNotDispatched('toast-show', function (string $name, array $params) {
            return $params['dataset']['variant'] === 'success';
        });

    $this->assertDatabaseCount('folders', 4);
});

test('[AC-3] shows a database uniqueness conflict inline when a duplicate is inserted concurrently', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $component = Livewire::test('notes.index')
        ->call('openCreateFolderModal')
        ->set('folderName', 'Reading');

    $insertedConflict = false;

    DB::listen(function (QueryExecuted $query) use (&$insertedConflict, $user): void {
        if (
            $insertedConflict
            || ! str_starts_with(strtolower(ltrim($query->sql)), 'select')
            || ! str_contains($query->sql, 'name_key')
        ) {
            return;
        }

        $insertedConflict = true;

        DB::table('folders')->insert([
            'user_id' => $user->id,
            'portable_id' => Str::uuid(),
            'name' => 'Reading',
            'name_key' => 'reading',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $component
        ->call('saveFolder')
        ->assertHasErrors('folderName')
        ->assertSet('folderName', 'Reading')
        ->assertSet('showFolderModal', true)
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['dataset']['variant'] === 'danger';
        })
        ->assertNotDispatched('toast-show', function (string $name, array $params) {
            return $params['dataset']['variant'] === 'success';
        });

    expect($insertedConflict)->toBeTrue();
    $this->assertDatabaseCount('folders', 5);
});

test('[AC-2, AC-6] renames a starter folder without changing its notes or selection', function () {
    $user = User::factory()->create();
    $folder = $user->folders()->where('name', 'Work')->firstOrFail();
    $note = $user->notes()->create([
        'title' => 'Book list',
        'content' => '<p>Books</p>',
        'folder_id' => $folder->id,
    ]);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectFolder', $folder->id)
        ->call('openRenameFolderModal', $folder->id)
        ->assertSet('folderName', 'Work')
        ->set('folderName', '  Books  ')
        ->call('saveFolder')
        ->assertHasNoErrors()
        ->assertSet('selectedFolderId', $folder->id)
        ->assertSet('showFolderModal', false)
        ->assertSee('Books');

    $this->assertDatabaseHas('folders', [
        'id' => $folder->id,
        'name' => 'Books',
        'name_key' => 'books',
    ]);
    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'folder_id' => $folder->id,
    ]);
});

test('[AC-2, AC-3] rejects renaming a folder to another folders normalized name', function () {
    $user = User::factory()->create();
    $folder = $user->folders()->create(['name' => 'Reading']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectFolder', $folder->id)
        ->call('openRenameFolderModal', $folder->id)
        ->set('folderName', 'wOrK')
        ->call('saveFolder')
        ->assertHasErrors('folderName')
        ->assertSet('selectedFolderId', $folder->id)
        ->assertSet('folderName', 'wOrK')
        ->assertSet('showFolderModal', true)
        ->assertSee('A folder with this name already exists.')
        ->assertNotDispatched('toast-show', function (string $name, array $params) {
            return $params['dataset']['variant'] === 'success';
        });

    $this->assertDatabaseHas('folders', [
        'id' => $folder->id,
        'name' => 'Reading',
        'name_key' => 'reading',
    ]);
});

test('[AC-6] sorts folders by their normalized name key', function () {
    $user = User::factory()->create();
    $user->folders()->create(['name' => 'zebra']);
    $user->folders()->create(['name' => 'aLPha']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->assertSeeInOrder(['All Notes', 'aLPha', 'Personal', 'Projects', 'School', 'Work', 'zebra']);
});

test('[AC-4, AC-6] deletes a starter folder and keeps its notes and attachments in All Notes', function () {
    $user = User::factory()->create();
    $folder = $user->folders()->where('name', 'Work')->firstOrFail();
    $note = $user->notes()->create([
        'title' => 'Book list',
        'content' => '<p>Books</p>',
        'folder_id' => $folder->id,
    ]);
    $attachment = $note->attachments()->create([
        'user_id' => $user->id,
        'original_name' => 'reading.pdf',
        'file_path' => 'note-attachments/'.$user->id.'/reading.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
    ]);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectFolder', $folder->id)
        ->call('selectNote', $note->id)
        ->assertSee('Permanently delete this folder? Its notes will remain in All Notes without a folder. This cannot be undone.')
        ->set('title', 'Unsaved title')
        ->call('deleteFolder', $folder->id)
        ->assertSet('selectedFolderId', null)
        ->assertSet('isTrashView', false)
        ->assertSet('selectedNoteId', $note->id)
        ->assertSet('noteFolderId', null);

    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'title' => 'Book list',
        'content' => '<p>Books</p>',
        'folder_id' => null,
    ]);
    $this->assertDatabaseHas('note_attachments', ['id' => $attachment->id]);
});

test('[AC-5] cannot rename another users folder', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $folder = $owner->folders()->create(['name' => 'Private']);
    $this->actingAs($intruder);

    try {
        Livewire::test('notes.index')->call('openRenameFolderModal', $folder->id);

        $this->fail('Renaming another users folder should fail.');
    } catch (ModelNotFoundException) {
        expect($folder->fresh()->name)->toBe('Private');
    }
});

test('[AC-5] cannot delete another users folder', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $folder = $owner->folders()->create(['name' => 'Private']);
    $this->actingAs($intruder);

    try {
        Livewire::test('notes.index')->call('deleteFolder', $folder->id);

        $this->fail('Deleting another users folder should fail.');
    } catch (ModelNotFoundException) {
        $this->assertDatabaseHas('folders', ['id' => $folder->id, 'name' => 'Private']);
    }
});

test('[AC-7] backfills folder name keys without changing existing display names', function () {
    $user = User::factory()->create();
    $migration = require database_path('migrations/2026_10_24_152100_add_name_key_to_folders_table.php');

    $migration->down();

    $folderId = DB::table('folders')->insertGetId([
        'user_id' => $user->id,
        'portable_id' => Str::uuid(),
        'name' => "  Café\u{00A0}",
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migration->up();

    $this->assertDatabaseHas('folders', [
        'id' => $folderId,
        'name' => "  Café\u{00A0}",
        'name_key' => 'café',
    ]);
});

test('[AC-7] stops the folder name migration before schema changes when existing names collide', function () {
    $user = User::factory()->create();
    $migration = require database_path('migrations/2026_10_24_152100_add_name_key_to_folders_table.php');

    $migration->down();

    $firstFolderId = DB::table('folders')->insertGetId([
        'user_id' => $user->id,
        'portable_id' => Str::uuid(),
        'name' => 'Travel',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $secondFolderId = DB::table('folders')->insertGetId([
        'user_id' => $user->id,
        'portable_id' => Str::uuid(),
        'name' => ' travel ',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    try {
        $migration->up();

        $this->fail('The migration should stop when existing names collide.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toContain('No schema or data changes were made.');
    }

    expect(Schema::hasColumn('folders', 'name_key'))->toBeFalse();
    $this->assertDatabaseHas('folders', ['id' => $firstFolderId, 'name' => 'Travel']);
    $this->assertDatabaseHas('folders', ['id' => $secondFolderId, 'name' => ' travel ']);
});

test('searches notes by title and content', function () {
    $user = User::factory()->create();
    $user->notes()->create(['title' => 'Buy milk', 'content' => 'from the store']);
    $user->notes()->create(['title' => 'Read book', 'content' => 'buy more milk first']);
    $user->notes()->create(['title' => 'Call mom', 'content' => 'on Sunday']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->set('search', 'milk')
        ->assertSee('Buy milk')
        ->assertSee('Read book')
        ->assertDontSee('Call mom');
});

test('[AC-6] shows an exact search result count with a clear control while search is active', function () {
    $user = User::factory()->create();
    $user->notes()->create(['title' => 'Buy milk', 'content' => 'from the store']);
    $user->notes()->create(['title' => 'Read book', 'content' => 'buy more milk first']);
    $user->notes()->create(['title' => 'Call mom', 'content' => 'on Sunday']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->assertSet('searchCount', null)
        ->assertDontSee('aria-label="Clear search"', false)
        ->set('search', 'milk')
        ->assertSet('searchCount', 2)
        ->assertSee('2 notes')
        ->assertSee('aria-label="Clear search"', false)
        ->set('search', '')
        ->assertSet('searchCount', null)
        ->assertDontSee('aria-label="Clear search"', false);
});

test('sorts notes alphabetically by title', function () {
    $user = User::factory()->create();
    $user->notes()->create(['title' => 'Zebra note', 'content' => 'old']);
    $user->notes()->create(['title' => 'Apple note', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->set('sortBy', 'title_asc')
        ->assertSeeInOrder(['Apple note', 'Zebra note']);
});

test('[AC-2] renders the updated date in M j, Y from the note updated timestamp', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Dated note', 'content' => 'body']);
    $note->forceFill(['updated_at' => '2024-03-05 12:00:00'])->saveQuietly();

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->assertSee('Mar 5, 2024')
        ->assertSee('data-updated-at="2024-03-05T12:00:00', false);
});

test('[AC-6] shows the typographic empty states for no notes, no matches, and empty trash', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->assertSee('id="notes-empty-state"', false)
        ->assertSee('No notes yet', false)
        ->assertSee('Capture your first thought', false)
        ->assertSee('>New note</button>', false);

    $user->notes()->create(['title' => 'Needle note', 'content' => 'body']);

    Livewire::test('notes.index')
        ->set('search', 'zzz-no-such-note')
        ->assertSee('id="notes-empty-state"', false)
        ->assertSee('No matching notes', false)
        ->assertSee('>Clear search</button>', false)
        ->assertSee('0 notes', false);

    Livewire::test('notes.index')
        ->call('showTrash')
        ->assertSee('id="notes-empty-state"', false)
        ->assertSee('Trash is empty', false)
        ->assertSee('Deleted notes appear here.', false)
        ->assertDontSee('wire:click="createNote"', false)
        ->assertDontSee('No notes yet', false);
});

test('[AC-3] derives the normalized title key whenever a note title changes', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => " \u{2003}CAFÉ\u{0085}", 'content' => '']);

    expect($note->title_key)->toBe('café');

    $note->update(['title' => " \u{00A0}Résumé\t"]);

    expect($note->fresh()->title_key)->toBe('résumé');
});

test('[AC-2, AC-3] pages duplicate titles in both directions with stable tie breakers', function () {
    $user = User::factory()->create();
    $timestamp = now()->subDay();
    $notes = collect();

    for ($index = 0; $index < 101; $index++) {
        $note = $user->notes()->create(['title' => 'Same title', 'content' => '']);
        $note->forceFill(['updated_at' => $timestamp])->saveQuietly();
        $notes->push($note);
    }

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->set('sortBy', 'title_asc')
        ->assertSee('id="note-row-'.$notes->first()->id.'"', false)
        ->assertDontSee('id="note-row-'.$notes->last()->id.'"', false)
        ->assertSet('hasMoreNotes', true)
        ->call('loadMoreNotes')
        ->assertSet('hasMoreNotes', true)
        ->assertDispatched('focus-target', fn (string $event, array $params): bool => $params['id'] === 'load-more-notes')
        ->call('loadMoreNotes')
        ->assertSee('id="note-row-'.$notes->last()->id.'"', false)
        ->assertDontSee('Load more')
        ->assertSet('matchedNotesCount', 101)
        ->assertSet('listStatusMessage', '1 notes loaded. 101 notes total.')
        ->assertDispatched('focus-target', fn (string $event, array $params): bool => $params['id'] === 'note-list-heading');

    Livewire::test('notes.index')
        ->set('sortBy', 'title_desc')
        ->assertSee('id="note-row-'.$notes->last()->id.'"', false)
        ->assertDontSee('id="note-row-'.$notes->first()->id.'"', false)
        ->call('loadMoreNotes')
        ->assertSet('hasMoreNotes', true)
        ->call('loadMoreNotes')
        ->assertSee('id="note-row-'.$notes->first()->id.'"', false)
        ->assertDontSee('Load more');
});

test('[AC-2] resumes paging without repeats after insertions and deletions between loads', function () {
    $user = User::factory()->create();
    $timestamp = now()->subHours(2);
    $notes = collect();

    for ($index = 0; $index < 80; $index++) {
        $note = $user->notes()->create(['title' => 'Paging note '.$index, 'content' => '<p>Body</p>']);
        $note->forceFill(['updated_at' => $timestamp])->saveQuietly();
        $notes->push($note);
    }

    $this->actingAs($user);

    $component = Livewire::test('notes.index');
    $firstPageIds = collect($component->get('noteRows'))->pluck('id')->all();
    $anchorId = (int) collect($component->get('noteRows'))->last()['id'];
    $deletedFromFirstPageId = (int) $firstPageIds[10];
    $deletedFromSecondPageId = (int) DB::table('notes')
        ->where('user_id', $user->id)
        ->where('id', '<', $anchorId)
        ->orderByDesc('id')
        ->value('id');

    $insertedNote = $user->notes()->create(['title' => 'Inserted between pages', 'content' => '<p>Body</p>']);
    $insertedNote->forceFill(['updated_at' => $timestamp->copy()->subMinute()])->saveQuietly();

    $user->notes()->whereKey($deletedFromFirstPageId)->delete();
    $user->notes()->whereKey($deletedFromSecondPageId)->delete();

    $component->call('loadMoreNotes');

    $loadedIds = collect($component->get('noteRows'))->pluck('id')->all();
    $secondPageIds = array_slice($loadedIds, count($firstPageIds));

    expect($loadedIds)->toHaveCount(80)
        ->and($secondPageIds)->toContain($insertedNote->id)
        ->not->toContain($deletedFromFirstPageId, $deletedFromSecondPageId)
        ->and(array_intersect($firstPageIds, $secondPageIds))->toBe([]);
});

test('[AC-2] returns a versioned cursor for the active sort and filter', function () {
    $user = User::factory()->create();
    $folder = $user->folders()->create(['name' => 'Cursor folder']);

    for ($index = 0; $index < 51; $index++) {
        $user->notes()->create([
            'title' => 'Title '.sprintf('%03d', $index),
            'content' => '<p>Body</p>',
            'folder_id' => $folder->id,
        ]);
    }

    $this->actingAs($user);

    $component = Livewire::test('notes.index')
        ->call('selectFolder', $folder->id)
        ->set('sortBy', 'title_asc');
    $cursor = $component->get('notesCursor');
    $decoded = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true, 512, JSON_THROW_ON_ERROR);
    $lastRow = collect($component->get('noteRows'))->last();
    $lastNote = $user->notes()->findOrFail($lastRow['id']);

    expect($cursor)->toMatch('/^[A-Za-z0-9_-]+$/')
        ->and($decoded['v'])->toBe(1)
        ->and($decoded['sort'])->toBe('title_asc')
        ->and($decoded['filter'])->toBe(['search' => '', 'folder_id' => $folder->id, 'trash' => false])
        ->and($decoded['key'])->toBe($lastNote->title_key)
        ->and($decoded['anchor'])->toBe($lastNote->portable_id);
});

dataset('invalid note list cursor mutations', [
    'wrong version' => fn (array $cursor): array => [...$cursor, 'v' => 2],
    'wrong sort' => fn (array $cursor): array => [...$cursor, 'sort' => 'oldest'],
    'wrong filter' => fn (array $cursor): array => [...$cursor, 'filter' => ['search' => 'needle', 'folder_id' => null, 'trash' => false]],
    'missing anchor' => fn (array $cursor): array => [...$cursor, 'anchor' => (string) Str::uuid()],
]);

test('[AC-8] restarts paging for invalid cursors with a fixed status message', function (callable $mutateCursor) {
    $user = User::factory()->create();

    for ($index = 0; $index < 61; $index++) {
        $user->notes()->create(['title' => 'Cursor note '.$index, 'content' => '<p>Body</p>']);
    }

    $this->actingAs($user);

    $component = Livewire::test('notes.index');
    $firstPageRows = $component->get('noteRows');
    $cursor = $component->get('notesCursor');
    $decoded = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true, 512, JSON_THROW_ON_ERROR);
    $invalidCursor = encodeNotesTestCursor($mutateCursor($decoded));

    $component->set('notesCursor', $invalidCursor)
        ->call('loadMoreNotes')
        ->assertSet('noteRows', $firstPageRows)
        ->assertSet('notesCursor', $cursor)
        ->assertSet('listStatusMessage', 'The note list was refreshed because its page was no longer valid.')
        ->assertSet('listMessageId', 1)
        ->assertDispatched('focus-target', fn (string $event, array $params): bool => $params['id'] === 'note-list-heading');
})->with('invalid note list cursor mutations');

test('[AC-5] clears the editor when a committed search excludes its selected note', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Keep this note', 'content' => '<p>Draft</p>']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('title', 'Unsaved title')
        ->set('search', 'not found')
        ->assertSet('selectedNoteId', null)
        ->assertSet('title', '')
        ->assertSet('content', '')
        ->assertDispatched('focus-target', fn (string $event, array $params): bool => $params['id'] === 'note-list-heading');
});

test('[AC-8] discards a cursor whose anchor belongs to another user', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $foreignNote = $owner->notes()->create(['title' => 'Private note', 'content' => '']);
    $ownNote = $intruder->notes()->create(['title' => 'My note', 'content' => '']);
    $cursor = rtrim(strtr(base64_encode(json_encode([
        'v' => 1,
        'sort' => 'newest',
        'filter' => ['search' => '', 'folder_id' => null, 'trash' => false],
        'key' => $foreignNote->updated_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
        'anchor' => $foreignNote->portable_id,
    ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

    $this->actingAs($intruder);

    Livewire::test('notes.index')
        ->set('notesCursor', $cursor)
        ->call('loadMoreNotes')
        ->assertSee($ownNote->title)
        ->assertDontSee($foreignNote->title)
        ->assertSet('notesCursor', null)
        ->assertSet('listStatusMessage', 'The note list was refreshed because its page was no longer valid.');
});

test('[AC-9] reads a bounded content preview for the note list', function () {
    $user = User::factory()->create();
    $user->notes()->create([
        'title' => 'Long body',
        'content' => str_repeat('x', 3000),
    ]);

    $listQueries = [];

    DB::listen(function (QueryExecuted $query) use (&$listQueries): void {
        if (str_contains(strtolower($query->sql), 'substr(notes.content, 1, 2000)')) {
            $listQueries[] = strtolower($query->sql);
        }
    });

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->assertSee(str_repeat('x', 117).'...')
        ->assertDontSee(str_repeat('x', 121), false);

    expect($listQueries)->toHaveCount(1)
        ->and($listQueries[0])->toContain('limit 51');
});

test('[AC-10] guards the notes list query against unbounded reads and N plus one patterns', function () {
    $user = User::factory()->create();

    for ($index = 0; $index < 51; $index++) {
        $user->notes()->create([
            'title' => 'Guard note '.$index,
            'content' => str_repeat('x', 3000),
        ]);
    }

    $listQueries = [];

    DB::listen(function (QueryExecuted $query) use (&$listQueries): void {
        $sql = strtolower($query->sql);

        if (str_contains($sql, 'substr(notes.content, 1, 2000)')) {
            $listQueries[] = $sql;
        }
    });

    $this->actingAs($user);

    Livewire::test('notes.index');

    expect($listQueries)->toHaveCount(1)
        ->and($listQueries[0])->toContain('limit 51')
        ->toContain('substr(notes.content, 1, 2000) as content')
        ->not->toContain('"notes"."content"');
});

test('[AC-4] keeps the note list and cursor unchanged when loading more notes fails', function () {
    $user = User::factory()->create();

    for ($index = 0; $index < 110; $index++) {
        $user->notes()->create([
            'title' => 'Load more note '.$index,
            'content' => '<p>Body</p>',
        ]);
    }

    $selectedNote = $user->notes()->firstOrFail();
    $this->actingAs($user);

    $component = Livewire::test('notes.index')
        ->call('selectNote', $selectedNote->id);

    $noteRows = $component->get('noteRows');
    $notesCursor = $component->get('notesCursor');
    $selectedNoteId = $component->get('selectedNoteId');
    $statusMessageId = $component->get('listMessageId');

    expect($notesCursor)->not->toBeNull();

    $failNextListQuery = true;

    DB::listen(function (QueryExecuted $query) use (&$failNextListQuery): void {
        if (! $failNextListQuery || ! str_contains(strtolower($query->sql), 'substr(notes.content, 1, 2000)')) {
            return;
        }

        $failNextListQuery = false;

        throw new QueryException(
            $query->connectionName,
            $query->sql,
            $query->bindings,
            new RuntimeException('Forced list query failure.'),
        );
    });

    $component->call('loadMoreNotes')
        ->assertSet('noteRows', $noteRows)
        ->assertSet('notesCursor', $notesCursor)
        ->assertSet('selectedNoteId', $selectedNoteId)
        ->assertSet('listStatusMessage', 'Could not load more notes. Try again.')
        ->assertSet('listMessageId', $statusMessageId + 1);

    expect($failNextListQuery)->toBeFalse();

    $component->call('loadMoreNotes')
        ->assertSet('listStatusMessage', '50 notes loaded.')
        ->assertSet('listMessageId', $statusMessageId + 2);

    expect($component->get('noteRows'))->toHaveCount(100);
});

test('[AC-7] backfills normalized note title keys across chunk boundaries and adds read indexes', function () {
    $user = User::factory()->create();
    $migration = require database_path('migrations/2026_11_21_143804_add_title_key_and_read_indexes_to_notes_table.php');

    $migration->down();

    $timestamp = now()->toDateTimeString();
    $notes = [];

    for ($index = 0; $index < 501; $index++) {
        $notes[] = [
            'user_id' => $user->id,
            'portable_id' => (string) Str::uuid(),
            'title' => $index === 500 ? " \u{2003}CAFÉ\u{0085}" : 'Title '.$index,
            'content' => '',
            'version' => 1,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }

    foreach (array_chunk($notes, 100) as $chunk) {
        DB::table('notes')->insert($chunk);
    }

    $migration->up();

    expect(DB::table('notes')->whereNull('title_key')->count())->toBe(0)
        ->and(DB::table('notes')->where('title', " \u{2003}CAFÉ\u{0085}")->value('title_key'))->toBe('café');

    $indexes = collect(DB::select("PRAGMA index_list('notes')"))->pluck('name');

    expect($indexes)->toContain(
        'notes_user_updated_id_index',
        'notes_user_folder_updated_id_index',
        'notes_user_deleted_updated_id_index',
        'notes_user_title_key_id_index',
    );
});

test('[AC-12] declares the Dexie indexes required by local note paging', function () {
    $source = file_get_contents(resource_path('js/offline-app.js'));

    expect($source)->toContain(
        '[user_id+updated_at+portable_id]',
        '[user_id+folder_portable_id+updated_at+portable_id]',
        '[user_id+deleted_at+updated_at+portable_id]',
        '[user_id+title_key+portable_id]',
    );
});

test('rejects saving a note into another users folder', function () {
    $user = User::factory()->create();
    $victim = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);
    $victimFolder = $victim->folders()->create(['name' => 'Victim']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('noteFolderId', $victimFolder->id)
        ->call('saveNote', '<p>New content</p>')
        ->assertHasErrors(['noteFolderId']);

    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'folder_id' => null,
    ]);
});

test('rejects an overlong title when saving', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('title', str_repeat('a', 256))
        ->call('saveNote', '<p>New content</p>')
        ->assertHasErrors(['title']);

    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'title' => 'Old',
    ]);
});

test('rejects an empty title when saving', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('title', '')
        ->call('saveNote', '<p>New content</p>')
        ->assertHasErrors(['title']);

    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'title' => 'Old',
    ]);
});

test('uploads a valid file to the selected note', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    $file = UploadedFile::fake()->createWithContent('doc.pdf', '%PDF-1.4 fake content');

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('attachment', $file)
        ->call('uploadAttachment')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('note_attachments', [
        'note_id' => $note->id,
        'user_id' => $user->id,
        'original_name' => 'doc.pdf',
    ]);

    $path = $note->attachments()->firstOrFail()->file_path;

    Storage::disk('local')->assertExists($path);
});

test('rejects an upload with a disallowed file type', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    $file = UploadedFile::fake()->createWithContent('evil.exe', 'not an allowed type');

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('attachment', $file)
        ->call('uploadAttachment')
        ->assertHasErrors(['attachment']);

    $this->assertDatabaseCount('note_attachments', 0);
});

test('includes the queued upload in the file picker cancel handler', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);
    $note->attachments()->create([
        'user_id' => $user->id,
        'original_name' => 'existing.pdf',
        'file_path' => 'note-attachments/'.$user->id.'/existing.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
    ]);
    $this->actingAs($user);

    $file = UploadedFile::fake()->createWithContent('doc.pdf', '%PDF-1.4 fake content');

    $component = Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('attachment', $file);
    $temporaryFilename = $component->get('attachment')->getFilename();

    $component->assertSeeHtml(
        'x-on:cancel="$wire.removeUpload(\'attachment\', \''.$temporaryFilename.'\')"'
    );
});

test('keeps the required attachment error visible', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);
    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->call('uploadAttachment')
        ->assertHasErrors('attachment')
        ->assertSet('attachmentValidationAttempt', 1)
        ->assertSee('The attachment field is required.')
        ->assertSeeHtml('role="alert"')
        ->assertDontSeeHtml('setTimeout(() => visible = false, 5000)');
});

test('rejects an upload exceeding the size limit', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    $file = UploadedFile::fake()->create('big.pdf', 11 * 1024);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('attachment', $file)
        ->call('uploadAttachment')
        ->assertHasErrors(['attachment']);

    $this->assertDatabaseCount('note_attachments', 0);
});

test('downloads an attachment owned by the user', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $path = 'note-attachments/'.$user->id.'/doc.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 fake content');

    $attachment = $note->attachments()->create([
        'user_id' => $user->id,
        'original_name' => 'doc.pdf',
        'file_path' => $path,
        'mime_type' => 'application/pdf',
        'file_size' => 24,
    ]);

    $this->actingAs($user);

    $this->get(route('note-attachments.download', $attachment))
        ->assertOk()
        ->assertDownload('doc.pdf');
});

test('read only note view lists attachments with download links', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $attachment = $note->attachments()->create([
        'user_id' => $user->id,
        'original_name' => 'doc.pdf',
        'file_path' => 'note-attachments/'.$user->id.'/doc.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 24,
    ]);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->assertSet('isEditing', false)
        ->assertSeeHtml('data-test="view-attachment-download"')
        ->assertSeeHtml(route('note-attachments.download', $attachment, false))
        ->assertSeeHtml('doc.pdf');
});

test('forbids downloading another users attachment', function () {
    notesTestTmpDisk();

    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $note = $owner->notes()->create(['title' => 'Old', 'content' => 'old']);

    $path = 'note-attachments/'.$owner->id.'/doc.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 fake content');

    $attachment = $note->attachments()->create([
        'user_id' => $owner->id,
        'original_name' => 'doc.pdf',
        'file_path' => $path,
        'mime_type' => 'application/pdf',
        'file_size' => 24,
    ]);

    $this->actingAs($intruder);

    $this->get(route('note-attachments.download', $attachment))
        ->assertForbidden();
});

test('returns 404 when downloading a missing file', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $attachment = $note->attachments()->create([
        'user_id' => $user->id,
        'original_name' => 'doc.pdf',
        'file_path' => 'note-attachments/'.$user->id.'/gone.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 24,
    ]);

    $this->actingAs($user);

    $this->get(route('note-attachments.download', $attachment))
        ->assertNotFound();
});

test('deletes an attachment and its file', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $path = 'note-attachments/'.$user->id.'/doc.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 fake content');

    $attachment = $note->attachments()->create([
        'user_id' => $user->id,
        'original_name' => 'doc.pdf',
        'file_path' => $path,
        'mime_type' => 'application/pdf',
        'file_size' => 24,
    ]);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->call('deleteAttachment', $attachment->id);

    $this->assertDatabaseMissing('note_attachments', ['id' => $attachment->id]);
    Storage::disk('local')->assertMissing($path);
});

test('cannot delete another users attachment', function () {
    notesTestTmpDisk();

    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $ownerNote = $owner->notes()->create(['title' => 'Old', 'content' => 'old']);
    $intruderNote = $intruder->notes()->create(['title' => 'Mine', 'content' => 'mine']);

    $path = 'note-attachments/'.$owner->id.'/doc.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 fake content');

    $attachment = $ownerNote->attachments()->create([
        'user_id' => $owner->id,
        'original_name' => 'doc.pdf',
        'file_path' => $path,
        'mime_type' => 'application/pdf',
        'file_size' => 24,
    ]);

    $this->actingAs($intruder);

    try {
        Livewire::test('notes.index')
            ->call('selectNote', $intruderNote->id)
            ->call('deleteAttachment', $attachment->id);

        $this->fail('Deleting another users attachment should fail.');
    } catch (ModelNotFoundException) {
        // Expected: the attachment is invisible outside the owner's notes.
    }

    $this->assertDatabaseHas('note_attachments', ['id' => $attachment->id]);
    Storage::disk('local')->assertExists($path);
});

test('deleting an attachment with a missing file still removes the record', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $attachment = $note->attachments()->create([
        'user_id' => $user->id,
        'original_name' => 'doc.pdf',
        'file_path' => 'note-attachments/'.$user->id.'/gone.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 24,
    ]);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->call('deleteAttachment', $attachment->id);

    $this->assertDatabaseMissing('note_attachments', ['id' => $attachment->id]);
});

test('shows a success toast when saving a note', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('title', 'Updated')
        ->call('saveNote', '<p>Body</p>')
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['slots']['text'] === 'Note saved.'
                && $params['dataset']['variant'] === 'success';
        });
});

test('shows an error toast and keeps the note unchanged when saving fails validation', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Original', 'content' => 'original']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('title', '')
        ->call('saveNote', '<p>Should not persist</p>')
        ->assertHasErrors('title')
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['dataset']['variant'] === 'danger';
        });

    $this->assertDatabaseHas('notes', [
        'id' => $note->id,
        'title' => 'Original',
        'content' => 'original',
    ]);
});

test('creating a note opens the editor for the new note', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $component = Livewire::test('notes.index')
        ->call('createNote');

    $note = $user->notes()->latest('id')->firstOrFail();

    $component
        ->assertSet('selectedNoteId', $note->id)
        ->assertSet('isEditing', true)
        ->assertSeeHtml('data-notes-editor style="display: block"');
});

test('shows a success toast when creating a note', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('createNote')
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['slots']['text'] === 'Note created.'
                && $params['dataset']['variant'] === 'success';
        });
});

test('shows a success toast when uploading an attachment', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    $file = UploadedFile::fake()->createWithContent('doc.pdf', '%PDF-1.4 fake content');

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('attachment', $file)
        ->call('uploadAttachment')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['slots']['text'] === 'Attachment uploaded.'
                && $params['dataset']['variant'] === 'success';
        });
});

test('shows an error toast when an attachment upload is rejected', function () {
    notesTestTmpDisk();

    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    $file = UploadedFile::fake()->create('malware.exe', 10);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->set('attachment', $file)
        ->call('uploadAttachment')
        ->assertHasErrors('attachment')
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['dataset']['variant'] === 'danger';
        });

    $this->assertDatabaseCount('note_attachments', 0);
});

test('shows a success toast when deleting and restoring a note', function () {
    $user = User::factory()->create();
    $note = $user->notes()->create(['title' => 'Old', 'content' => 'old']);

    $this->actingAs($user);

    Livewire::test('notes.index')
        ->call('selectNote', $note->id)
        ->call('deleteNote')
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['slots']['text'] === 'Note moved to trash.';
        });

    Livewire::test('notes.index')
        ->call('restoreNote', $note->id)
        ->assertDispatched('toast-show', function (string $name, array $params) {
            return $params['slots']['text'] === 'Note restored.';
        });

    $this->assertDatabaseHas('notes', ['id' => $note->id, 'deleted_at' => null]);
});
