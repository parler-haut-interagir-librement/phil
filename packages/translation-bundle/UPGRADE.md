# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/translation-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.3 to 0.4

`phil_translation_segment` has a new column, `proposed`, which keeps that nobody accepted a target whose source changed.
Generate the migration with `doctrine:migrations:diff`, and run it before the new version answers requests.

The column is true by default: the stale segments already stored come back as `suggested`, not as translated, when their
source returns to its first text, and a translator accepts them again. A proposal published before the update stays
translated; the rows with `machine` true, `state` `translated` and no `reviewed_by` are the ones to read again first.

## From 0.2 to 0.3

No table changes: there is no migration. `phil/translation-memory` 0.2 is required.

### Review and Still right approve only what was read

The two buttons compare the text in the field, the target and the source shown with what is stored, and answer `409`
when one differs. An application that overrides `@PhilTranslation/translate.html.twig` adds two fields to the form of
each segment, next to `key`; without them, both buttons always answer `409`:

```twig
<input type="hidden" name="shown_source" value="{{ row.shown.source }}">
<input type="hidden" name="shown_target" value="{{ row.shown.target }}">
```

It also shows the text a refusal gives back, in `refused`, as the bundle's template does. A script that posts these two
actions sends the same fields, and `target`. Code that calls `Translations::review()` or `confirm()` has nothing to
change; it passes a `ShownSegment` to get the same check.

### An import can leave conflicts

`Translations::import()` no longer replaces a target changed since the export: the unit is in the `conflicts` of the
`MergeResult`, and the site's version stays. The screen asks which version to keep; an overridden template shows
`report.conflicts` and posts the choices to `urls.resolve`. Code that imports reads `conflicts` and settles them with
`pending()` and `resolve()`, as [Translating documents](doc/translations.md#conflicts) shows.

### Files exported by 0.2

They do not say which target they were made from. Each unit that brings another text than the site's is a conflict, even
where nobody touched the segment. Export again from 0.3 before the translators start, or settle the conflicts once.
