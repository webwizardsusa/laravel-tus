# Tus

Resumable uploads: large files sent in pieces that survive dropped connections and page reloads, then handed over to
the application.

## Language

**Upload**:
One file being sent, from the moment the browser announces it until the application Claims it or it Expires. It
belongs to whoever started it: a signed-in user, or a guest's session.
_Avoid_: File (for something not yet Claimed), transfer, temporary upload

**Upload Profile**:
A named set of limits, defined by a developer in code, that an Upload is started under: the largest file accepted,
the kinds of content allowed, how long an idle Upload lives, and whether guests may upload.
_Avoid_: Bucket, upload type, endpoint

**Offset**:
How many bytes of an Upload have arrived so far. A resumed Upload continues from its Offset.
_Avoid_: Progress, position

**Complete**:
An Upload whose every byte has arrived and whose content its Upload Profile accepts. Only a Complete Upload can be
Claimed.
_Avoid_: Finished, done

**Rejected**:
An Upload whose every byte arrived but whose content its Upload Profile doesn't accept. Its bytes are discarded and it
can never be Claimed.
_Avoid_: Failed, invalid

**Claim**:
The application taking a Complete Upload: its file moves to its final place and the Upload ends. A Claimed file is
the application's like any other stored file.
_Avoid_: Save, finalize, commit, attach

**Expired**:
An Upload left idle longer than its Upload Profile allows, whether still arriving, Complete but never Claimed, or
Rejected. It can't be resumed or Claimed, and is pruned.
_Avoid_: Stale, abandoned

## Relationships

- An **Upload** is started under exactly one **Upload Profile**.
- An **Upload** ends in exactly one way: it is **Claimed**, cancelled by its owner, or **Expires**.
- Only a **Complete** **Upload** can be **Claimed**; a **Rejected** one only Expires.
