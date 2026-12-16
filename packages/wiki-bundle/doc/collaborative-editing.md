# Collaborative editing

With `phil/edit-lock-bundle`, several members edit one page at once, one writer per block. Enable the block store
of the wiki and give it to the edit-lock bundle:

```yaml
# config/packages/phil_wiki.yaml
phil_wiki:
    edit_lock:
        enabled: true

# config/packages/phil_edit_lock.yaml
phil_edit_lock:
    block_store: Phil\WikiBundle\Integration\EditLock\WikiBlockStore
```

The resource of a page is the prefix and its identifier, which `WikiBlockStore::resource()` gives to the page's
controller:

```php
$collaboration = ClientConfig::for($blockStore->resource($page->id()), $holder);
```

Each block a writer saves under a lease is written into the page as an autosave: in place of its copy, wherever it is
nested; after the block named, in whichever list holds it; or first at the top. A block removed leaves the list that
held it. Within `coalesce_seconds`, a writer's saves amend that writer's latest revision. The writer is the holder of
the lease, whose identifier is a member; the policy decides whether that member edits the page.

A block that holds blocks — a toggle, columns — is saved and removed with them: `WikiBlockStore::descendants()` gives
`phil/edit-lock-bundle` the blocks nested in it in the latest revision, and a save or a removal is refused while
another writer holds one of them.

A new block put first in a nested list is refused: the editor saves it after a sibling, or saves the block that holds
the list.

Any other resource goes to the store named by `edit_lock.next`, when one is named. With the Doctrine store of the
leases, keep the tables of the wiki on the same connection, so that each write is part of the transaction of the claim
that checked the lease.
