---
title: Running in production
weight: 60
description: Request size limits, staging storage across servers, the scheduler, and timeouts on large Claims.
---

## Request size limits

Each chunk is one request with a body of [`tus.chunk_size`](../configuration.md#chunksize) bytes (5 MB by default).
Every layer in front of PHP must accept a body that large:

- **nginx**: `client_max_body_size` (1 MB by default).
- **PHP**: `upload_max_filesize` doesn't apply, since chunks are read from the raw request body rather than as form
  uploads. Keep `post_max_size` above the chunk size anyway.
- **Load balancers and CDNs**: many cap request bodies (Cloudflare's free plan at 100 MB, for example).

The file as a whole can be as large as the profile allows; only the chunk must fit.

## Staging storage

Chunks are appended to files on [`tus.staging.disk`](../configuration.md#stagingdisk), which must be a local disk. It
needs room for every Upload in progress or waiting to be Claimed, so size it for your largest files times the
uploads you expect at once, and [prune](commands.md) regularly.

With more than one web server, every server must see the same staging files. Either:

- put the staging directory on shared storage (NFS, EFS and the like) mounted at the same path on every server, or
- make every request for an Upload reach the same server (sticky sessions).

Otherwise a chunk can land on a server that doesn't have the Upload's file.

## The scheduler

Uploads that are never Claimed stay in staging until `tus:prune` runs. Schedule it, and make sure the scheduler runs.
See [Commands](commands.md#scheduling).

## Large Claims

Claiming onto a remote disk copies the whole file inside the request that Claims it. A multi-gigabyte file can take
longer than your web server's or PHP's time limit. For files that large, Claim from a queued job:

```php
use App\Models\Video;
use Webwizardsusa\Tus\Facades\Tus;
use Webwizardsusa\Tus\Rules\CompleteUpload;

$validated = $request->validate(['video' => ['required', new CompleteUpload('videos')]]);
$video = Video::create(['title' => $request->input('title')]);
$uploadId = $validated['video'];

dispatch(function () use ($video, $uploadId): void {
    $video->update(['path' => Tus::claim($uploadId)->store('videos', 's3')]);
});
```

Validate in the request (the rule needs the owner's session), then Claim in the job. Give the profile a
[`ttl`](upload-profiles.md#lifetime) longer than the queue's worst delay.

## Timeouts on slow connections

A chunk must finish within your web server's request timeout. Over a slow connection, lower `tus.chunk_size` so each
request is short. The bundled clients retry a failed chunk a few times (after 0, 1, 3, 5 and 10 seconds) before
reporting an error, and resume from the last Offset the server confirmed.
