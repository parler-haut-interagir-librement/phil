# Capture

The capture points below are the bundle's interface: an application reports its errors through them, and through
`SafeCapture` for its own calls. They need no SDK and read no third-party format; an application moving from a Sentry
SDK replaces it with them, as [Migrating from sentry-symfony](migrating-from-sentry.md) shows.

## The capture points

| Point | Service | Source | Tags |
|---|---|---|---|
| The exception a request ends in, `kernel.exception` at priority 128 | `ExceptionListener` | `http` | the reduced request |
| A message a worker failed, `WorkerMessageFailedEvent`, with the handler `HandlerFailureEvent` names | `WorkerFailureListener` | `messenger` | `message`, `transport`, `will_retry`, `handler` when known |
| The error a command ends in, `console.error` | `ConsoleErrorListener` | `console` | `command`, `exit_code` |
| A log record of the handler's level and above | `phil_error_tracking.monolog_handler` | `log` | `channel` |
| A browser's report | `BrowserErrorController` | `browser` | the page and the `User-Agent` |
| The application's own call | `SafeCapture::throwable()` or `ErrorTracker` | `manual` by default | its own |

The request listener runs before the kernel logs the exception, so that the event carries the request; the log
record of the same exception that follows is not captured again.

An exception that answers with a status below 500 — a 404, a 403 — is left out unless `capture.http.client_errors` is
true: an HTTP exception, or one whose class, parent or interface carries `#[WithHttpStatus]`, as the refused access and
the missing login of Symfony's Security do. The statuses `framework.exceptions` gives are not read: name those classes in
`ignored_exceptions`. The kernel logs these exceptions at the level `error`; the Monolog handler leaves them out by the
same rule, except when a log processor has already turned them into an array. A failed message
is captured once it will not be retried, unless `capture.messenger.retries` is true; the exception each handler threw
is captured, one event for each handler that failed, rather than Messenger's `HandlerFailedException`, so that it groups
as it would in a request. Messenger's `HandlerFailureEvent` names the handler of each exception, as
`App\Handler\ExportHandler::__invoke`, which the event carries under `handler`; the listener keeps those names weakly,
for the message being handled only, and forgets them at `kernel.reset`. A handler that fails in a request, on a bus
dispatched synchronously, reaches the request's capture instead. The arguments of
a command are never kept.

The Monolog handler captures the exception of the record's `exception` key, or else the record itself, as an event of
type `Log record` whose message is the record's — with its placeholders when no processor replaced them, so that
`Order {id} failed` groups as one. `critical` and above are fatal, `error` is an error, below is a warning.

A processor that runs before the handlers may have replaced the exception by an array of its `class`, `message`,
`file`, `line` and `previous` exception, as the log redaction of `phil/privacy-bundle` does. The handler reads that
array as the chain it describes, each exception with the one frame of its file and line, so that the event keeps its
class and its place and groups by them rather than as a `Log record`. The record of an exception the request listener
already captured is still left out: the class, file and line of each throwable captured are remembered until the
services are reset, and the first array that matches one is taken for it.

## Fatal errors

A fatal error — the time limit or the memory limit reached, a class that cannot be compiled — ends the script without
an exception. Symfony's error handler reads it from `error_get_last()` when the script shuts down and turns it into a
`FatalError`, which reaches the exception handler and then the capture points like any throwable. Since PHP 8.5, with
`fatal_error_backtraces` on — its default —, PHP adds the trace of the calls to the error, and Symfony gives it to the
`FatalError`: the event keeps the frames that led to the error, not only its file and line. An error of the memory
limit carries no trace, PHP having no memory left to build one.

## Arguments in messages

A frame keeps its file, line and function, never the values of its arguments. PHP 8.6 adds `error_include_args`, off by
default: on, PHP writes the arguments of the calls into the messages of its errors, except the parameters marked
`#[\SensitiveParameter]`. A message is captured as it is, so an argument PHP wrote there — an address, a token the
code forgot to mark — reaches the store, where only the scrubber's patterns stand in its way. Keep
`error_include_args` off in production, and mark the parameters that carry secrets `#[\SensitiveParameter]` whatever
its value.

## The guard

`SafeCapture` is the only way into the tracker for the capture points:

- it never throws: a failed capture — the database is down, the chat is unreachable — returns `null`;
- while a capture runs, any other capture is refused: the warning that logs a failed capture reaches the Monolog
  handler, which asks for a capture, which is refused, and the loop never starts;
- the failure is logged once, as a warning that names its class only;
- a throwable already captured is not captured again until the services are reset, at the end of each request of a
  worker (`kernel.reset`); nor is the first exception a log processor turned into an array with its class, file and
  line;
- an exception logged, or captured by the application's own call, while a transaction is open on the connection of the
  store is taken again by the listener that meets it afterwards: a rollback may have removed the first event. When the
  transaction was committed all the same, the group holds two events;
- the classes of `ignored_exceptions` and their subclasses are never captured.

## Your own captures

```php
use Phil\ErrorTracking\CaptureContext;
use Phil\ErrorTrackingBundle\Application\SafeCapture;

public function __construct(private SafeCapture $capture) {}

try {
    $this->exporter->run($order);
} catch (ExportFailed $failure) {
    $this->capture->throwable($failure, new CaptureContext(context: ['order' => $order->id]));
}
```
