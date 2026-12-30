<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\FormsAutosaveBundle\Application\Contract\DraftStore;
use Phil\FormsAutosaveBundle\Application\DraftCopy;
use Phil\FormsAutosaveBundle\Application\DraftKeys;
use Phil\FormsAutosaveBundle\Application\Drafts;
use Phil\FormsAutosaveBundle\Application\Exception\DraftTooLarge;
use Phil\FormsAutosaveBundle\Application\Exception\RevisionConflict;
use Phil\FormsAutosaveBundle\Application\PlainSealer;
use Phil\FormsAutosaveBundle\Domain\Model\Draft;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftContent;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use Phil\FormsAutosaveBundle\Infrastructure\Memory\InMemoryDraftStore;
use Phil\FormsAutosaveBundle\Tests\Unit\Fixture\ContextSealer;
use Phil\FormsAutosaveBundle\Tests\Unit\Fixture\RacingStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Drafts::class)]
#[CoversClass(DraftCopy::class)]
#[CoversClass(RevisionConflict::class)]
#[CoversClass(DraftTooLarge::class)]
#[CoversClass(PlainSealer::class)]
final class DraftsTest extends TestCase
{
    private MockClock $clock;

    private DraftKeys $keys;

    private DraftKey $key;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-08 15:00:00 UTC');
        $this->keys = new DraftKeys('secret');
        $this->key = DraftKey::of('abcdefghijklmnop');
    }

    public function testTheDefaultsAreAWeekAndSixtyFourKibibytes(): void
    {
        self::assertSame(604800, Drafts::SECONDS);
        self::assertSame(65536, Drafts::MAX_BYTES);

        $store = new InMemoryDraftStore();
        $first = new Drafts($store, new PlainSealer(), $this->keys, $this->clock)->save('ada', $this->key, null, DraftContent::of('v', ['a' => [str_repeat('x', 65000)]]));
        $draft = $store->find($this->keys->owner('ada'), $this->key);
        self::assertNotNull($draft);
        self::assertSame('2026-11-15 15:00:00', $draft->expiresAt()->format('Y-m-d H:i:s'));

        $this->expectException(DraftTooLarge::class);
        new Drafts($store, new PlainSealer(), $this->keys, $this->clock)->save('ada', $this->key, $first, DraftContent::of('v', ['a' => [str_repeat('x', 65536)]]));
    }

    public function testADraftIsSavedSealedUnderItsOwnersHashAndReadBack(): void
    {
        $store = new InMemoryDraftStore();
        $drafts = new Drafts($store, new ContextSealer(), $this->keys, $this->clock, 60);

        self::assertNull($drafts->read('ada', $this->key));
        $revision = $drafts->save('ada', $this->key, null, DraftContent::of('v1', ['title' => ['Hello']]));

        $owner = $this->keys->owner('ada');
        $stored = $store->find($owner, $this->key);
        self::assertNotNull($stored);
        self::assertSame('phil_form_draft:'.$owner.':abcdefghijklmnop|{"version":"v1","fields":{"title":["Hello"]}}', $stored->payload());
        self::assertSame('2026-11-08 15:01:00', $stored->expiresAt()->format('Y-m-d H:i:s'));

        $copy = $drafts->read('ada', $this->key);
        self::assertNotNull($copy);
        self::assertSame($revision, $copy->revision);
        self::assertSame('2026-11-08 15:00:00', $copy->savedAt->format('Y-m-d H:i:s'));
        self::assertSame('v1', $copy->content->version);
        self::assertSame(['title' => ['Hello']], $copy->content->fields);
        self::assertNull($drafts->read('bob', $this->key), 'another user has their own drafts');
    }

    public function testEachSaveNamesTheRevisionItReplaces(): void
    {
        $drafts = new Drafts(new InMemoryDraftStore(), new PlainSealer(), $this->keys, $this->clock, 60);
        $first = $drafts->save('ada', $this->key, null, DraftContent::of('v', ['a' => ['1']]));

        $this->clock->sleep(30);

        self::assertSame($first + 1, $drafts->save('ada', $this->key, $first, DraftContent::of('v', ['a' => ['2']])));
        self::assertSame($first + 2, $drafts->save('ada', $this->key, $first + 1, DraftContent::of('v', ['a' => ['3']])));
        $copy = $drafts->read('ada', $this->key);
        self::assertNotNull($copy);
        self::assertSame(['a' => ['3']], $copy->content->fields);
        self::assertSame('2026-11-08 15:00:30', $copy->savedAt->format('Y-m-d H:i:s'));

        foreach ([null, $first + 1, $first + 3] as $stale) {
            try {
                $drafts->save('ada', $this->key, $stale, DraftContent::of('v', ['a' => ['x']]));
                self::fail('a save of another revision is refused');
            } catch (RevisionConflict $conflict) {
                self::assertSame($first + 2, $conflict->current);
                self::assertSame(\sprintf('The draft is at revision %d.', $first + 2), $conflict->getMessage());
            }
        }
    }

    public function testAnExpiredDraftCountsAsNone(): void
    {
        $store = new RacingStore();
        $drafts = new Drafts($store, new PlainSealer(), $this->keys, $this->clock, 60);
        $drafts->save('ada', $this->key, null, DraftContent::of('v', ['a' => ['1']]));

        $this->clock->sleep(59);
        self::assertNotNull($drafts->read('ada', $this->key));
        $this->clock->sleep(1);

        self::assertNull($drafts->read('ada', $this->key));
        self::assertSame([], $store->deleted, 'reading leaves an expired draft to the purge');
        $drafts->save('ada', $this->key, 7, DraftContent::of('v', ['a' => ['2']]));
        self::assertSame(['a' => ['2']], $drafts->read('ada', $this->key)?->content->fields);
        self::assertSame(['abcdefghijklmnop'], $store->deleted);
        $drafts->save('bob', $this->key, null, DraftContent::of('v', []));
        self::assertSame(['abcdefghijklmnop'], $store->deleted, 'nothing to delete before a first save');
    }

    public function testADraftThatNoLongerOpensIsDeleted(): void
    {
        $store = new InMemoryDraftStore();
        $owner = $this->keys->owner('ada');
        $drafts = new Drafts($store, new ContextSealer(), $this->keys, $this->clock, 60);

        foreach (['moved|{"version":"v","fields":{}}', 'phil_form_draft:'.$owner.':abcdefghijklmnop|not json'] as $payload) {
            $store->insert($this->draft($owner, $this->key, $payload, $this->clock->now(), 60));

            self::assertNull($drafts->read('ada', $this->key));
            self::assertNull($store->find($owner, $this->key));
        }
    }

    public function testASaveThatLosesARaceIsAConflict(): void
    {
        $owner = $this->keys->owner('ada');
        $other = function (InMemoryDraftStore $store) use ($owner): void {
            $store->insert($this->draft($owner, $this->key, '{}', $this->clock->now(), 60)->next('{}', $this->clock->now(), 60)->next('{}', $this->clock->now(), 60));
        };
        $drafts = new Drafts(new RacingStore($other), new PlainSealer(), $this->keys, $this->clock, 60);

        try {
            $drafts->save('ada', $this->key, null, DraftContent::of('v', []));
            self::fail('a first save that meets another is refused');
        } catch (RevisionConflict $revisionConflict) {
            self::assertSame(3, $revisionConflict->current);
        }

        $replaced = new RacingStore(function (InMemoryDraftStore $store) use ($owner): void {
            $read = $store->find($owner, $this->key);
            self::assertNotNull($read);
            $store->replace($read, $read->next('{}', $this->clock->now(), 60));
        });
        $racing = new Drafts($replaced, new PlainSealer(), $this->keys, $this->clock, 60);
        $replaced->inner->insert($this->draft($owner, $this->key, '{}', $this->clock->now(), 60));

        try {
            $racing->save('ada', $this->key, 1, DraftContent::of('v', []));
            self::fail('a replacement that meets another is refused');
        } catch (RevisionConflict $revisionConflict) {
            self::assertSame(2, $revisionConflict->current);
        }

        $gone = new RacingStore(static fn (InMemoryDraftStore $store) => $store->delete($owner, DraftKey::of('abcdefghijklmnop')));
        $gone->inner->insert($this->draft($owner, $this->key, '{}', $this->clock->now(), 60));

        try {
            new Drafts($gone, new PlainSealer(), $this->keys, $this->clock, 60)->save('ada', $this->key, 1, DraftContent::of('v', []));
            self::fail('a replacement of a draft deleted meanwhile is refused');
        } catch (RevisionConflict $revisionConflict) {
            self::assertNull($revisionConflict->current);
            self::assertSame('The draft changed while it was saved.', $revisionConflict->getMessage());
        }
    }

    public function testAnExpiredDraftReplacedMeanwhileIsNotDeletedByAnotherSave(): void
    {
        $owner = $this->keys->owner('ada');
        $other = $this->draft($owner, $this->key, '{"version":"v","fields":{"a":["other"]}}', $this->clock->now()->modify('+60 seconds'), 60);
        $store = new RacingStore(static function (InMemoryDraftStore $store) use ($owner, $other): void {
            $store->delete($owner, $other->key());
            $store->insert($other);
        });
        $store->inner->insert($this->draft($owner, $this->key, '{}', $this->clock->now(), 60));

        $this->clock->sleep(60);

        try {
            new Drafts($store, new PlainSealer(), $this->keys, $this->clock, 60)->save('ada', $this->key, null, DraftContent::of('v', ['a' => ['mine']]));
            self::fail('a save that meets another one on an expired draft is refused');
        } catch (RevisionConflict $revisionConflict) {
            self::assertSame(1, $revisionConflict->current);
        }

        self::assertSame($other, $store->inner->find($owner, $this->key), 'the save of the other request is kept');
    }

    public function testADraftSavedWhileAnUnopenableOneIsReadIsKept(): void
    {
        $owner = $this->keys->owner('ada');
        $broken = $this->draft($owner, $this->key, 'moved|{"version":"v","fields":{}}', $this->clock->now(), 60);
        $saved = $broken->next('phil_form_draft:'.$owner.':abcdefghijklmnop|{"version":"v","fields":{}}', $this->clock->now(), 60);
        $store = new RacingStore(static function (InMemoryDraftStore $store) use ($broken, $saved): void {
            $store->replace($broken, $saved);
        });
        $store->inner->insert($broken);

        $drafts = new Drafts($store, new ContextSealer(), $this->keys, $this->clock, 60);

        self::assertNull($drafts->read('ada', $this->key));
        self::assertSame($saved, $store->inner->find($owner, $this->key), 'the revision saved meanwhile is kept');
        self::assertNotNull($drafts->read('ada', $this->key));
    }

    public function testAFirstSaveRefusedByAStoreThatThenHasNothingIsAConflictWithoutRevision(): void
    {
        $store = new class implements DraftStore {
            public function find(string $owner, DraftKey $key): ?Draft
            {
                return null;
            }

            public function insert(Draft $draft): bool
            {
                return false;
            }

            public function replace(Draft $read, Draft $next): bool
            {
                return false;
            }

            public function remove(Draft $read): void
            {
            }

            public function delete(string $owner, DraftKey $key): void
            {
            }

            public function ofOwner(string $owner): array
            {
                return [];
            }

            public function deleteOwner(string $owner): int
            {
                return 0;
            }

            public function purge(DateTimeImmutable $now): int
            {
                return 0;
            }
        };

        try {
            new Drafts($store, new PlainSealer(), $this->keys, $this->clock, 60)->save('ada', $this->key, null, DraftContent::of('v', []));
            self::fail('a first save the store refuses is a conflict');
        } catch (RevisionConflict $revisionConflict) {
            self::assertNull($revisionConflict->current);
        }
    }

    public function testTheSizeIsThatOfTheEncodedContent(): void
    {
        $content = DraftContent::of('v', ['a' => ['x']]);
        $bytes = \strlen($content->toJson());
        $drafts = new Drafts(new InMemoryDraftStore(), new PlainSealer(), $this->keys, $this->clock, 60, $bytes);
        $drafts->save('ada', $this->key, null, $content);
        self::assertNotNull($drafts->read('ada', $this->key));

        $this->expectException(DraftTooLarge::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A draft is at most %d bytes.', $bytes - 1));

        new Drafts(new InMemoryDraftStore(), new PlainSealer(), $this->keys, $this->clock, 60, $bytes - 1)->save('ada', $this->key, null, $content);
    }

    public function testDiscardingAndPurging(): void
    {
        $store = new InMemoryDraftStore();
        $drafts = new Drafts($store, new PlainSealer(), $this->keys, $this->clock, 60);
        $other = DraftKey::of('qrstuvwxyzabcdef');
        $drafts->save('ada', $this->key, null, DraftContent::of('v', []));
        $drafts->save('ada', $other, null, DraftContent::of('v', []));
        $drafts->discard('ada', $this->key);

        self::assertNull($drafts->read('ada', $this->key));
        self::assertNotNull($drafts->read('ada', $other));
        self::assertSame(0, $drafts->purge());
        $this->clock->sleep(60);
        self::assertSame(1, $drafts->purge());
    }

    public function testOnlyTheRevisionSentWithAFormIsDiscarded(): void
    {
        $owner = $this->keys->owner('ada');
        $store = new RacingStore(function (InMemoryDraftStore $store) use ($owner): void {
            $read = $store->find($owner, $this->key);
            self::assertNotNull($read);
            $store->replace($read, $read->next('{"version":"v","fields":{}}', $this->clock->now(), 60));
        });
        $store->inner->insert($this->draft($owner, $this->key, '{"version":"v","fields":{}}', $this->clock->now(), 60));

        $drafts = new Drafts($store, new PlainSealer(), $this->keys, $this->clock, 60);

        $drafts->discardSent('bob', $this->key, 1);
        $drafts->discardSent('ada', $this->key, 2);
        self::assertSame([], $store->deleted);

        $drafts->discardSent('ada', $this->key, 1);
        self::assertSame(2, $drafts->read('ada', $this->key)?->revision, 'a revision saved meanwhile stays');

        $drafts->discardSent('ada', $this->key, 2);
        self::assertNull($drafts->read('ada', $this->key));
    }

    public function testThePlainSealerKeepsTheContentAsItIs(): void
    {
        $sealer = new PlainSealer();

        self::assertSame('{"a":1}', $sealer->seal('{"a":1}', 'ctx'));
        self::assertSame('{"a":1}', $sealer->open('{"a":1}', 'other'));
    }

    public function testATabOfADiscardedDraftDoesNotHoldTheRevisionOfTheNext(): void
    {
        $drafts = new Drafts(new InMemoryDraftStore(), new PlainSealer(), $this->keys, $this->clock, 60);
        $old = $drafts->save('ada', $this->key, null, DraftContent::of('v', ['a' => ['old']]));
        $drafts->discard('ada', $this->key);
        $new = $drafts->save('ada', $this->key, null, DraftContent::of('v', ['a' => ['new']]));

        try {
            $drafts->save('ada', $this->key, $old, DraftContent::of('v', ['a' => ['stale']]));
            self::fail('the tab still open on the discarded draft must not replace the new one');
        } catch (RevisionConflict $revisionConflict) {
            self::assertSame($new, $revisionConflict->current);
        }

        $drafts->discardSent('ada', $this->key, $old);
        self::assertSame(['a' => ['new']], $drafts->read('ada', $this->key)?->content->fields);
    }

    public function testTheSaveAFormWasSentBeforeTheAnswerOfIsDiscarded(): void
    {
        $drafts = new Drafts(new InMemoryDraftStore(), new ContextSealer(), $this->keys, $this->clock, 60);
        $drafts->save('ada', $this->key, null, DraftContent::of('v', [], 'the-save-on-its-way'));

        $drafts->discardSent('ada', $this->key, null);
        $drafts->discardSent('ada', $this->key, 0, 'another-save-of-ada');
        $drafts->discardSent('bob', $this->key, 0, 'the-save-on-its-way');
        self::assertNotNull($drafts->read('ada', $this->key));

        $drafts->discardSent('ada', $this->key, 0, 'the-save-on-its-way');
        self::assertNull($drafts->read('ada', $this->key));

        $drafts->save('ada', $this->key, null, DraftContent::of('v', []));
        $drafts->discardSent('ada', $this->key, 0);
        self::assertNotNull($drafts->read('ada', $this->key), 'a draft without a name is not the save of a page that names none');

        $store = new InMemoryDraftStore();
        $store->insert(Draft::first($this->keys->owner('ada'), $this->key, 'moved|{}', $this->clock->now(), 60));
        new Drafts($store, new ContextSealer(), $this->keys, $this->clock, 60)->discardSent('ada', $this->key, 0, 'the-save-on-its-way');
        self::assertNotNull($store->find($this->keys->owner('ada'), $this->key), 'a draft that does not open names no save');
    }

    public function testADraftKeptUnderAReplacedSecretIsReadThenKeptUnderTheCurrentOne(): void
    {
        $store = new InMemoryDraftStore();
        $first = new Drafts($store, new ContextSealer(), $this->keys, $this->clock, 60)->save('ada', $this->key, null, DraftContent::of('v', ['a' => ['1']]));

        $keys = new DraftKeys('new secret', ['between', 'secret']);
        $drafts = new Drafts($store, new ContextSealer(), $keys, $this->clock, 60);
        self::assertSame(['a' => ['1']], $drafts->read('ada', $this->key)?->content->fields);
        self::assertNull($drafts->read('bob', $this->key));

        try {
            $drafts->save('ada', $this->key, null, DraftContent::of('v', []));
            self::fail('the draft found is not replaced by a page that did not read it');
        } catch (RevisionConflict $revisionConflict) {
            self::assertSame($first, $revisionConflict->current);
        }

        self::assertSame($first + 1, $drafts->save('ada', $this->key, $first, DraftContent::of('v', ['a' => ['2']])));
        self::assertNull($store->find($this->keys->owner('ada'), $this->key));
        self::assertNotNull($store->find($keys->owner('ada'), $this->key));
        self::assertSame(['a' => ['2']], $drafts->read('ada', $this->key)?->content->fields);
    }

    public function testADraftOfAReplacedSecretIsDiscarded(): void
    {
        $store = new InMemoryDraftStore();
        $old = new Drafts($store, new PlainSealer(), $this->keys, $this->clock, 60);
        $drafts = new Drafts($store, new PlainSealer(), new DraftKeys('new secret', ['secret']), $this->clock, 60);

        $first = $old->save('ada', $this->key, null, DraftContent::of('v', []));
        $drafts->discardSent('ada', $this->key, $first);
        self::assertNull($old->read('ada', $this->key));

        $old->save('ada', $this->key, null, DraftContent::of('v', []));
        $drafts->discard('ada', $this->key);
        self::assertNull($old->read('ada', $this->key));
    }

    public function testASaveUnderTheNewSecretThatMeetsAnotherIsAConflict(): void
    {
        $keys = new DraftKeys('new secret', ['secret']);
        $other = $this->draft($keys->owner('ada'), $this->key, '{"version":"v","fields":{}}', $this->clock->now(), 60);
        $store = new RacingStore(static function (InMemoryDraftStore $store) use ($other): void {
            $store->insert($other);
        });
        $store->inner->insert($this->draft($this->keys->owner('ada'), $this->key, '{"version":"v","fields":{}}', $this->clock->now(), 60)->next('{}', $this->clock->now(), 60));

        try {
            new Drafts($store, new PlainSealer(), $keys, $this->clock, 60)->save('ada', $this->key, 2, DraftContent::of('v', []));
            self::fail('the other save under the new secret is kept');
        } catch (RevisionConflict $revisionConflict) {
            self::assertSame(1, $revisionConflict->current);
        }

        self::assertSame([], $store->deleted);
        self::assertSame($other, $store->inner->find($keys->owner('ada'), $this->key));
    }

    public function testEveryDraftOfAUserIsGivenThenForgotten(): void
    {
        $store = new InMemoryDraftStore();
        new Drafts($store, new ContextSealer(), $this->keys, $this->clock, 60)->save('ada', $this->key, null, DraftContent::of('v', ['a' => ['old secret']]));
        $keys = new DraftKeys('new secret', ['secret']);
        $drafts = new Drafts($store, new ContextSealer(), $keys, $this->clock, 60);
        $drafts->save('ada', DraftKey::of('qrstuvwxyzabcdef'), null, DraftContent::of('v', ['a' => ['new secret']]));
        $drafts->save('bob', $this->key, null, DraftContent::of('v', ['a' => ['bob']]));

        $store->insert($this->draft($keys->owner('ada'), DraftKey::of('unreadable-draft'), 'moved|{}', $this->clock->now(), 60));
        $this->clock->sleep(60);

        $kept = $drafts->ofUser('ada');
        self::assertSame(['qrstuvwxyzabcdef', 'unreadable-draft', 'abcdefghijklmnop'], array_map(static fn (array $draft): string => $draft['draft']->key()->value, $kept));
        self::assertSame([['a' => ['new secret']], null, ['a' => ['old secret']]], array_map(static fn (array $draft): ?array => $draft['copy']?->content->fields, $kept));
        self::assertCount(3, $drafts->ofUser('ada'), 'nothing is deleted by reading');

        self::assertSame(3, $drafts->forgetUser('ada'));
        self::assertSame([], $drafts->ofUser('ada'));
        self::assertSame(0, $drafts->forgetUser('ada'));
        self::assertCount(1, $drafts->ofUser('bob'));
    }

    /**
     * A first revision, at 1 rather than at random.
     */
    private function draft(string $owner, DraftKey $key, string $payload, DateTimeImmutable $now, int $seconds): Draft
    {
        return Draft::restore($owner, $key, 1, $payload, $now, $now->modify(\sprintf('+%d seconds', $seconds)));
    }
}
