# Collectors and targets

## A collector

A `ReferenceCollector` finds what one kind of source links to. The field is where the link is: a property, a path
into a JSON document — `blocks.2.image` —, letters, digits, `_`, `.`, `:`, `-` and brackets.

```php
final readonly class PageReferences implements ReferenceCollector
{
    public function supports(object $source): bool { return $source instanceof Page; }

    public function sourceOf(object $source): ResourceReference { return ResourceReference::of('page', $source->id); }

    public function collect(object $source): iterable
    {
        foreach ($source->blocks as $index => $block) {
            if (isset($block['image'])) {
                yield new Link('blocks.'.$index.'.image', ResourceReference::of('image', $block['image']));
            }
        }
    }
}
```

### Strong or weak

A `Link` has a strength, its third argument. **A strong reference, the default, needs its target**: deleting it is
refused. **A weak one lets it go**: a "see also", a suggestion the page can do without. Its usages are listed like the
others, and `phil:references:check` reports it once its target is gone.

```php
yield new Link('related.0', ResourceReference::of('page', $id), ReferenceStrength::Weak);
```

When a collector yields the same field and target twice, the strong link is kept.

## A target

A `ReferenceTarget` knows one kind of resource others use: whether one still exists, and which reference an object
is. Without one, a kind is never refused a deletion nor checked for broken links.

```php
final readonly class ImageReferences implements ReferenceTarget
{
    public function kind(): string { return 'image'; }

    public function exists(string $id): bool { return null !== $this->images->find($id); }

    public function referenceOf(object $resource): ?ResourceReference
    {
        return $resource instanceof Image ? ResourceReference::of('image', $resource->id) : null;
    }
}
```

With autoconfiguration, the bundle finds both.

## What a flush does

With `track_entities`, `ReferenceTrackingListener` watches the flushes of its connection:

- before the flush, **deleting a target is refused while a source that stays holds a strong reference to it**:
  `StillReferenced`, and the flush is rolled back. A source deleted in the same flush does not count;
- after the flush, a source inserted or updated has its links collected again, a source deleted has them forgotten,
  in the order of the flushes. Only the links that changed are written: a source saved without a change to its
  links costs one read of its usages, and one of its row when it was updated.

**An updated source is collected as the database holds it, not from memory.** Doctrine writes only the fields that
changed: a page opened before a colleague added an image, then saved with a new title, leaves that image in its blocks.
Collected from memory, the page would lose the usage of the image, which could then be deleted. The bundle reads the row
again through an entity manager of its own, without the filters the application enabled; the application's entity is left
as it is. A stale copy that overwrites the blocks themselves does remove the image, and its usage with it: a
`#[ORM\Version]` column is what refuses such a write.

A deleted source's reference is read before the flush, while its identifier is known: Doctrine empties a generated
identifier once the row is deleted. A flush that fails closes its entity manager, and what it would have recorded is
dropped with it; clearing the entity manager, or the container's `kernel.reset` between a worker's messages, drops it
too.

Call `References::assertUnused()` before deleting, to show the person a message rather than a rolled-back flush;
the listener is the safety net. For sources that are not Doctrine entities, call `refresh()` and `forget()`
yourself, `refresh()` with a source read at that moment: it trusts what it is given.
