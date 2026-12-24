# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `IndexNow` | The service: `queue()`, `queueUrl()`, `pending()`, `flush()`, `keyFile()`; one queue for every site, 100 000 addresses at most. |
| `IndexNowListener` | Queues the page of each `PagePublished` and `PageRetired`. |
| `Key` | A key of 8 to 128 letters, digits and hyphens, and maybe the address of its file; `generate()`, `filePath()`, `covers()`. |
| `Site` | A host in lowercase and its key. |
| `Submission` | One request: a site and 1 to 10 000 addresses, each once; `toArray()` gives the body the protocol names. |
| `SubmissionResult` | What became of a request: host, count of addresses, outcome, status code. |
| `Outcome` | The answer read from a status code; `fromStatus()`, `isTaken()`, `isRetryable()`. |
| `Contract\SubmissionSender` | Sends a submission to an endpoint. |
| `HttpSubmissionSender` | Sends it over Symfony's HTTP client contracts, to the shared endpoint by default. |
| `Exception\IndexNowExceptionInterface` | Every exception of the package. |
| `Exception\InvalidIndexNow` | A key, a site, a list of addresses or an endpoint refused. |
