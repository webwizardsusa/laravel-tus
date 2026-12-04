---
title: The TUS protocol
weight: 50
description: The endpoints, the TUS extensions supported, every status code they answer with, and using your own client.
---

The endpoints speak [TUS 1.0.0](https://tus.io/protocols/resumable-upload), so the Blade component and the Filament
field are only two possible clients. Any TUS client, such as [tus-js-client](https://github.com/tus/tus-js-client),
Uppy or a mobile SDK, can upload to them.

## Endpoints

| Method | Path | Route name | Does |
| --- | --- | --- | --- |
| `OPTIONS` | `/tus/{profile}` | `tus.options` | Describes the server. |
| `POST` | `/tus/{profile}` | `tus.create` | Creates an Upload. |
| `HEAD` | `/tus/{profile}/{upload}` | `tus.head` | Reports an Upload's Offset. |
| `PATCH` | `/tus/{profile}/{upload}` | `tus.patch` | Appends a chunk. |
| `DELETE` | `/tus/{profile}/{upload}` | `tus.delete` | Cancels an Upload. |

The prefix is [`tus.routes.prefix`](../configuration.md#routesprefix). Every request except `OPTIONS` must send
`Tus-Resumable: 1.0.0`, and every response carries it.

## Extensions

| Extension | Supported |
| --- | --- |
| `creation` | Yes |
| `termination` | Yes |
| `expiration` | Yes. Responses carry `Upload-Expires`. |
| `checksum` | Yes, `sha1` only. |
| `creation-with-upload` | No: the first chunk comes in its own `PATCH`. |
| `creation-defer-length` | No: the size must be known up front. |
| `concatenation` | No: one file is sent in order, not in parallel parts. |

## Status codes

### `OPTIONS /tus/{profile}`

- **204** with `Tus-Version`, `Tus-Extension`, `Tus-Checksum-Algorithm` and, when the profile has a limit,
  `Tus-Max-Size`.
- **404** when the profile isn't registered.

### `POST /tus/{profile}`

Send `Upload-Length` (bytes) and, optionally, `Upload-Metadata` (`key base64value,key2 base64value2`). The bundled
clients send `filename` and `filetype`.

- **201** with `Location` (the Upload's URL) and `Upload-Expires`.
- **400** when `Upload-Length` is missing or not a whole number, `Upload-Defer-Length` is sent, or `Upload-Metadata`
  is malformed.
- **403** for a guest when the profile doesn't [allow guests](upload-profiles.md#guests), or when the request has
  neither a user nor a session.
- **404** when the profile isn't registered.
- **412** without `Tus-Resumable: 1.0.0` (with `Tus-Version`).
- **413** when `Upload-Length` is over the profile's `maxSize`.

An `Upload-Length` of 0 completes the Upload at once, so it can also answer **422** if an empty file isn't an accepted
type.

### `HEAD /tus/{profile}/{upload}`

- **200** with `Upload-Offset`, `Upload-Length`, `Upload-Metadata`, `Upload-Expires` and `Cache-Control: no-store`.
- **404** when there's no such Upload under this profile, or it belongs to someone else.
- **410** when it has Expired or was Rejected. The body gives the reason.

### `PATCH /tus/{profile}/{upload}`

Send `Content-Type: application/offset+octet-stream`, `Upload-Offset` (the current Offset) and the bytes. Add
`Upload-Checksum: sha1 {base64 digest}` to have the chunk verified.

- **204** with the new `Upload-Offset` and `Upload-Expires`.
- **400** when `Upload-Offset` isn't a whole number, `Upload-Checksum` names another algorithm or is malformed, or
  the body would run past `Upload-Length`. Nothing from the body is kept.
- **404** as for `HEAD`.
- **409** when `Upload-Offset` doesn't match the Upload's (the response carries the real one), or the Upload has
  already finished.
- **410** as for `HEAD`.
- **415** for any other `Content-Type`.
- **422** when this chunk completed the Upload but its content isn't an accepted type. The JSON body has the reason
  as `message`; the Upload is now Rejected.
- **423** while another request is writing to the same Upload.
- **460** when the body doesn't match `Upload-Checksum`. Nothing from the body is kept.

A chunk cut short by a dropped connection keeps the bytes that arrived, so the client resumes from there.

### `DELETE /tus/{profile}/{upload}`

- **204** once the Upload and its file are deleted. Expired and Rejected Uploads can be deleted too.
- **404** as for `HEAD`.

## Using your own client

Point it at the profile's endpoint, send the CSRF token (the routes run in the `web` group), and send cookies so the
session identifies the owner:

```js
import { Upload } from 'tus-js-client'

const upload = new Upload(file, {
    endpoint: '/tus/videos',
    chunkSize: 5 * 1024 * 1024,
    metadata: { filename: file.name, filetype: file.type },
    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    onSuccess() {
        const id = upload.url.split('/').pop()
        // put id in your form, then validate and Claim it on the server
    },
})

upload.start()
```

For a client that isn't a browser on your site (a mobile app, say), run the endpoints in different middleware, such
as `['api', 'auth:sanctum']`, through [`tus.routes.middleware`](../configuration.md#routesmiddleware) and
[`tus.guard`](../configuration.md#guard). Uploads then belong to the token's user.
