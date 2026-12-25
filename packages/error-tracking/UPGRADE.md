# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/error-tracking` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.1 to 0.2

### Few headers are kept

`RequestSummary` keeps the headers of `RequestSummary::DEFAULT_HEADERS` only. An application that reads another one in
its events, such as `X-Request-Id`, names it in the last argument of the constructor or of
`RequestSummary::anonymized()`. See [Scrubbing](doc/scrubbing.md#the-headers).

### A store has two more methods

A class that implements `ErrorStore` adds `addEvent()` and `saveStatus()`, described in
[Extension points](doc/extension-points.md#errorstore). Code that resolves, ignores or reopens a group calls
`saveStatus()` where it called `save()`.

### What was kept before

The events and groups written by 0.1 are not filtered again: they may hold the tokens and addresses the changelog
names. An application concerned purges them.
