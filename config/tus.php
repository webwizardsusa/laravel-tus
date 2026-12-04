<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | The TUS endpoints are `{prefix}/{profile}` and `{prefix}/{profile}/{upload}`. They need the session (an Upload
    | belongs to the signed-in user, or to the session for guests), so they run in the `web` group by default. The
    | client sends the CSRF token as `X-CSRF-TOKEN`.
    |
    */

    'routes' => [
        'prefix' => 'tus',
        'middleware' => ['web'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Guard
    |--------------------------------------------------------------------------
    |
    | The auth guard whose user owns an Upload. Null uses the default guard.
    |
    */

    'guard' => null,

    /*
    |--------------------------------------------------------------------------
    | Staging
    |--------------------------------------------------------------------------
    |
    | Chunks are appended to a file on this disk until the Upload is Claimed. It must be a local disk: object stores
    | can't append. A Claim moves the file to whichever disk the application chooses.
    |
    */

    'staging' => [
        'disk' => 'local',
        'directory' => 'tus',
    ],

    /*
    |--------------------------------------------------------------------------
    | Expiry
    |--------------------------------------------------------------------------
    |
    | Minutes an Upload lives without activity: each chunk, and completion, starts the clock again. Expired Uploads
    | are removed by `tus:prune`. An Upload Profile can set its own.
    |
    */

    'ttl' => 1440,

    /*
    |--------------------------------------------------------------------------
    | Chunk size
    |--------------------------------------------------------------------------
    |
    | Bytes the browser sends in each PATCH. Keep it under the web server's request body limit.
    |
    */

    'chunk_size' => 5 * 1024 * 1024,

    /*
    |--------------------------------------------------------------------------
    | Table
    |--------------------------------------------------------------------------
    */

    'table' => 'tus_uploads',

];
