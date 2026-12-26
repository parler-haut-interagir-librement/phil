# Testing

## The package's tests

The bundle has no test yet: its code is written further than its tests, and nothing here was run against a real
application. Its first published version will come with them.

## Testing an application

Without a database, keep the ledger in memory:

```yaml
# config/packages/phil_reputation.yaml
when@test:
    phil_reputation:
        store: memory
        cache: { pool: ~ }
```

```php
self::getContainer()->get(Recognitions::class)->recognize('helpful', 'member-2', 'member-1', 'answer:42');
self::assertSame(11, self::getContainer()->get(Standings::class)->of('member-1')->points);
```

The memory lives as long as the kernel: a test client that makes several requests calls `disableReboot()` first. The page of
the serial votes stays empty with this store.

Test your `SubjectDirectoryInterface` above all: a contribution made private or deleted, read by its author, by a moderator
and by someone else.
