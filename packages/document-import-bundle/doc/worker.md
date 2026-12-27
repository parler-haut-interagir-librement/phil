# Imports on a worker

A large archive or PDF is read in memory and its images stored one by one: importing a book is work for a Messenger
worker rather than a request. With `async` enabled, `DocumentImportQueue` takes the file in the request and the
worker imports it.

```yaml
# config/packages/phil_document_import.yaml
phil_document_import:
    async:
        transport: async                                  # ImportDocument routed to this transport
        directory: '%kernel.project_dir%/var/document-imports'
```

```php
use Phil\DocumentImport\Exception\DocumentImportException;
use Phil\DocumentImportBundle\Application\DocumentImportQueue;

#[Route('/manuscripts/import', methods: ['POST'])]
public function import(Request $request, DocumentImportQueue $queue): Response
{
    $file = $request->files->get('manuscript');

    try {
        $claim = $queue->submit((string) file_get_contents($file->getPathname()), filename: $file->getClientOriginalName());
    } catch (DocumentImportException $exception) {
        return $this->render('manuscripts/refused.html.twig', ['reason' => $exception->getMessage()], new Response(status: 422));
    }

    $manuscript->awaitImport($claim);

    return $this->redirectToRoute('manuscript_show', ['id' => $manuscript->id()]);
}
```

## The path of a file

1. `submit()` refuses at once what `DocumentImports` would refuse without reading the file: bytes larger than
   `limits.total_bytes`, a format outside `formats.import`, a format it cannot detect. It throws `LimitExceeded` or
   `UnsupportedFormat`.
2. The file, its name and its format go to `PendingImports`, which gives back a claim.
3. `ImportDocument` is dispatched with the claim and nothing else: no byte of the file, no file name, nothing about
   the person who sent it. A transport, its logs and its failure queue see an identifier only.
4. On the worker, `ImportDocumentHandler` takes the file back by its claim and imports it with `DocumentImports`: the
   screening first — the antivirus, when `phil/upload-scan-bundle` is registered —, then the reader.
5. A document imported dispatches `DocumentImported` with the claim in `$claim`. A file the library refuses — not
   what its format says, larger than the limits once decoded, refused by the antivirus — dispatches
   `DocumentImportFailed` with the claim and the exception in `$reason`. In both cases the claim is released.
6. Any other error — the media store unreachable, a listener that fails — leaves the claim in place, and Messenger
   tries the message again.

A claim already released, by a message handled twice, is left alone.

```php
use Phil\DocumentImportBundle\Domain\Event\DocumentImported;
use Phil\DocumentImportBundle\Domain\Event\DocumentImportFailed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class ManuscriptImports
{
    #[AsEventListener]
    public function imported(DocumentImported $event): void
    {
        if (null === $event->claim) {
            return; // an import of the request, not of the worker
        }

        $manuscript = $this->manuscripts->awaitingImport($event->claim);
        $manuscript->replaceText(new Ujo()->encode($event->imported->document), $event->imported->report->toArray());
    }

    #[AsEventListener]
    public function failed(DocumentImportFailed $event): void
    {
        $this->manuscripts->awaitingImport($event->claim)->importRefused($event->reason->getMessage());
    }
}
```

## Where the files wait

The default store, `FilesystemPendingImports`, writes each file in `async.directory`: its bytes in
`<claim>.document`, its name and format in `<claim>.json`, readable by their owner only, in a directory it creates
with the same permissions. A claim is 32 random hexadecimal digits; any other claim names no file, so a claim read
from a message never reaches outside the directory. Choose a directory the web server does not serve and the worker
can read: on several machines, a shared volume, or a store of the application's own.

The directory must be open to its owner only, mode 0700: one that grants any permission to its group or to other
accounts is refused with a `RuntimeException` before a byte is written. Each file is created with mode 0600 under a
temporary name, written, then renamed: no other account can open it while it is written, and a file that cannot be
written leaves nothing behind. The name and format are encoded before the bytes are written, so a name that is not
UTF-8 is refused with a `JsonException` and leaves no file either.

A store of the application's own implements `Phil\DocumentImportBundle\Application\Contract\PendingImports` —
`keep()`, `take()`, `release()` — and is named in `async.store`: object storage, a database table. Its claims are 1
to 255 letters, digits, `.`, `_` or `-`, the shape `ImportDocument` accepts.

A file whose message is lost stays in the store: a scheduled task of the application removes the files older than the
longest import it waits for.

## Routing

`async.transport` routes `ImportDocument` to a Messenger transport, before the application's own routing, which wins
when it names the message too. Without it, the application routes the message, or Messenger handles it at once in
the request.

## Running the worker

An import may take seconds or minutes. Route `ImportDocument` to a transport of its own, and consume it with workers
of its own, so that a long import never holds back the messages a user is waiting for, such as an email:

```yaml
# config/packages/phil_document_import.yaml
phil_document_import:
    async:
        transport: document_import
```

```sh
php bin/console messenger:consume document_import --time-limit=3600
```

A worker checks `--time-limit` between messages and never stops an import under way: set it longer than the slowest
import, so that a worker does not restart after nearly every message, and give the process manager a stop timeout
longer than that import.

To import more at once, run several workers on the transport, or one worker with
`messenger:consume --concurrency=N`. Imports are the handlers `--concurrency` suits: they wait on the antivirus, the
disk and the media library. Since Symfony 8.2.0
([symfony/symfony#68459](https://github.com/symfony/symfony/pull/68459)), the parent process no longer flushes a child
that is inside a handler, so a long import no longer holds the parent and the other children until it ends; only a
worker that stops flushes every child, and waits for the one importing.

`--concurrency=N` makes the worker a parent that fetches the messages and hands each to one of at most N child
processes, each of which boots the whole application and opens its own connections: count up to N times the database
connections of one worker. The parent groups the messages by bus, transport and class, and runs the first message of
each group alone, to find out whether its handler works in batches; `ImportDocumentHandler` does not, so its messages
are then spread over every child. What was learned lives in the parent's memory, and every restart learns it again,
the first import alone. So:

- **Imports on a transport of their own.** A message that waits behind the first import after a restart, or behind a
  busy pool, waits for nothing it needs.
- **A second `messenger:consume` for what is urgent.** Its own transport, its own worker, without `--concurrency` when
  its handlers are short: the parent of a pool becomes the bottleneck for short messages.
- **`--time-limit` from the slowest import**, as above: the first import after each restart, alone, then stays a small
  share of the time.
- **`--memory-limit` for leaks.** A child that grows past it is stopped and replaced without learning the groups
  again; the parent checks the same limit against its own memory and, past it, stops the whole worker, which learns
  every group again when the process manager starts it.

## FrankenPHP's worker mode

An application that takes the files in requests served by FrankenPHP in worker mode, which keeps the kernel from one
request to the next, runs FrankenPHP 1.14.3 or later, a security release. Its notes list six flaws of FrankenPHP, three
medium and three low. One is in worker mode: on a file system that ignores case, a request for `/Index.php` ran the
worker script outside worker mode, without the `env` of its `worker` block. Two have no fix in the code and are avoided
by the installation: a document root on a FAT file system (GHSA-qvv6-x7vg-cj95), and the directory an embedded
application is extracted to, on a shared machine (GHSA-232x-8crf-5xq4). Release 1.14.2 fixed three others in worker
mode: the session ID of a request in the `SID` constant, the body read from `php://input` or the code run after the
handler could outlast the request. Two earlier flaws depend on the configuration. A `match` rule that sends requests to
a worker, in an application that routes on `PATH_INFO`, is open to GHSA-hg2f-3j3f-v3r3: declare the worker by its
`file`, without a `match` rule. A `root` of `php_server` built from a value of the client, such as `{query.tenant}`, is
open to GHSA-h69m-723r-5w86 and GHSA-629j-9g2w-m748: give `root` a fixed directory. A third, in `getenv()`, needs
OPcache's JIT, which is off by default (GHSA-2v8j-j26h-cpx5).

A worker never seeds `mt_rand()`, `rand()` or `shuffle()` again between requests: a value an outsider must not guess is
drawn with `random_int()` or `Random\Randomizer`. The bundle draws none of its values with those functions.
