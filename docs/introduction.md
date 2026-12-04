---
title: Introduction
weight: 10
description: What Laravel Tus does, a short example, and what it needs to run.
---

Laravel Tus adds resumable uploads to Laravel over the [TUS protocol](https://tus.io/protocols/resumable-upload).
The browser sends a file in chunks, so it can be far larger than PHP's `upload_max_filesize` and `post_max_size`, and
an upload that is interrupted (a dropped connection, a closed laptop, a reloaded page) picks up where it stopped.

A file being sent is an **Upload**. When every byte has arrived and its content passes its **Upload Profile**'s check,
it is **Complete** and waits for your code to **Claim** it. Claiming moves the file to whichever disk and path you
choose, S3 included, and ends the Upload. Uploads nobody Claims **Expire** and are pruned.

You can use it three ways:

- **Any form, without Filament**: the `<x-tus::upload>` Blade component uploads files as they're chosen and puts each
  finished Upload's ID in a hidden input. Your controller validates the ID and Claims it.
- **Filament**: the `TusUpload` form field saves what `FileUpload` saves (a path, or a list of paths), Claiming new
  files when the form is saved. Add `->filepond()` for FilePond's interface, styled like `FileUpload`.
- **Your own client**: the endpoints speak standard TUS 1.0, so any TUS client can use them.

## A short example

Define an Upload Profile in a service provider's `boot()`:

```php
use Webwizardsusa\Tus\Facades\Tus;

Tus::profile('videos')->maxSize('4G')->mimes(['video/*']);
```

Put the component in a form:

```blade
<form method="POST" action="{{ route('videos.store') }}">
    @csrf
    <x-tus::upload profile="videos" name="video" accept="video/*" />
    <button>Save</button>
</form>
```

Validate and Claim in the controller:

```php
use Webwizardsusa\Tus\Facades\Tus;
use Webwizardsusa\Tus\Rules\CompleteUpload;

$request->validate(['video' => ['required', new CompleteUpload('videos')]]);

$path = Tus::claim($request->input('video'))->store('videos', 's3');
```

Or, in a Filament form:

```php
use Webwizardsusa\Tus\Filament\Forms\Components\TusUpload;

TusUpload::make('video')->profile('videos')->disk('s3')->directory('videos');
```

## Requirements

- PHP 8.3 or later, with the `fileinfo` extension
- Laravel 12 or 13
- A local disk for staging (chunks are assembled there before being Claimed)
- Optional: Filament 5, for the `TusUpload` field

## What isn't included

Direct-to-S3 multipart uploads, parallel uploads of one file (the TUS concatenation extension), deferred lengths,
image editing or cropping, and deleting stored files when they're removed from a record.

## Where to go next

- [Concepts](concepts.md) explains the words the package uses and an Upload's life.
- [Installation](installation.md) gets it running.
- [Upload Profiles](usage/upload-profiles.md), [the Blade component](usage/blade-component.md) and
  [Claiming Uploads](usage/claiming-uploads.md) cover daily use.
- [Filament](filament/_index.md) covers the form field.
