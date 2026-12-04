<?php

use Webwizardsusa\Tus\UploadProfile;

it('reads sizes in bytes or with a unit suffix', function (int|string $size, int $bytes): void {
    expect(UploadProfile::parseSize($size))->toBe($bytes);
})->with([
    [2048, 2048],
    ['512', 512],
    ['1K', 1024],
    ['5 MB', 5 * 1024 ** 2],
    ['2g', 2 * 1024 ** 3],
]);

it('refuses an unreadable size', function (): void {
    expect(fn () => UploadProfile::parseSize('lots'))->toThrow(InvalidArgumentException::class);
});

it('matches content types exactly or by wildcard', function (?string $mimeType, bool $accepted): void {
    $profile = (new UploadProfile('media'))->mimes(['video/*', 'application/PDF']);

    expect($profile->acceptsMimeType($mimeType))->toBe($accepted);
})->with([
    ['video/mp4', true],
    ['application/pdf', true],
    ['image/png', false],
    ['videos/mp4', false],
    [null, false],
]);

it('accepts every type when none are listed', function (): void {
    expect((new UploadProfile('any'))->acceptsMimeType(null))->toBeTrue();
});

it('refuses a name that cannot sit in a URL segment', function (): void {
    expect(fn () => new UploadProfile('my videos'))->toThrow(InvalidArgumentException::class);
});
