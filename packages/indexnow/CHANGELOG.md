# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/indexnow` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- Composer refuses the versions with a known vulnerability through `config.policy`, in place of
  `roave/security-advisories`, which no longer installs on a PHP release behind its security floor.
- `IndexNow`, the service: `queue()` takes a `PagePublished` or a `PageRetired` and queues the page's canonical address
  when it may be indexed, belongs to a declared site and is vouched for by its key; `queueUrl()` queues an address
  without an event; each address is queued once, 100 000 at most.
- `flush()`: one request per host and per 10 000 addresses; what the endpoint could not take for now — 429, any other
  status, no answer — stays queued for the next flush, what it refused is dropped; a flush stops at an endpoint out of
  reach or that asks to wait, and keeps the rest; each request logged with its host,
  its count of addresses, its outcome and its status, nothing of a visitor.
- `keyFile()`: the body of a site's key file when a request asks for it at its host and path.
- `Key`: 8 to 128 letters, digits and hyphens, the file at the root or at a location named after the key, which then
  vouches only for the addresses under its folder; `generate()` gives a key of 32 hexadecimal digits.
- `Site`: a host in lowercase and its key; one key per host.
- `Submission`, the body the protocol names: `host`, `key`, `keyLocation` when the file is not at the root, `urlList`.
- `Outcome`, read from the status codes of the protocol, with `isTaken()` and `isRetryable()`; `SubmissionResult`.
- `Contract\SubmissionSender` and `HttpSubmissionSender`: a POST of the JSON body in UTF-8 to the shared endpoint or
  another `https` one, no redirect, ten seconds at most by default.
- `IndexNowListener`, which queues the page of each event it hears.
- The fuzz target `indexnow-submission` and the benchmark `IndexNowBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
