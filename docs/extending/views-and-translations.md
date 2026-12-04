---
title: Views and translations
weight: 10
description: Publish and override the Blade component and field views, and translate the package's strings.
---

## Translations

```bash
php artisan vendor:publish --tag=tus-translations
```

This copies the English strings to `lang/vendor/tus/en/`. Copy the folder to another locale (`lang/vendor/tus/fr/`)
to translate them. There are two files.

`upload.php`, the labels of the Blade component and the Filament field:

| Key | English |
| --- | --- |
| `busy` | Wait for the files to finish uploading before submitting. |
| `remove` | Remove |
| `uploaded` | Uploaded |
| `choose` | Choose files |
| `move_up` | Move up |
| `move_down` | Move down |
| `drop` | Drag & drop your files or `<span class="filepond--label-action">browse</span>` |

`drop` is FilePond's drop label and may hold HTML; keep the `filepond--label-action` span so "browse" stays a link.

`validation.php`, the [`CompleteUpload`](../usage/claiming-uploads.md#validating-an-upload-id) messages, each with
`:attribute`:

| Key | English |
| --- | --- |
| `missing` | The :attribute upload could not be found. Please upload the file again. |
| `expired` | The :attribute upload expired. Please upload the file again. |
| `rejected` | The :attribute file is not an accepted type. |
| `incomplete` | The :attribute upload has not finished yet. |

Messages that come from the server while uploading (such as "The file is larger than this profile accepts.", or a
Rejection's reason) and FilePond's own messages are in English.

## Views

```bash
php artisan vendor:publish --tag=tus-views
```

This copies the views to `resources/views/vendor/tus/`, where your copies take precedence:

- `components/upload.blade.php`: the `<x-tus::upload>` Blade component.
- `filament/tus-upload.blade.php`: the `TusUpload` field, both the plain list and the FilePond wrapper.

The scripts rely on the `data-tus-*` attributes in the component, and on the `x-data` call and `x-ref="input"` in the
field. Keep those when you change the markup, and expect to compare your copies with the package's after updating.

## Styling the field

The plain field ships its own stylesheet, on Filament's colour variables, so it needs no theme. To restyle it,
override its classes (`fi-fo-tus-upload`, `fi-fo-tus-upload-file`, `fi-fo-tus-upload-dropzone` and the others in
the view) in your panel's theme. With `->filepond()` the field uses Filament's own FileUpload styles. The Blade
component ships no styles at all: see [its classes](../usage/blade-component.md#styling).
