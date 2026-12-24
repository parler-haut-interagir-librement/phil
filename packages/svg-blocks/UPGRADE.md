# Upgrade

[Français](UPGRADE.fr.md)

What an application does when it moves from one version of `phil/svg-blocks` to the next. The
[changelog](CHANGELOG.md) lists every change.

## From 0.1.4 to 0.1.5

The keys of the drawings start with `v3.`, and a drawing kept with a `v2.` key is no longer trusted: such a key could
stand for markup the author of a document wrote. Nothing is lost, and no data is migrated: a block whose drawing is not
trusted is shown with its own rendering — the formula or the code as text, for instance.

A drawing is made again:

- when its document is saved, through `BlockMarkup::render()`;
- or at once, with a pass over the stored documents: `render($document, withDeferred: true)` on each, saved when
  `Rendered::$changed` is true.

A block whose source holds a NUL character is no longer drawn: remove the character from its text.
