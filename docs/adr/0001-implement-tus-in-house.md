# The TUS server is our own, not tus-php

The TUS 1.0 protocol (core plus the creation, termination, expiration and checksum extensions) is implemented as an
ordinary Laravel controller, rather than built on `ankitpokhrel/tus-php`. The protocol is five verbs and a handful of
headers. Owning it keeps routing, middleware, sessions, authentication, events and the filesystem the Laravel ones,
so an Upload can belong to a signed-in user, live in the database, and be Claimed onto any disk.

## Considered Options

- **tus-php**: a complete server, but barely maintained, built on its own Symfony request and response handling and
  its own cache for upload state, which would sit beside Laravel's instead of inside it.

## Consequences

- Protocol behaviour is ours to keep correct: the feature tests cover each verb's success and refusal cases.
- Extensions we don't implement (deferred length, concatenation, creation-with-upload) are simply not advertised in
  `Tus-Extension`; tus-js-client copes without them.
