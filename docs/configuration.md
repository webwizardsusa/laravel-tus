---
title: Configuration
weight: 40
description: Every key in config/tus.php, with its default and when to change it.
---

Publish the config with `php artisan vendor:publish --tag=tus-config`. The full default file, without its comments:

```php
return [
    'routes' => [
        'prefix' => 'tus',
        'middleware' => ['web'],
    ],

    'guard' => null,

    'staging' => [
        'disk' => 'local',
        'directory' => 'tus',
    ],

    'ttl' => 1440,

    'chunk_size' => 5 * 1024 * 1024,

    'table' => 'tus_uploads',
];
```

Upload Profiles aren't configured here: they're [defined in code](usage/upload-profiles.md).

## `routes.prefix`

Default: `'tus'`

The URL prefix of the endpoints: `/{prefix}/{profile}` and `/{prefix}/{profile}/{upload}`. The routes are named
`tus.options`, `tus.create`, `tus.head`, `tus.patch` and `tus.delete`. See [the protocol](usage/protocol.md).

## `routes.middleware`

Default: `['web']`

The middleware the endpoints run in. They need a session, because an Upload belongs to the signed-in user, or to the
session for guests, so keep `web` (or another group that starts the session and authenticates). The `web` group also
checks the CSRF token: the Blade component and the Filament field send it as `X-CSRF-TOKEN`. A client of your own must
send it too, or you must exclude the routes from CSRF protection.

Add middleware such as `auth` or a rate limiter here to apply it to every Upload Profile.

## `guard`

Default: `null` (the default guard)

The auth guard whose user owns an Upload. Set it when your users sign in through a guard other than the default, such
as a Filament panel with its own `authGuard()`.

## `staging.disk`

Default: `'local'`

The disk chunks are written to until the Upload is Claimed. It **must be a local disk**: chunks are appended to a file,
and object stores can't append. When you run several web servers, it must be storage they all share, or every request
for an Upload must reach the same server. See [Running in production](usage/production.md).

## `staging.directory`

Default: `'tus'`

The directory on the staging disk that holds the staging files, one per Upload, named after its ID. `tus:prune
--orphans` sweeps this directory, so don't put anything else in it.

## `ttl`

Default: `1440` (24 hours)

Minutes an idle Upload lives. Each chunk that arrives restarts the clock, and so does completion, so an Upload that is
still being sent never expires part way. A Complete Upload must be Claimed within this time. An Upload Profile can set
its own with `->ttl()`. `tus:prune --orphans` also uses it as the age a staging file with no Upload must reach before
it's deleted.

## `chunk_size`

Default: `5242880` (5 MB)

Bytes the Blade component and the Filament field send in each request. Larger chunks mean fewer requests but more to
resend when one fails. Keep it under your web server's and PHP's request body limits.

## `table`

Default: `'tus_uploads'`

The table Uploads are stored in. Set it before you run the migration.
