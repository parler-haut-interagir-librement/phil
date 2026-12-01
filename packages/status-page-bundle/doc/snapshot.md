# Snapshot

A snapshot is the static copy of the page at one moment, read where the site cannot take it down with it:

| File | Contents |
|---|---|
| `status.json` | The JSON of [the page](page.md), its addresses under `snapshot.base_url`. |
| `feed.atom` | The Atom feed, its ids and links under `snapshot.base_url`. |
| `index.html` | The page in a document of its own, linking to the two files beside it. |

A publisher writes them in this order, so the HTML that links to the others comes last. The HTML carries no script and
no address of the site; it is marked `noindex`, links the feed and the JSON as alternates, and carries a few rules for
the classes of the kit's recipes — or links `snapshot.stylesheet` instead, an absolute address on another host.

## Targets

| `type` | Publisher | Writes |
|---|---|---|
| `directory` | `DirectoryPublisher` | Into `path`: a mount of another machine, the root of a server that does not run the application, a folder a synchronisation copies away. Each file goes to a temporary file, then is renamed. |
| `flysystem` | `FlysystemPublisher` | Into the Flysystem storage `storage`, under `prefix`, each file with its media type and, when given, `visibility`: an object storage served as a website, a server reached by SFTP. |
| `service` | The application's | Whatever the `SnapshotPublisher` does: a hosting service is an adapter of the application, written against this port. |

The machine the snapshot is read from must not depend on what it describes: another host, another provider, another
network.

## Pushing

```sh
php bin/console phil:status-page:push           # every target
php bin/console phil:status-page:push mirror    # one target
```

The page is put together once and given to each target in the order they were declared. A target that fails does not
stop the others: the failure is logged at the `error` level with its exception, the command prints the short name of
the exception — never its message, which may carry a host or a credential — and exits with 1. An unknown target exits
with 2 before anything is written.

`PushStatusSnapshot` asks a worker to push to one target, or to every target; it carries the target's name only. Its
handler returns the `PushReport` and does not throw for a failed target, so one unreachable target does not hold the
others in a retry loop: the next message pushes again.

With `snapshot.schedule`, the schedule `phil_status_page` sends a `PushStatusSnapshot` at that frequency:

```sh
php bin/console messenger:consume scheduler_phil_status_page
```

A deployment, the end of an incident or a change of the records file may also push at once, by the command or by
dispatching the message.

### The state of the schedule

The bundle prepends `stateful: true` and `process_only_last_missed_run: true` to `scheduler.schedules.phil_status_page`.
The schedule keeps its last run in the pool `cache.scheduler`, built on `cache.app`, so that a worker that restarts
resumes where the last one stopped, and, when the service `lock.factory` exists, it runs under the lock
`scheduler_phil_status_page`, in one worker at a time. After a stop, the pushes missed meanwhile make one: a push sends
the snapshot as it stands, and only the latest one matters to the targets.

The application's own options pass over these ones, for instance:

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_status_page:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, without a `lock_factory`, drops both the state and the lock. `cache.app` keeps its items on the file
system by default, and `lock.factory` takes the store the application gives the Lock component, such as `LOCK_DSN` in
Symfony's recipe: when the workers of the schedule run on several hosts, give them a pool and a lock store they share,
such as Redis or a database, or each host keeps a state and a lock of its own. A lock only keeps two workers from
sending the same run: a message Messenger delivers again after a failure still reaches the handler a second time.
