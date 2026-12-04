---
title: Upload Profiles
weight: 10
description: Define the named limits Uploads are sent under, for size, content types, lifetime and guest access.
---

Every Upload is sent under an Upload Profile, and the profile's name is part of the endpoint's URL. Profiles are
defined in code, usually in a service provider's `boot()`:

```php
use Webwizardsusa\Tus\Facades\Tus;

public function boot(): void
{
    Tus::profile('videos')
        ->maxSize('4G')
        ->mimes(['video/*'])
        ->ttl(60 * 48);

    Tus::profile('avatars')
        ->maxSize('5M')
        ->mimes(['image/jpeg', 'image/png', 'image/webp'])
        ->allowGuests();
}
```

`Tus::profile()` registers the profile the first time it's called and returns the same one after that, so you can
configure it in one chain or come back to it later. A request to an endpoint for a profile that isn't registered gets
a 404.

Names may only hold letters, digits, dashes and underscores, since they go in URLs. Anything else throws an
`InvalidArgumentException`: "Upload Profile names may only hold letters, digits, dashes and underscores: [my
videos]."

## Size

```php
->maxSize('4G')      // or '500M', '64K', '2048', or 4294967296
->maxSize(null)      // no limit (the default)
```

A size is a number of bytes, or a number with a `K`, `M`, `G` or `T` suffix (powers of 1024, with or without a
trailing `B`, in either case). An unreadable size throws an `InvalidArgumentException`.

The limit is checked when the Upload is created, from the size the browser announces, so an oversized file is turned
away before any bytes are sent (413). The server also refuses any chunk that would run past the announced size, so
the limit can't be dodged by announcing less. The Filament field with `->filepond()` checks it in the browser too.

## Content types

```php
->mimes(['video/*', 'application/pdf'])
->mimes([])          // any type (the default)
```

Exact types and wildcards (`image/*`) are both accepted, in any case.

The type is **sniffed from the finished file's bytes** (with PHP's `fileinfo`), never taken from the browser's
metadata or the file's name. It's checked when the last byte arrives: a file of another type is Rejected, its bytes
are deleted, and the browser gets a 422 with the reason, such as "Files of type [image/png] are not accepted." Because
the type can only be known once the file is complete, a wrong file is still uploaded in full before it's turned away.
The Blade component's `accept` attribute and the Filament field (which sets `accept` from the profile) narrow the file
picker up front, but they're only hints.

## Lifetime

```php
->ttl(60)            // minutes
->ttl(null)          // use config('tus.ttl') (the default)
```

Minutes an idle Upload lives. Each chunk restarts the clock, and so does completion, so this is also how long a
Complete Upload waits to be Claimed. See [`ttl`](../configuration.md#ttl).

## Guests

```php
->allowGuests()
->allowGuests(false) // the default
```

By default only signed-in users can upload; guests get a 403 when they try to create an Upload. With
`allowGuests()`, a guest's Uploads belong to their session. See
[who an Upload belongs to](../concepts.md#who-an-upload-belongs-to).

## Reading profiles

```php
Tus::hasProfile('videos');      // true
Tus::findProfile('videos');     // the UploadProfile, or throws UnknownUploadProfile
Tus::profiles();                // ['videos' => UploadProfile, ...]

$profile = Tus::findProfile('videos');
$profile->getMaxSize();         // 4294967296
$profile->getMimes();           // ['video/*']
$profile->getTtl();             // 2880
$profile->allowsGuests();       // false
$profile->acceptsSize(1024);    // true
$profile->acceptsMimeType('video/mp4'); // true
```

`Tus::findProfile()` throws `Webwizardsusa\Tus\Exceptions\UnknownUploadProfile`: "No Upload Profile is registered as
[videos]."
