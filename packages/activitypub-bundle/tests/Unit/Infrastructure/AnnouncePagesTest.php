<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use LogicException;
use Phil\ActivitypubBundle\Application\Contract\PageNotes;
use Phil\ActivitypubBundle\Domain\Exception\ActorNotFound;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Phil\ActivitypubBundle\Infrastructure\Publishing\AnnouncePages;
use Phil\ActivitypubBundle\Infrastructure\Publishing\LinkPageNotes;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(AnnouncePages::class)]
#[CoversClass(LinkPageNotes::class)]
final class AnnouncePagesTest extends TestCase
{
    private const string PAGE = 'https://example.com/articles/1?a=1&b=%22';

    private Site $site;

    protected function setUp(): void
    {
        $this->site = new Site();
        $this->site->followedBy(Federation::REMOTE);
    }

    public function testAPageOnlineIsAnnouncedThenChangedThenRetired(): void
    {
        $pages = $this->pages();
        $pages->published($this->published());
        $pages->published($this->published());
        $pages->retired($this->retired());
        $pages->retired($this->retired());

        self::assertSame(['Create', 'Update', 'Delete'], $this->types());

        $create = $this->site->sent()[0][1];
        self::assertSame([[Activity::PUBLIC], [Federation::LOCAL.'/followers']], [$create['to'] ?? null, $create['cc'] ?? null]);
        self::assertIsArray($create['object'] ?? null);
        $content = '<p><a href="https://example.com/articles/1?a=1&amp;b=%22">https://example.com/articles/1?a=1&amp;b=%22</a></p>';
        self::assertSame(
            [$this->id(0), 'Note', $content, ['fr-CA' => $content], self::PAGE, '2026-12-07T12:00:00Z'],
            [$create['object']['id'] ?? null, $create['object']['type'] ?? null, $create['object']['content'] ?? null, $create['object']['contentMap'] ?? null, $create['object']['url'] ?? null, $create['object']['published'] ?? null],
        );
    }

    public function testAPageBackOnlineTakesANewAddress(): void
    {
        $pages = $this->pages();
        $pages->published($this->published());
        $pages->retired($this->retired());
        $pages->published($this->published());

        self::assertSame(['Create', 'Delete', 'Create'], $this->types());
        $object = $this->site->lastActivity()['object'] ?? null;
        self::assertIsArray($object);
        self::assertSame($this->id(1), $object['id'] ?? null);
    }

    public function testAPageHiddenFromSearchIsNotAnnounced(): void
    {
        $pages = $this->pages();
        $pages->published($this->published(false));
        self::assertSame([], $this->types());

        $pages->published($this->published());
        $pages->published($this->published(false));
        self::assertSame(['Create', 'Delete'], $this->types());
    }

    public function testThePageNotesMayLeaveAPageOut(): void
    {
        $notes = self::createStub(PageNotes::class);
        $notes->method('noteOf')->willReturn(null);
        $this->pages($notes)->published($this->published());

        self::assertSame([], $this->types());
    }

    public function testAnErrorIsLoggedAndGoesNoFurther(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with('A page could not be announced to the Fediverse.', self::callback(
            static fn (mixed $context): bool => \is_array($context) && 'article-1' === ($context['page'] ?? null) && ($context['exception'] ?? null) instanceof ActorNotFound,
        ));

        $this->pages(username: 'nobody', logger: $logger)->published($this->published());
        $this->pages(username: 'nobody')->retired($this->retired());

        self::assertSame([], $this->types());
    }

    public function testAPageThatComesBackTooOftenIsLeft(): void
    {
        for ($return = 0; $return < 99; ++$return) {
            $this->erased($return);
        }

        $this->pages()->published($this->published());
        self::assertSame(['Create'], $this->types());

        $this->pages()->retired($this->retired());
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(self::anything(), self::callback(
            static fn (mixed $context): bool => \is_array($context) && ($context['exception'] ?? null) instanceof LogicException && 'The page "article-1" came back online more than 100 times.' === $context['exception']->getMessage(),
        ));
        $this->pages(logger: $logger)->published($this->published());
    }

    private function erased(int $return): void
    {
        $id = Address::of($this->id($return));
        $this->site->stores->objects->save(new PublishedObject($id, Address::of(Federation::LOCAL), [], true, Federation::at())->delete(Federation::at()));
    }

    private function id(int $return): string
    {
        return Federation::LOCAL.'/objects/'.hash('sha256', "article-1\nfr-CA\n".$return);
    }

    /**
     * @return list<mixed>
     */
    private function types(): array
    {
        return array_map(static fn (array $sent): mixed => $sent[1]['type'] ?? null, $this->site->sent());
    }

    private function published(bool $indexable = true): PagePublished
    {
        return new PagePublished(Url::fromString(self::PAGE), 'fr-CA', $indexable, 'article-1');
    }

    private function retired(): PageRetired
    {
        return new PageRetired(Url::fromString(self::PAGE), 'fr-CA', true, 'article-1');
    }

    private function pages(?PageNotes $notes = null, string $username = 'alice', ?LoggerInterface $logger = null): AnnouncePages
    {
        return new AnnouncePages(new Actors(Site::actor()), $this->site->publisher, $this->site->stores->objects, $notes ?? new LinkPageNotes($this->site->clock), $username, $logger);
    }
}
