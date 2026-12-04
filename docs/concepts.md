---
title: Concepts
weight: 20
description: The terms these docs use, the life of an Upload, and who an Upload belongs to.
---

The package uses a small, fixed set of words. The docs, the code and the error messages all use them the same way.

## Glossary

**Upload**: One file being sent, from the moment the browser announces it until the application Claims it or it
Expires. It belongs to whoever started it: a signed-in user, or a guest's session. Avoid calling it a "file" before
it's Claimed.

**Upload Profile**: A named set of limits, defined by a developer in code, that an Upload is started under: the
largest file accepted, the kinds of content allowed, how long an idle Upload lives, and whether guests may upload.

**Offset**: How many bytes of an Upload have arrived so far. A resumed Upload continues from its Offset.

**Complete**: An Upload whose every byte has arrived and whose content its Upload Profile accepts. Only a Complete
Upload can be Claimed.

**Rejected**: An Upload whose every byte arrived but whose content its Upload Profile doesn't accept. Its bytes are
discarded and it can never be Claimed.

**Claim**: The application taking a Complete Upload: its file moves to its final place and the Upload ends. A Claimed
file is the application's like any other stored file.

**Expired**: An Upload left idle longer than its Upload Profile allows, whether still arriving, Complete but never
Claimed, or Rejected. It can't be resumed or Claimed, and is pruned.

## The life of an Upload

1. **Created.** The browser announces the file's size and name under an Upload Profile. The size is checked against
   the profile now, before any bytes are sent. An empty staging file is created and the Upload gets an ID (a ULID).
2. **Uploading.** Chunks arrive and are appended to the staging file. Each chunk moves the Offset forward and restarts
   the expiry clock. If the connection drops, the browser asks for the Offset and continues from there.
3. **Complete or Rejected.** When the Offset reaches the size, the file's content type is sniffed from its bytes
   (never taken from the browser) and checked against the profile. A match makes the Upload Complete and dispatches
   `UploadCompleted`. Anything else Rejects it: the staging file is deleted and the browser is told why.
4. **Claimed.** Your code validates the Upload's ID and Claims it. The file moves to its final disk and path, and the
   Upload is deleted.
5. **Or Expired.** An Upload that isn't Claimed (or finished) before it expires is deleted, with its file, by
   `tus:prune`.

The owner can also cancel an Upload at any point: the browser sends a DELETE, and the Upload and its file are removed
at once. Both the Blade component and the Filament field do this when a file is removed before the form is saved.

## Who an Upload belongs to

An Upload belongs to the user who was signed in when it was created, or to the session when nobody was. Only its
owner can resume it, see its Offset, cancel it or pass validation with its ID. To anyone else it doesn't exist: the
endpoints answer 404 and the [`CompleteUpload`](usage/claiming-uploads.md#validating-an-upload-id) rule fails as if
the ID were unknown.

Guests can only upload to profiles that [allow them](usage/upload-profiles.md#guests). A guest's Uploads are tied to
their session, so signing in (which starts a new session) leaves their unfinished Uploads behind to Expire.

## Why Claim is a separate step

A finished Upload isn't moved anywhere on its own, because only your code knows where it belongs: which record, which
disk, which path. The Upload waits in staging until then. This is the same idea as Livewire's temporary uploads: the
form can be abandoned, and the file never lands in your storage.
