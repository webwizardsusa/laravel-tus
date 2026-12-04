<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Webwizardsusa\Tus\Enums\UploadStatus;
use Webwizardsusa\Tus\Events\UploadCompleted;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Tests\TestCase;

uses(TestCase::class);

/**
 * Sends a TUS request with `Tus-Resumable: 1.0.0` plus the given headers and raw body.
 *
 * @param  array<string, string>  $headers
 */
function tusRequest(TestCase $test, string $method, string $uri, array $headers = [], ?string $body = null): TestResponse
{
    $server = (fn (array $headers): array => $this->transformHeadersToServerVars($headers))
        ->call($test, ['Tus-Resumable' => '1.0.0', ...$headers]);

    return $test->call($method, $uri, [], [], [], $server, $body);
}

function tusCreate(TestCase $test, string $profile, int $length, string $metadata = 'filename bm90ZXMudHh0'): Upload
{
    $response = tusRequest($test, 'POST', "/tus/{$profile}", ['Upload-Length' => (string) $length, 'Upload-Metadata' => $metadata]);
    $response->assertCreated();

    return Upload::query()->findOrFail(Str::afterLast($response->headers->get('Location'), '/'));
}

/**
 * @param  array<string, string>  $headers
 */
function tusPatch(TestCase $test, Upload $upload, string $body, int $offset, array $headers = []): TestResponse
{
    return tusRequest($test, 'PATCH', "/tus/{$upload->profile}/{$upload->getKey()}", [
        'Content-Type' => 'application/offset+octet-stream',
        'Upload-Offset' => (string) $offset,
        ...$headers,
    ], $body);
}

describe('OPTIONS', function (): void {
    it('advertises the version, extensions, size limit and checksum algorithms', function (): void {
        $this->call('OPTIONS', '/tus/documents')
            ->assertNoContent()
            ->assertHeader('Tus-Resumable', '1.0.0')
            ->assertHeader('Tus-Version', '1.0.0')
            ->assertHeader('Tus-Extension', 'creation,termination,expiration,checksum')
            ->assertHeader('Tus-Max-Size', '1024')
            ->assertHeader('Tus-Checksum-Algorithm', 'sha1');
    });

    it('returns 404 for a profile that is not registered', function (): void {
        $this->call('OPTIONS', '/tus/unknown')->assertNotFound();
    });
});

describe('POST', function (): void {
    it('creates an Upload owned by the signed-in user', function (): void {
        $user = $this->makeUser();
        $this->actingAs($user);

        $response = tusRequest($this, 'POST', '/tus/documents', ['Upload-Length' => '11', 'Upload-Metadata' => 'filename bm90ZXMudHh0,private']);

        $upload = Upload::query()->sole();
        $response->assertCreated()
            ->assertHeader('Location', "http://localhost/tus/documents/{$upload->getKey()}")
            ->assertHeader('Upload-Expires', $upload->expires_at->toRfc7231String());
        expect($upload)
            ->owner->toBe("user:{$user->getKey()}")
            ->length->toBe(11)
            ->offset->toBe(0)
            ->status->toBe(UploadStatus::Uploading)
            ->metadata->toBe(['filename' => 'notes.txt', 'private' => '']);
        Storage::disk('local')->assertExists("tus/{$upload->getKey()}");
    });

    it('returns 403 to a guest when the profile is for signed-in users', function (): void {
        tusRequest($this, 'POST', '/tus/documents', ['Upload-Length' => '11'])->assertForbidden();

        expect(Upload::query()->count())->toBe(0);
    });

    it('creates an Upload owned by the session when the profile allows guests', function (): void {
        tusRequest($this, 'POST', '/tus/public', ['Upload-Length' => '11'])->assertCreated();

        expect(Upload::query()->sole()->owner)->toBe('session:'.$this->app['session.store']->getId());
    });

    it('returns 413 when the length is over the profile\'s limit', function (): void {
        $this->actingAs($this->makeUser());

        tusRequest($this, 'POST', '/tus/documents', ['Upload-Length' => '1025'])->assertStatus(413);

        expect(Upload::query()->count())->toBe(0);
    });

    it('returns 400 for an unusable Upload-Length', function (array $headers): void {
        $this->actingAs($this->makeUser());

        tusRequest($this, 'POST', '/tus/documents', $headers)->assertBadRequest();

        expect(Upload::query()->count())->toBe(0);
    })->with([
        'missing' => [[]],
        'not a number' => [['Upload-Length' => 'lots']],
        'negative' => [['Upload-Length' => '-1']],
        'deferred' => [['Upload-Defer-Length' => '1']],
    ]);

    it('returns 400 for malformed metadata', function (): void {
        $this->actingAs($this->makeUser());

        tusRequest($this, 'POST', '/tus/documents', ['Upload-Length' => '11', 'Upload-Metadata' => 'filename not!base64'])->assertBadRequest();
    });

    it('returns 412 without a supported Tus-Resumable header', function (): void {
        $this->actingAs($this->makeUser());

        $this->post('/tus/documents', [], ['Upload-Length' => '11'])
            ->assertStatus(412)
            ->assertHeader('Tus-Version', '1.0.0');
    });

    it('completes an empty file at once', function (): void {
        $this->actingAs($this->makeUser());

        tusCreate($this, 'anything', 0);

        expect(Upload::query()->sole()->status)->toBe(UploadStatus::Complete);
    });
});

describe('HEAD', function (): void {
    it('reports the offset, length and metadata without caching', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);
        tusPatch($this, $upload, 'hello', 0);

        tusRequest($this, 'HEAD', "/tus/documents/{$upload->getKey()}")
            ->assertOk()
            ->assertHeader('Upload-Offset', '5')
            ->assertHeader('Upload-Length', '11')
            ->assertHeader('Upload-Metadata', 'filename bm90ZXMudHh0')
            ->assertHeader('Cache-Control', 'no-store, private');
    });

    it('returns 404 for another user\'s Upload', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        $this->actingAs($this->makeUser());

        tusRequest($this, 'HEAD', "/tus/documents/{$upload->getKey()}")->assertNotFound();
    });

    it('returns 404 under a different profile', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        tusRequest($this, 'HEAD', "/tus/anything/{$upload->getKey()}")->assertNotFound();
    });

    it('returns 410 once the Upload has expired', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        $this->travel(1441)->minutes();

        tusRequest($this, 'HEAD', "/tus/documents/{$upload->getKey()}")->assertGone();
    });
});

describe('PATCH', function (): void {
    it('appends the body and returns the new offset', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        tusPatch($this, $upload, 'hello', 0)->assertNoContent()->assertHeader('Upload-Offset', '5');
        tusPatch($this, $upload, ' world', 5)->assertNoContent()->assertHeader('Upload-Offset', '11');

        Storage::disk('local')->assertExists("tus/{$upload->getKey()}", 'hello world');
    });

    it('completes the Upload on its last byte and dispatches UploadCompleted', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);
        Event::fake([UploadCompleted::class]);

        tusPatch($this, $upload, 'hello world', 0)->assertNoContent();

        expect($upload->refresh())->status->toBe(UploadStatus::Complete)->mime_type->toBe('text/plain');
        Event::assertDispatched(UploadCompleted::class, fn (UploadCompleted $event): bool => $event->upload->is($upload));
    });

    it('rejects content the profile does not accept, deleting the file', function (): void {
        $this->actingAs($this->makeUser());
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $upload = tusCreate($this, 'documents', strlen($png));
        Event::fake([UploadCompleted::class]);

        tusPatch($this, $upload, $png, 0)
            ->assertUnprocessable()
            ->assertJson(['message' => 'Files of type [image/png] are not accepted.']);

        expect($upload->refresh())->status->toBe(UploadStatus::Rejected);
        Storage::disk('local')->assertMissing("tus/{$upload->getKey()}");
        Event::assertNotDispatched(UploadCompleted::class);
        tusRequest($this, 'HEAD', "/tus/documents/{$upload->getKey()}")->assertGone();
    });

    it('returns 409 when the offset does not match, writing nothing', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);
        tusPatch($this, $upload, 'hello', 0);

        tusPatch($this, $upload, 'world', 0)->assertConflict()->assertHeader('Upload-Offset', '5');

        Storage::disk('local')->assertExists("tus/{$upload->getKey()}", 'hello');
    });

    it('returns 415 for a body that is not an offset stream', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        tusPatch($this, $upload, 'hello', 0, ['Content-Type' => 'text/plain'])->assertUnsupportedMediaType();
    });

    it('accepts a body that matches its sha1 checksum', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        tusPatch($this, $upload, 'hello', 0, ['Upload-Checksum' => 'sha1 '.base64_encode(sha1('hello', true))])
            ->assertNoContent()
            ->assertHeader('Upload-Offset', '5');
    });

    it('returns 460 and discards a body that fails its checksum', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        tusPatch($this, $upload, 'hello', 0, ['Upload-Checksum' => 'sha1 '.base64_encode(sha1('other', true))])->assertStatus(460);

        expect($upload->refresh()->offset)->toBe(0);
        Storage::disk('local')->assertExists("tus/{$upload->getKey()}", '');
    });

    it('returns 400 for an unsupported checksum algorithm', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        tusPatch($this, $upload, 'hello', 0, ['Upload-Checksum' => 'md5 '.base64_encode(md5('hello', true))])->assertBadRequest();
    });

    it('returns 400 and discards a body that runs past the length', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 4);

        tusPatch($this, $upload, 'hello', 0)->assertBadRequest();

        expect($upload->refresh()->offset)->toBe(0);
        Storage::disk('local')->assertExists("tus/{$upload->getKey()}", '');
    });

    it('starts the expiry clock again', function (): void {
        $this->freezeTime();
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        $this->travel(1000)->minutes();
        tusPatch($this, $upload, 'hello', 0);

        expect($upload->refresh()->expires_at->toDateTimeString())->toBe(now()->addMinutes(1440)->toDateTimeString());
    });

    it('returns 404 for another user\'s Upload', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        $this->actingAs($this->makeUser());

        tusPatch($this, $upload, 'hello', 0)->assertNotFound();
        expect($upload->refresh()->offset)->toBe(0);
    });

    it('returns 410 once the Upload has expired', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        $this->travel(1441)->minutes();

        tusPatch($this, $upload, 'hello', 0)->assertGone();
    });
});

describe('DELETE', function (): void {
    it('deletes the Upload and its file', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        tusRequest($this, 'DELETE', "/tus/documents/{$upload->getKey()}")->assertNoContent();

        expect(Upload::query()->count())->toBe(0);
        Storage::disk('local')->assertMissing("tus/{$upload->getKey()}");
    });

    it('returns 404 for another user\'s Upload', function (): void {
        $this->actingAs($this->makeUser());
        $upload = tusCreate($this, 'documents', 11);

        $this->actingAs($this->makeUser());

        tusRequest($this, 'DELETE', "/tus/documents/{$upload->getKey()}")->assertNotFound();
        expect(Upload::query()->count())->toBe(1);
    });
});
