# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/error-tracking-bundle` to the next, and what an application does about it.
The [changelog](CHANGELOG.md) lists every change.

## From 0.2 to 0.3

### Few headers are kept

An event keeps the headers listed in [Extension points](doc/extension-points.md#the-headers) only. An application that
reads another one names it:

```yaml
phil_error_tracking:
    request_headers: ['X-Request-Id']
```

### Refused accesses are left out

A refused access, a missing login and any exception whose `#[WithHttpStatus]` is below 500 are no longer captured, nor are
the exceptions of client errors the kernel logs. `capture.http.client_errors: true` captures them all.

### A store of the application

A service that replaces `ErrorStore` adds the two methods of `phil/error-tracking` 0.2, `addEvent()` and `saveStatus()`,
and replaces the alias `OpenTransaction` when it does not write on the connection of `storage.connection`. See
[Extension points](doc/extension-points.md#the-store).

### What was kept before

The events and groups written by 0.2 are not filtered again. They may hold the token of an address, the raw address of a
client behind some hosting services, or the token of an access service. An application concerned purges them a day
after 0.3 is deployed:

```sh
bin/console phil:error-tracking:purge --older-than=1
```

The groups of the browsers' errors whose frames held such an address come back once, as new groups.
