---
title: The Blade component
weight: 20
description: Resumable uploads in any form with <x-tus::upload>, its attributes, what it submits, and how to style it.
---

`<x-tus::upload>` is a file input that uploads through TUS as soon as files are chosen. It needs no JavaScript
framework: it loads one ES module, `public/vendor/tus/tus.js`, published with
`php artisan vendor:publish --tag=tus-assets`.

```blade
<form method="POST" action="{{ route('documents.store') }}">
    @csrf

    <label for="contract">Contract</label>
    <x-tus::upload profile="documents" name="contract" id="contract" accept="application/pdf" />

    <label for="attachments">Attachments</label>
    <x-tus::upload profile="documents" name="attachments" id="attachments" multiple />

    <button>Save</button>
</form>
```

## Attributes

| Attribute | Required | What it does |
| --- | --- | --- |
| `profile` | Yes | The [Upload Profile](upload-profiles.md) files are sent under. |
| `name` | Yes | The name of the hidden input(s) that carry Upload IDs to your controller. |
| `multiple` | No | Accept several files. Each becomes its own Upload. |
| `accept` | No | Passed to the file input, to narrow the file picker. Only a hint: the profile's check is what counts. |
| `id` | No | Put on the file input, so a `<label for>` points at it. |

Any other attributes, such as `class`, go on the component's wrapping `<div>`.

## What gets submitted

A chosen file starts uploading straight away, with a progress bar. When it's Complete, the component adds a hidden
input holding its Upload ID:

- `name="contract"` for a single file. Choosing another file replaces it.
- `name="attachments[]"` with `multiple`, one per file.

So your controller receives strings like `01jf9x0m3ycq6r7a5b2t8kzv4n`, not files. Validate them with
[`CompleteUpload`](claiming-uploads.md#validating-an-upload-id) and [Claim](claiming-uploads.md) them:

```php
$validated = $request->validate([
    'contract' => ['required', new CompleteUpload('documents')],
    'attachments' => ['array'],
    'attachments.*' => [new CompleteUpload('documents')],
]);
```

While any file is still uploading, submitting the form is blocked: the component shows "Wait for the files to finish
uploading before submitting." and dispatches a `tus:busy` event (it bubbles) from its wrapper.

Each file has a **Remove** button. Removing a file that is uploading or finished cancels its Upload on the server.

## Resuming

The script remembers each file it sends (by name, type, size and last-modified time, in `localStorage`). If the page
is reloaded part way through, choosing the same file again continues from where it stopped instead of starting over.
Choosing a file that was already sent and is still waiting to be Claimed finishes at once.

## When validation fails

The component doesn't restore files after a redirect back with errors: the hidden inputs are gone, so the visitor
chooses the files again. Their Uploads are still on the server, though, so files that had finished complete at once,
through the resume above.

## Styling

The component ships no CSS. It renders these classes for you to style:

| Class | Element |
| --- | --- |
| `tus-upload` | The wrapper `<div>`. |
| `tus-upload__files` | The `<ul>` of chosen files. |
| `tus-upload__file` | One file's `<li>`. Gets `tus-upload__file--failed` when its upload fails. |
| `tus-upload__name` | The file's name and size. |
| `tus-upload__progress` | A `<progress>` element, 0 to 100. |
| `tus-upload__status` | The percentage, "Uploaded", or the reason it failed. |
| `tus-upload__remove` | The **Remove** button. |
| `tus-upload__busy` | The "wait for the files" message, hidden until needed. |

## Components added later

The script wires up every component on the page when it loads. For components added afterwards (by a modal, Turbo,
htmx or similar), call:

```js
window.TusUploads.init()          // the whole document
window.TusUploads.init(element)   // only inside element
```

Components already wired up are skipped.

## Several components on a page

The `<script>` tag is printed once per page (with `@once`), however many components there are.
