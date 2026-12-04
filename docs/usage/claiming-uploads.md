---
title: Claiming Uploads
weight: 30
description: Validate an Upload ID with CompleteUpload, Claim it onto a disk, and react to completed Uploads.
---

A Complete Upload waits in staging until your code Claims it. Claiming moves its file to the disk and path you choose,
then deletes the Upload. Until then nothing is in your storage, so an abandoned form leaves nothing behind but an
Upload that will [expire](commands.md).

## Validating an Upload ID

An Upload ID comes from the browser, so validate it before Claiming:

```php
use Webwizardsusa\Tus\Rules\CompleteUpload;

$request->validate([
    'video' => ['required', new CompleteUpload('videos')],
]);
```

`CompleteUpload` passes only for the ID of an Upload that:

1. exists, belongs to the current user (or session), and is under the given profile. Otherwise: "The video upload
   could not be found. Please upload the file again." Someone else's Upload fails the same way, so the rule doesn't
   confirm that it exists.
2. hasn't Expired. Otherwise: "The video upload expired. Please upload the file again."
3. wasn't Rejected. Otherwise: "The video file is not an accepted type."
4. is Complete. Otherwise: "The video upload has not finished yet."

Leave out the profile (`new CompleteUpload()`) to accept an Upload under any profile. Pass it whenever you can: it
stops an Upload sent under a looser profile from being submitted to a stricter form.

## Claiming

```php
use Webwizardsusa\Tus\Facades\Tus;

$path = Tus::claim($request->input('video'))->store('videos', 's3');
```

`Tus::claim()` takes an Upload ID or an `Upload` model, and returns a `PendingClaim` with the same two methods as
Laravel's `UploadedFile`:

```php
// A random 40-character name with the file's extension, in the given directory
->store('videos');                                    // the default disk
->store('videos', 's3');                              // a disk name
->store('videos', ['disk' => 's3', 'visibility' => 'public']);

// A name of your choosing
->storeAs('videos', 'intro.mp4', 's3');
->storeAs('videos', 'intro.mp4', ['disk' => 's3', 'visibility' => 'public']);
```

Both return the stored path, such as `videos/Qb6r…x2.mp4`. Options other than `disk` are passed to the disk's
`putFileAs()`.

The extension comes from the name the file had on the client, when that's a plain extension. Otherwise it's guessed
from the sniffed content type. The client's file name itself is never used as the stored name.

Claiming copies the file to the target disk (streamed, so large files don't fill memory), deletes the staging file
and deletes the Upload. On a remote disk such as S3, the copy happens inside the request that Claims, so a large file
takes as long as the copy does. Claim from a queued job if that's too slow for a web request: the Upload doesn't need
the request that created it.

## When a Claim fails

`Tus::claim()` and `store()` throw `Webwizardsusa\Tus\Exceptions\UnclaimableUpload` when:

- the ID matches no Upload: "Upload [01jf…] doesn't exist: it was Claimed, cancelled or pruned."
- the Upload isn't Complete: "Upload [01jf…] is uploading, so it can't be Claimed." (or "is rejected")
- it has Expired: "Upload [01jf…] has Expired."
- the disk refused the file: "Upload [01jf…] couldn't be written to the [s3] disk."

The Upload is left as it was in every case, so a failed write can be retried. Validating with `CompleteUpload` first
rules out the first three.

`Tus::claim()` doesn't check who owns the Upload: that's the rule's job, and it lets a queued job Claim an Upload
without a request. Never Claim an ID straight from a request without validating it.

## Claiming several

```php
$validated = $request->validate([
    'attachments' => ['array'],
    'attachments.*' => [new CompleteUpload('documents')],
]);

$paths = collect($validated['attachments'] ?? [])
    ->map(fn (string $id): string => Tus::claim($id)->store('attachments', 's3'))
    ->all();
```

## Reacting to completed Uploads

When an Upload becomes Complete, the package dispatches `Webwizardsusa\Tus\Events\UploadCompleted`, with the
`Upload` as `$event->upload`:

```php
use Illuminate\Support\Facades\Event;
use Webwizardsusa\Tus\Events\UploadCompleted;

Event::listen(function (UploadCompleted $event): void {
    logger()->info('Upload finished', [
        'id' => $event->upload->getKey(),
        'profile' => $event->upload->profile,
        'name' => $event->upload->clientFilename(),
        'type' => $event->upload->mime_type,
    ]);
});
```

It's dispatched in the request that delivered the last chunk, before the response is sent, so keep listeners quick or
queue them. Rejected Uploads don't dispatch it.

## The Upload model

`Webwizardsusa\Tus\Models\Upload` is an ordinary Eloquent model, if you need to look at Uploads yourself:

| Attribute or method | What it gives |
| --- | --- |
| `id` | The ULID. |
| `profile` | The profile's name. |
| `owner` | `user:{id}` or `session:{id}`. |
| `length`, `offset` | Bytes announced and bytes arrived. |
| `metadata` | What the client sent, such as `['filename' => 'intro.mp4', 'filetype' => 'video/mp4']`. |
| `status` | An `UploadStatus` enum: `Uploading`, `Complete` or `Rejected`. |
| `mime_type` | The sniffed type, once the last byte arrives. |
| `rejection_reason` | Why it was Rejected. |
| `expires_at` | When it Expires. |
| `isComplete()`, `isRejected()`, `isExpired()` | Its state. |
| `clientFilename()` | The client's file name, without any directory. |
| `Upload::query()->expired()` | Uploads past their expiry. |

The client's metadata is untrusted: use it for display, never for paths or decisions.
