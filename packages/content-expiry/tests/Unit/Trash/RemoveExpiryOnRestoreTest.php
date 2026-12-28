<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Trash;

use DateTimeImmutable;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use Phil\ContentExpiry\Trash\RemoveExpiryOnRestore;
use Phil\Resource\ResourceReference;
use Phil\TrashBundle\Application\Event\ResourceRestored;
use Phil\TrashBundle\Domain\Model\TrashItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

#[CoversClass(RemoveExpiryOnRestore::class)]
final class RemoveExpiryOnRestoreTest extends TestCase
{
    public function testEachLanguageLosesItsExpiryAndWhatWasPlannedForIt(): void
    {
        $world = new World();
        $later = World::at('2027-04-01');

        foreach (['en', 'fr'] as $locale) {
            $world->store->save(new ExpiryRecord($page = $world->draft($locale), visibleFrom: World::at('en' === $locale ? '2027-03-01 12:00:00' : '2027-03-01 12:00:01')));
            $world->planner->expireAt('ada', $page, $later);
        }

        $world->store->save(new ExpiryRecord($world->draft(id: '2'), expiresAt: $later, action: 'move'));

        $this->listener($world, $this->roots())($this->restored(self::createStub(ContentRoot::class)));

        self::assertSame([], $world->plans->planned);
        self::assertSame([null, null], [$world->record()?->expiresAt, $world->record(World::page('fr'))?->expiresAt]);
        self::assertEquals([$later, $later], [$world->record()?->removedExpiresAt, $world->record(World::page('fr'))?->removedExpiresAt]);
        // The embargo that ended in the trash would publish the content by itself; the one still running holds.
        self::assertNull($world->record()?->visibleFrom);
        self::assertEquals(World::at('2027-03-01 12:00:01'), $world->record(World::page('fr'))?->visibleFrom);
        self::assertEquals($later, $world->record(World::page('en', '2'))?->expiresAt);
        self::assertSame([], $world->logged->lines);
    }

    /**
     * Trashed twice: the mention of the first date stays until someone has read it.
     */
    public function testAContentWithoutAnExpiryKeepsTheMentionOfTheLastOne(): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord($world->draft(), removedExpiresAt: World::at('2027-02-01')));

        $this->listener($world, $this->roots())($this->restored(self::createStub(ContentRoot::class)));

        self::assertEquals(World::at('2027-02-01'), $world->record()?->removedExpiresAt);
    }

    public function testSomethingElseThanAContentIsLeftAlone(): void
    {
        $world = new World();
        $roots = $this->createMock(ContentRootRepository::class);
        $roots->expects(self::never())->method('referenceOf');

        $this->listener($world, $roots)($this->restored(new stdClass()));

        self::assertSame([], $world->logged->lines);
    }

    /**
     * The content is back by then: an error would tell the person that it is not.
     */
    public function testAFailureIsLogged(): void
    {
        $world = new World();
        $roots = self::createStub(ContentRootRepository::class);
        $roots->method('referenceOf')->willThrowException($failure = new RuntimeException('The database is down.'));

        $this->listener($world, $roots)($this->restored(self::createStub(ContentRoot::class)));

        self::assertSame([['error', 'A restored content kept its expiry date.', ['content' => 'page:1', 'exception' => $failure]]], $world->logged->lines);

        new RemoveExpiryOnRestore($world->expiration, $roots)($this->restored(self::createStub(ContentRoot::class)));
    }

    private function listener(World $world, ContentRootRepository $roots): RemoveExpiryOnRestore
    {
        return new RemoveExpiryOnRestore($world->expiration, $roots, $world->logged);
    }

    private function roots(): ContentRootRepository
    {
        $roots = self::createStub(ContentRootRepository::class);
        $roots->method('referenceOf')->willReturn(ContentReference::of('page', '1'));

        return $roots;
    }

    private function restored(object $resource): ResourceRestored
    {
        $at = new DateTimeImmutable('2027-02-01 UTC');

        return new ResourceRestored(TrashItem::of(ResourceReference::of('page', '1'), 'A page', [], null, $at, null, $at), $resource);
    }
}
