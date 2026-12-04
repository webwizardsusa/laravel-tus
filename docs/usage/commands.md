---
title: Commands
weight: 40
description: Prune Expired Uploads and orphaned staging files with tus:prune, and schedule it.
---

## `tus:prune`

Deletes every Upload that has Expired, whatever its state, together with its staging file:

- Uploads that were never finished,
- Complete Uploads nobody Claimed,
- Rejected Uploads (their bytes are already gone; this removes the row kept to tell the browser why).

```bash
php artisan tus:prune
```

```
INFO  Pruned 3 uploads.
```

### `--orphans`

Also deletes staging files that no Upload owns. They're left behind when Upload rows are deleted outside the package,
for example by a `migrate:fresh` or a manual query, since pruning otherwise works from the rows.

```bash
php artisan tus:prune --orphans
```

Only files older than [`tus.ttl`](../configuration.md#ttl) are touched, going by their last-modified time, so a file
whose Upload is being created at that moment is safe. Everything in the [staging
directory](../configuration.md#stagingdirectory) is treated as a staging file, so keep other files out of it.

### `--pretend`

Lists what would be deleted, and deletes nothing:

```bash
php artisan tus:prune --orphans --pretend
```

```
+----------------------------+----------+----------+--------+--------+---------------------+
| Upload                     | Profile  | Status   | Offset | Length | Expired             |
+----------------------------+----------+----------+--------+--------+---------------------+
| 01jf9x0m3ycq6r7a5b2t8kzv4n | videos   | complete | 52428  | 52428  | 2026-12-03 09:14:02 |
+----------------------------+----------+----------+--------+--------+---------------------+
INFO  Would prune 1 upload.

+-----------------------------------+---------------------+
| Staging file                      | Last modified       |
+-----------------------------------+---------------------+
| tus/01jf8a2kq0c5v3m9x7h1r4y6tb    | 2026-12-02 17:40:11 |
+-----------------------------------+---------------------+
INFO  Would delete 1 orphaned file.
```

## Scheduling

Nothing is pruned until the command runs, and the package doesn't schedule it for you. Add it to
`routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('tus:prune --orphans')->hourly();
```

Make sure the scheduler itself runs: a cron entry for `php artisan schedule:run`, or a `php artisan schedule:work`
process.

## What isn't pruned

Files that have been Claimed are your application's, like any stored file. Removing one from a record (in the
Filament field, for example) doesn't delete it from its disk, the same as Filament's `FileUpload`. Delete those
yourself if you need to, for instance in a model's `updated` or `deleted` event.
