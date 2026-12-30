# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/wiki-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change. For 0.5, see [Upgrading from 0.4](doc/installation.md#upgrading-from-04).

## From 0.5 to 0.6

### An edit names the content it was made on

`Pages::edit()` requires `baseFingerprint`, which was optional and came last. It now follows `baseRevision`, before
`summary`:

```php
// 0.5
$pages->edit($id, $memberId, $document, $baseRevision, 'Added an example');

// 0.6
$pages->edit($id, $memberId, $document, $baseRevision, $baseFingerprint, 'Added an example');
```

1. When the editor opens, put `Revision::fingerprint()` in a hidden field, next to `Revision::number()`.
2. When the form is submitted, pass both values as they came back. Do not read the fingerprint again at that moment: it
   would be that of a newer text, and the edit would be saved over it.
3. Catch `PageConflict`, as for a newer revision: show the newer text, and let the member edit again.

A call that still passes the summary in fifth place throws `PageConflict` as soon as the content changes: nothing is
overwritten. There is no migration to run.
