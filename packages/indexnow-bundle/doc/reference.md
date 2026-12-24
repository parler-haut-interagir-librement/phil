# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\IndexnowBundle\PhilIndexnowBundle` | The bundle: its configuration `phil_indexnow` and its services; `FLUSH_EVENTS`. |
| `Phil\IndexnowBundle\Infrastructure\Http\KeyFileController` | Serves the key file of the host asked, 404 otherwise; the route `phil_indexnow_key_file`. |
| `Phil\IndexnowBundle\Infrastructure\Event\FlushIndexNow` | Submits the queue once a response, a command or a message is done. |

| Service | Class | Public |
|---|---|---|
| `Phil\Indexnow\IndexNow` | The queue of `phil/indexnow`, with the configured sites | yes |
| `Phil\Indexnow\Contract\SubmissionSender` | Alias of `Phil\Indexnow\HttpSubmissionSender` | no |
| `Phil\Indexnow\IndexNowListener` | Queues the page of each `PagePublished` and `PageRetired` | no |
| `Phil\IndexnowBundle\Infrastructure\Http\KeyFileController` | The controller of the key file | yes |
