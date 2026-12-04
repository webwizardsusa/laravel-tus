---
title: Installation
weight: 30
description: Install the package, publish its config, migration and browser script, and create the uploads table.
---

## Install the package

```bash
composer require webwizardsusa/laravel-tus
```

The service provider and the `Tus` facade alias are registered through package discovery.

## Publish the config

```bash
php artisan vendor:publish --tag=tus-config
```

This writes `config/tus.php`. See the [configuration reference](configuration.md) for each key.

## Publish and run the migration

The package never runs its migration from the vendor folder. You publish it into your application:

```bash
php artisan vendor:publish --tag=tus-migrations
php artisan migrate
```

> [!IMPORTANT]
> The migration reads the table name from `tus.table` when it runs. If you want a name other than `tus_uploads`, set
> it in `config/tus.php` **before** you migrate, and don't change it afterwards.

It creates one table, `tus_uploads`: the Upload's ULID `id`, its `profile`, its `owner` (`user:{id}` or
`session:{id}`), `length` and `offset` in bytes, the client's `metadata` (JSON), its `status` (`uploading`, `complete`
or `rejected`), the sniffed `mime_type`, a `rejection_reason`, `expires_at`, and timestamps.

## Publish the browser script

The [Blade component](usage/blade-component.md) loads `public/vendor/tus/tus.js`:

```bash
php artisan vendor:publish --tag=tus-assets
```

Publish it again (with `--force`) after updating the package. You can skip this step if you only use the Filament
field.

## With Filament

The `TusUpload` field's scripts and stylesheet are registered with Filament's asset manager. Copy them to `public/`:

```bash
php artisan filament:assets
```

Run it again after updating the package. Most apps already run it from Composer's `post-autoload-dump` script through
`filament:upgrade`.

## Register an Upload Profile

Every Upload is sent under a profile, so you need at least one. Define them in a service provider's `boot()`:

```php
use Webwizardsusa\Tus\Facades\Tus;

public function boot(): void
{
    Tus::profile('documents')->maxSize('100M')->mimes(['application/pdf']);
}
```

See [Upload Profiles](usage/upload-profiles.md).

## Schedule pruning

Uploads that are never Claimed stay in staging until they're pruned. Schedule the command in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('tus:prune --orphans')->hourly();
```

See [Commands](usage/commands.md).

## Check your web server

Each chunk is one request, 5 MB by default. Make sure your web server and PHP accept request bodies at least that
large. See [Running in production](usage/production.md).
