<?php

use Illuminate\Support\Facades\Validator;
use Webwizardsusa\Tus\Enums\UploadStatus;
use Webwizardsusa\Tus\Rules\CompleteUpload;
use Webwizardsusa\Tus\Tests\TestCase;

uses(TestCase::class);

/**
 * @return array<string, list<string>>
 */
function completeUploadErrors(mixed $value, ?string $profile = 'documents'): array
{
    return Validator::make(['file' => $value], ['file' => [new CompleteUpload($profile)]])->errors()->toArray();
}

it('passes a Complete Upload the current user owns', function (): void {
    $user = $this->makeUser();
    $this->actingAs($user);

    expect(completeUploadErrors($this->makeUpload($user)->getKey()))->toBe([]);
});

it('passes any profile when none is given', function (): void {
    $user = $this->makeUser();
    $this->actingAs($user);

    expect(completeUploadErrors($this->makeUpload($user, ['profile' => 'anything'])->getKey(), null))->toBe([]);
});

it('fails as missing for an Upload that is absent, someone else\'s or under another profile', function (Closure $value): void {
    $user = $this->makeUser();
    $this->actingAs($user);

    expect(completeUploadErrors($value->call($this, $user)))
        ->toBe(['file' => ['The file upload could not be found. Please upload the file again.']]);
})->with([
    'absent' => [fn (): string => '01JAAAAAAAAAAAAAAAAAAAAAAA'],
    'not a string' => [fn (): array => ['01JAAAAAAAAAAAAAAAAAAAAAAA']],
    'someone else\'s' => [fn (): string => $this->makeUpload($this->makeUser())->getKey()],
    'another profile' => [fn ($user): string => $this->makeUpload($user, ['profile' => 'anything'])->getKey()],
]);

it('fails with its own message for an Upload that is not claimable', function (array $attributes, string $message): void {
    $user = $this->makeUser();
    $this->actingAs($user);

    expect(completeUploadErrors($this->makeUpload($user, $attributes)->getKey()))->toBe(['file' => [$message]]);
})->with([
    'expired' => [['expires_at' => now()->subMinute()], 'The file upload expired. Please upload the file again.'],
    'rejected' => [['status' => UploadStatus::Rejected], 'The file file is not an accepted type.'],
    'still uploading' => [['status' => UploadStatus::Uploading, 'offset' => 3], 'The file upload has not finished yet.'],
]);
