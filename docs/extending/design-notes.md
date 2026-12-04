---
title: Design notes
weight: 20
description: Why the TUS server is the package's own, why files are staged locally, and the other decisions that shape it.
---

These notes explain the choices behind the package, so you can tell what it's meant to do when you extend it. The two
hardest to reverse are also recorded as decision records in `docs/adr/`.

## The TUS server is the package's own

The protocol is implemented as an ordinary Laravel controller rather than built on `ankitpokhrel/tus-php`. TUS core
is five verbs and a handful of headers. Owning it keeps routing, middleware, sessions, authentication, events and the
filesystem Laravel's own, so an Upload can belong to a signed-in user, live in your database, and be Claimed onto any
disk. tus-php brings its own Symfony request handling and its own cache for upload state, which would sit beside
Laravel's instead of inside it, and it's barely maintained.

What follows from that: the extensions the package doesn't need (deferred length, concatenation,
creation-with-upload) aren't implemented, and simply aren't advertised. tus-js-client works without them.

## Chunks are staged locally and moved on Claim

TUS sends a file as a series of appends. Object stores such as S3 can't append, so writing straight to the final disk
would mean S3 multipart uploads, with their 5 MB minimum part size and their own state, and separate handling for
every other driver. Instead every Upload is assembled on a local disk and moved, in one copy, when it's Claimed.

What follows from that: staging needs room for every Upload in progress or waiting, several web servers need shared
staging storage, and a Claim onto a remote disk copies the whole file once.

## Upload state lives in the database

An Upload's length, Offset, owner and expiry are a row, not a cache entry or a sidecar file. A cache can evict an
Upload in the middle of sending it; a row can't be lost that way, and it can be queried to prune what has Expired and
to check who owns an ID.

## Nothing is stored until it's Claimed

A finished Upload stays in staging until your code Claims it, the way Livewire keeps temporary uploads. Only your code
knows which record a file belongs to and where it should go, and an abandoned form shouldn't leave files in your
storage. The cost is a step you must remember: validate, then Claim.

## Content types are sniffed, never trusted

The browser announces a file's name and type, but both are whatever the client says. The type a profile checks is
sniffed from the finished file's bytes. The client's file name is kept only for display and for the stored file's
extension, never as the stored name.

## Profiles are code

Upload Profiles are defined in PHP rather than in config files or the database, so their limits sit in version
control next to the forms that use them, and can be computed (from a plan's quota, say) at boot.

## Uploads are invisible to everyone but their owner

Someone else's Upload answers 404, not 403, and fails `CompleteUpload` as "could not be found". A 403 would confirm
that an ID exists. Upload IDs are ULIDs, so they're hard to guess anyway, but nothing should depend on that.

## The Filament field matches FileUpload's state

`TusUpload` saves what `FileUpload` saves, so it can replace `FileUpload` on an existing column without a migration
or a data change, and so code that reads those columns doesn't need to know which field wrote them. For the same
reason, removing a stored file from the field leaves it on the disk, as `FileUpload` does.

## FilePond is the package's own copy

Filament's `FileUpload` script always sends files through Livewire, and the field always loads that script, so
neither can be pointed at TUS. Rather than fork that script (and re-sync it with every Filament release) or patch
Filament's FilePond at runtime (and break silently when its internals change), the package bundles its own FilePond
and uses FilePond's documented `process` hook. It renders inside Filament's FileUpload wrapper, so Filament's styles
apply. The cost is that `FileUpload`'s image editor and cropping aren't included.
