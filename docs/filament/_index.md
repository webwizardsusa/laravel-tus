---
title: Filament
weight: 60
---

Filament is optional. When `filament/filament` (version 5) is installed, the package adds the
[`TusUpload` form field](form-field.md): a file field that uploads through TUS and saves what `FileUpload` saves, so
it can take over an existing column. It works in any panel, resource, page or Livewire form, and needs no plugin
registered on the panel.

The field has two looks:

- a plain list of files with progress bars, the default, and
- [FilePond](filepond.md), styled like `FileUpload`, with `->filepond()`.

After installing or updating the package, run `php artisan filament:assets` to copy the field's scripts and
stylesheet to `public/`.
