# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Submit another way, or record the submissions in tests | Alias `Phil\Indexnow\Contract\SubmissionSender` to your own service |
| Queue an address that is not a page of `phil/publishing` | Call `IndexNow::queueUrl()` on the public service `Phil\Indexnow\IndexNow` |
| Submit at another moment | Call `IndexNow::flush()`, which sends at once what the same process queued. A scheduled task is another process: it first gives the pages changed to `queueUrl()` |
| Read the submissions in their own log | Configure the Monolog channel `indexnow` |

The bundle listens to `Phil\Publishing\PagePublished` and `PageRetired`, then flushes on `kernel.terminate`,
`console.terminate` and `Symfony\Component\Messenger\Event\WorkerMessageHandledEvent`, at priority -1024, after the
listeners that may still publish a page.

When the endpoint takes nothing for now, the listener leaves the queue alone for a minute, then twice as long after each
new failure, up to an hour; a success ends the wait. What goes wrong is logged and never fails the command or the
message.
