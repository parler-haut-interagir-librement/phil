# Extension points

The library declares no service: an application builds `IndexNow` with its sites and a sender, and listens to the
events of `phil/publishing` — see [Installation](installation.md).

## `Contract\SubmissionSender`

Sends one submission to an endpoint. `HttpSubmissionSender` sends it over Symfony's HTTP client contracts.

| Method | Contract |
|---|---|
| `send(Submission $submission): SubmissionResult` | Sends the body of `$submission->toArray()` and tells what the endpoint answered; never throws for an answer or an unreachable endpoint, which are outcomes |

A sender of the application's own sends through a proxy, to several endpoints in turn, or nowhere in a test.

## Choices

| Point | How |
|---|---|
| The endpoint | The second argument of `HttpSubmissionSender`: an `https` address, the shared `https://api.indexnow.org/indexnow` by default, or an engine's own |
| The wait | The third argument of `HttpSubmissionSender`, ten seconds by default |
| The hosts and their keys | The `Site`s given to `IndexNow`; a `Key` with a location for a key file in a folder |
| When the queue is emptied | Whenever the application calls `flush()` — see [Submitting](submitting.md#when-to-flush) |
| The log | Any PSR-3 logger given to `IndexNow` |

## Stability

The package is at `0.x`: the contract of `SubmissionSender` and the fields of `Submission`, `SubmissionResult` and `Outcome` change only with a new minor
version.
