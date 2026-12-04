---
title: The TusUpload field
weight: 10
description: Add TusUpload to a form, choose where Claimed files go, and how its state, validation and saving work.
---

```php
use Webwizardsusa\Tus\Filament\Forms\Components\TusUpload;

TusUpload::make('video')
    ->profile('videos')
    ->disk('s3')
    ->directory('videos')
    ->visibility('public')
    ->required();

TusUpload::make('attachments')
    ->profile('documents')
    ->multiple()
    ->reorderable();
```

## Options

| Method | Default | What it does |
| --- | --- | --- |
| `->profile('videos')` | none, required | The [Upload Profile](../usage/upload-profiles.md) files are sent under. The field's file picker is narrowed to the profile's content types. |
| `->disk('s3')` | `filament.default_filesystem_disk`, else `filesystems.default` | The disk Claimed files are stored on. |
| `->directory('videos')` | the disk's root | The directory Claimed files are stored in. |
| `->visibility('public')` | the disk's default | The visibility Claimed files are stored with. |
| `->multiple()` | off | Accept several files, saved as a list. |
| `->reorderable()` | off | Let the files be put in order (with `multiple()` only). |
| `->filepond()` | off | Use [FilePond](filepond.md) instead of the plain list. |

Every option also takes a closure. The usual field methods (`required()`, `helperText()`, `hidden()`, `disabled()`
and so on) work as on any field.

Without a profile, rendering the field throws a `LogicException`: "The TusUpload field [video] needs an Upload
Profile: call ->profile()."

## What it saves

The same as `FileUpload`: a path for a single file, or a list of paths with `multiple()`. A column that held
`FileUpload` paths can switch to `TusUpload` without a migration. With `multiple()`, cast the column to `array`, as
you would for `FileUpload`.

## How saving works

While the form is open, a file that has finished uploading sits in the field's state as `tus:{Upload ID}`, next to the
paths already stored. When the form is saved:

1. **Validation**: every `tus:` entry must pass [`CompleteUpload`](../usage/claiming-uploads.md#validating-an-upload-id)
   for the field's profile. An Upload that belongs to someone else, has Expired or was Rejected fails with the rule's
   message, and nothing is saved.
2. **Claim**: each `tus:` entry is [Claimed](../usage/claiming-uploads.md) onto the field's disk, directory and
   visibility under a random name, and replaced by its path.
3. **Save**: the paths are saved, in the field's order.

Paths already stored are passed through unchanged, as `FileUpload` does.

> [!WARNING]
> As with `FileUpload`, the field's state is sent by the browser, so a tampered request can submit any string as a
> stored path. If files live in per-user or otherwise restricted places, check submitted paths in your own code before
> trusting them. The field itself only ever links to paths the record already had: anything else is listed by name
> alone, so it can't reveal another file's URL.

## Removing files

Removing a file that was uploaded since the form opened cancels its Upload on the server. Removing a file that was
already stored takes it out of the record when the form is saved, but **leaves it on the disk**, the same as
`FileUpload`. See [what isn't pruned](../usage/commands.md#what-isnt-pruned).

## The plain list

By default the field shows a list of its files under a drop zone ("Choose files"). Files can be dropped on it or
chosen with the file picker. Each file shows its name, a progress bar while it uploads, and the reason when it fails.
Stored files link to their URL: a public URL with `->visibility('public')`, otherwise a temporary URL when the disk
supports them. With `reorderable()`, each file has move-up and move-down buttons.

The plain list doesn't stop the form from being saved while a file is still uploading: a file that hasn't finished
isn't in the state yet, so it's simply not saved. [FilePond](filepond.md) does hold the form back.

## Resuming

The field remembers each file it sends (in `localStorage`). If the page is reloaded part way through an upload,
choosing the same file again continues where it stopped.

## Using it outside a resource

In a custom page or a Livewire component, give the schema a record with `->model($record)` so stored files get links,
and call `$this->form->getState()` to validate, Claim and get the paths:

```php
public function save(): void
{
    $this->document->update($this->form->getState());
}
```
