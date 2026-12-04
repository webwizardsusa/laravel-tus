---
title: FilePond
weight: 20
description: Give the TusUpload field FilePond's interface, styled like FileUpload, with previews, reordering and checks before sending.
---

```php
TusUpload::make('photos')
    ->profile('photos')
    ->multiple()
    ->reorderable()
    ->filepond();
```

With `->filepond()`, the field uses [FilePond](https://pqina.nl/filepond/), the library behind Filament's
`FileUpload`, instead of the plain list. Files are still sent through TUS: only the interface changes. Everything on
[the TusUpload field](form-field.md) about options, saved state, saving and removing applies unchanged.

## What you get

- **The FileUpload look.** FilePond is rendered inside Filament's FileUpload wrapper, so the panel's own FilePond
  styles apply, in light and dark mode, without a theme.
- **Image previews**, for new images and for stored ones (which are fetched from their URL to draw the preview),
  corrected for EXIF orientation.
- **Drag-and-drop reordering** with `reorderable()`.
- **Checks before sending.** A file over the profile's `maxSize`, or not of one of its `mimes`, is turned away in the
  browser before any bytes go up. The server still checks both, and only the server's sniffed type decides.
- **The form waits for uploads.** While files upload, the field marks the surrounding `<form>` as busy, the way
  `FileUpload` does, so Filament holds back its submit button until they finish. Forms saved through an action
  outside a `<form>` element aren't held back.
- **Rejections in place.** When the server Rejects a file, FilePond shows the server's reason on that file.

## What isn't included

`FileUpload`'s image editor, cropping, resizing, circle cropper, avatar layout and panel layouts aren't available,
nor are its open and download buttons. The FilePond script is a separate file from the plain field's (about 60 KB
gzipped), loaded only by fields that use `->filepond()`.

## Labels

The drop area reads "Drag & drop your files or browse", from `tus::upload.drop`, and the busy message is Filament's
own "Uploading file...". FilePond's other messages (such as "File is too large") are FilePond's English defaults. See
[views and translations](../extending/views-and-translations.md).
