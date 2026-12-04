<?php

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webwizardsusa\Tus\Enums\UploadStatus;
use Webwizardsusa\Tus\Exceptions\UnclaimableUpload;
use Webwizardsusa\Tus\Facades\Tus;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Tests\TestCase;

uses(TestCase::class);

it('moves the file to the target disk under a random name, and deletes the Upload', function (): void {
    Storage::fake('documents');
    Str::createRandomStringsUsing(fn (): string => 'random');
    $upload = $this->makeUpload($this->makeUser());

    $path = Tus::claim($upload->getKey())->store('notes', 'documents');

    expect($path)->toBe('notes/random.txt');
    Storage::disk('documents')->assertExists('notes/random.txt', 'hello world');
    Storage::disk('local')->assertMissing($upload->stagingPath());
    expect(Upload::query()->count())->toBe(0);

    Str::createRandomStringsNormally();
});

it('stores under the given name', function (): void {
    Storage::fake('documents');
    $upload = $this->makeUpload($this->makeUser());

    $path = Tus::claim($upload)->storeAs('notes', 'kept.txt', ['disk' => 'documents']);

    expect($path)->toBe('notes/kept.txt');
    Storage::disk('documents')->assertExists('notes/kept.txt', 'hello world');
});

it('takes the extension from the sniffed type when the client name has none', function (): void {
    Storage::fake('documents');
    Str::createRandomStringsUsing(fn (): string => 'random');
    $upload = $this->makeUpload($this->makeUser(), ['metadata' => ['filename' => 'notes']]);

    expect(Tus::claim($upload)->store('', 'documents'))->toBe('random.txt');

    Str::createRandomStringsNormally();
});

it('refuses an Upload that cannot be Claimed, keeping it', function (array $attributes, string $message): void {
    Storage::fake('documents');
    $upload = $this->makeUpload($this->makeUser(), $attributes);

    expect(fn () => Tus::claim($upload)->store('notes', 'documents'))->toThrow(UnclaimableUpload::class, $message);

    expect(Upload::query()->count())->toBe(1);
    Storage::disk('local')->assertExists($upload->stagingPath());
})->with([
    'still uploading' => [['status' => UploadStatus::Uploading], 'is uploading'],
    'rejected' => [['status' => UploadStatus::Rejected], 'is rejected'],
    'expired' => [['expires_at' => now()->subMinute()], 'has Expired'],
]);

it('refuses an Upload that does not exist', function (): void {
    expect(fn () => Tus::claim('01JAAAAAAAAAAAAAAAAAAAAAAA'))->toThrow(UnclaimableUpload::class, "doesn't exist");
});
