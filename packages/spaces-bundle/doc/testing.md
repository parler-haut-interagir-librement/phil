# Testing

## The package's tests

The bundle has no test yet: its code is written further than its tests, and nothing here was run against a real
application. Its first published version will come with them.

## Testing an application

Without a database, keep the choices in memory:

```yaml
# config/packages/phil_spaces.yaml
when@test:
    phil_spaces:
        store: memory
```

Then turn on what the test needs:

```php
self::getContainer()->get(Spaces::class)->enable(new SpaceRef('group', $groupId), 'forum');
```

The memory lives as long as the kernel: a test client that makes several requests calls `disableReboot()` first.

Test your `SpaceKindInterface` above all: a stranger, a member and a manager, each on a space of theirs and on another.
