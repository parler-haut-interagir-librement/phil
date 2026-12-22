# Usages

| Method | What it gives |
|---|---|
| `usagesOf($target)` | Where a resource is used, by source then field, each usage with its `strength` |
| `assertUnused($target, $leaving)` | Nothing, or `StillReferenced` when a strong reference uses it; sources in `$leaving` go away with it |
| `broken()` | The usages, strong or weak, whose target is gone, for the kinds a target knows: each target asked once whether it exists, then the usages of every target gone read at once, by chunks of 500 targets per kind |
| `refresh($source)`, `forget($source)` | What a source links to now, only the changes written; nothing any more |
| `forgetSource($reference)` | Nothing any more, for a source known by its reference |
| `referenceOf($resource)`, `sourceOf($source)` | The reference a target or a collector gives an object |

`StillReferenced` names the first three sources and how many more: *image:hero is still used by page:about
(blocks.1.image), page:home (hero) and 2 more.* Its `usages` holds them all; weak references are not among them.

```bash
bin/console phil:references:check
# page:about (blocks.2.image) → image:gone, gone
# page:about (related.0) → page:old, gone (weak)
```

The command fails while a strong link is broken: run it in a scheduled task, and fix the sources it names. A broken weak
link is listed, marked `(weak)`, and does not fail it: deleting its target was allowed.
