# Uploads are assembled on a local disk and moved on Claim

Chunks are appended to a file on a local staging disk, and the whole file moves to the application's chosen disk only
when the Upload is Claimed. TUS sends a file as a series of appends, and object stores such as S3 can't append, so
writing straight to the final disk would mean S3 multipart uploads, with their minimum part sizes and their own state,
for every chunk.

## Considered Options

- **Write straight to the target disk with S3 multipart uploads**: no local copy and no move, but it ties chunk sizes
  to S3's 5 MB minimum part size, needs separate handling for every other driver, and leaves the Upload's state split
  between our database and S3.

## Consequences

- The staging disk needs room for every Upload in progress or awaiting Claim. `tus:prune` frees what has Expired.
- With several web servers, the staging disk must be shared storage (or requests for an Upload must reach the same
  server).
- A Claim onto a remote disk copies the whole file once, inside the request that Claims it.
