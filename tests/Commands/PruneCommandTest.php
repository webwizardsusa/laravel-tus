<?php

use Illuminate\Support\Facades\Storage;
use Webwizardsusa\Tus\Enums\UploadStatus;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Tests\TestCase;

uses(TestCase::class);

/**
 * A staging file last modified the given number of minutes ago. File times follow the real clock, not travel().
 */
function pruneStagingFile(string $path, int $minutesOld): void
{
    Storage::disk('local')->put($path, 'left behind');
    touch(Storage::disk('local')->path($path), now()->subMinutes($minutesOld)->getTimestamp());
}

it('deletes Expired Uploads in every status with their files, keeping live ones', function (): void {
    $user = $this->makeUser();
    $expired = collect(UploadStatus::cases())->map(fn (UploadStatus $status): Upload => $this->makeUpload($user, [
        'status' => $status,
        'expires_at' => now()->subMinute(),
    ]));
    $live = $this->makeUpload($user);

    $this->artisan('tus:prune')->expectsOutputToContain('Pruned 3 uploads.')->assertSuccessful();

    expect(Upload::query()->pluck('id')->all())->toBe([$live->getKey()]);
    $expired->each(fn (Upload $upload) => Storage::disk('local')->assertMissing($upload->stagingPath()));
    Storage::disk('local')->assertExists($live->stagingPath());
});

it('lists the Expired Uploads and deletes nothing when pretending', function (): void {
    $this->freezeTime();
    $upload = $this->makeUpload($this->makeUser(), ['expires_at' => now()->subMinute()]);

    $this->artisan('tus:prune --pretend')
        ->expectsTable(['Upload', 'Profile', 'Status', 'Offset', 'Length', 'Expired'], [
            [$upload->getKey(), 'documents', 'complete', 11, 11, now()->subMinute()->toDateTimeString()],
        ])
        ->expectsOutputToContain('Would prune 1 upload.')
        ->assertSuccessful();

    expect(Upload::query()->count())->toBe(1);
    Storage::disk('local')->assertExists($upload->stagingPath());
});

it('deletes staging files no Upload owns once they are older than the TTL', function (): void {
    $owned = $this->makeUpload($this->makeUser(), ['expires_at' => now()->addWeek()]);
    pruneStagingFile('tus/01jorphanedfileaaaaaaaaaaa', minutesOld: 1441);
    pruneStagingFile('tus/01jfreshfileaaaaaaaaaaaaaa', minutesOld: 5);
    touch(Storage::disk('local')->path($owned->stagingPath()), now()->subMinutes(1441)->getTimestamp());

    $this->artisan('tus:prune --orphans')->expectsOutputToContain('Deleted 1 orphaned file.')->assertSuccessful();

    Storage::disk('local')->assertMissing('tus/01jorphanedfileaaaaaaaaaaa');
    Storage::disk('local')->assertExists('tus/01jfreshfileaaaaaaaaaaaaaa');
    Storage::disk('local')->assertExists($owned->stagingPath());
});

it('leaves orphaned files alone without the option', function (): void {
    pruneStagingFile('tus/01jorphanedfileaaaaaaaaaaa', minutesOld: 1441);

    $this->artisan('tus:prune')->doesntExpectOutputToContain('orphaned')->assertSuccessful();

    Storage::disk('local')->assertExists('tus/01jorphanedfileaaaaaaaaaaa');
});

it('lists orphaned files and deletes nothing when pretending', function (): void {
    pruneStagingFile('tus/01jorphanedfileaaaaaaaaaaa', minutesOld: 1441);

    $this->artisan('tus:prune --orphans --pretend')
        ->expectsOutputToContain('tus/01jorphanedfileaaaaaaaaaaa')
        ->expectsOutputToContain('Would delete 1 orphaned file.')
        ->assertSuccessful();

    Storage::disk('local')->assertExists('tus/01jorphanedfileaaaaaaaaaaa');
});
