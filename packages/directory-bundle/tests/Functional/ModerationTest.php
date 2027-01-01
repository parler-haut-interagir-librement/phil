<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use Override;
use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Infrastructure\Moderation\ListingModerationTarget;
use Phil\DirectoryBundle\Tests\Functional\ModeratedApp\TestKernel;
use Phil\IndexingConsent\Indexing;
use Phil\IndexingConsent\Reader;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Routing\RouterInterface;

/**
 * A listing that is out of date: reported, hidden, shown again.
 */
#[CoversClass(ListingModerationTarget::class)]
#[CoversClass(Directory::class)]
final class ModerationTest extends DirectoryTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAReaderReportsAListingAsOutOfDate(): void
    {
        $listing = $this->published('ada', 'zebre', ['excerptDescription' => 'Un commerce.'], 'shop');
        $club = $this->published('ada', 'abeille', genre: 'club');
        $this->client->request('GET', '/commerces/zebre');
        self::assertSelectorNotExists('.phil-moderation-report', 'A reader who is not signed in reports nothing.');

        $signed = ['PHP_AUTH_USER' => 'grace', 'PHP_AUTH_PW' => 'p'];
        $this->client->request('GET', '/clubs/abeille', server: $signed);
        self::assertSelectorNotExists('.phil-moderation-report');
        $this->client->request('GET', '/commerces/zebre', server: $signed);
        $form = $this->client->getCrawler()->filter('.phil-moderation-report form')->form();
        $form->setValues(['reason' => 'outdated', 'comment' => 'Fermé depuis un an.']);

        $this->client->submit($form, serverParameters: $signed);
        self::assertResponseRedirects();

        $reports = $this->manager->getConnection()->fetchAllAssociative('SELECT * FROM phil_moderation_report');
        self::assertCount(1, $reports);
        self::assertContains('directory.listing', $reports[0]);
        self::assertContains($listing->resourceId, $reports[0]);
        $this->client->request('GET', '/commerces/zebre');
        self::assertStringNotContainsString('outdated', (string) $this->client->getResponse()->getContent(), 'The public is told nothing of a report.');

        $view = $this->target()->describe($listing->resourceId);
        self::assertSame(['Zebre', 'Un commerce.', '/commerces/zebre', 'ada'], [$view?->title, $view?->excerpt, $view?->url, $view?->author?->value]);
        self::assertNull($this->target()->describe('00000000-0000-7000-8000-000000000000'));
        self::assertNull($this->target()->describe('not an identifier'));
        self::assertSame('directory.listing', $this->target()->type());
        self::assertNotSame($club->resourceId, $listing->resourceId);
    }

    public function testWhatTheModerationRefusesOfAListingDoesNotBreakItsQueue(): void
    {
        $long = $this->published('ada@example.org', 'zebre', ['excerptTitle' => str_repeat('é', 255)], 'shop');
        $view = $this->target()->describe($long->resourceId);
        self::assertNull($view?->author, 'The moderation names nobody by an e-mail address.');
        self::assertSame(str_repeat('é', 199).'…', $view?->title);
        self::assertNull($view->excerpt);

        $draft = $this->directory->create('shop', 'fr', ['excerptTitle' => 'Brouillon', 'slug' => 'brouillon'], new Actor('ada'));
        $view = $this->target()->describe($draft->resourceId);
        self::assertSame(['Brouillon', null], [$view?->title, $view?->url]);
    }

    #[TestWith([DecisionAction::Hide, DecisionAction::Restore])]
    #[TestWith([DecisionAction::Remove, DecisionAction::Approve])]
    public function testAHiddenListingIsShownNowhereUntilItIsRestored(DecisionAction $hide, DecisionAction $show): void
    {
        $shop = $this->published('ada', 'zebre', genre: 'shop');
        $club = $this->published('ada', 'abeille', ['related' => ['meets_at' => [$shop->resourceId]]], 'club');
        $this->directory->changeIndexing($shop, Indexing::NotIndexed, new Actor('ada'));
        self::assertSame([['Zebre'], 200, 1, true], $this->shown($shop, $club));

        $this->target()->apply($shop->resourceId, $hide);
        $this->target()->apply($shop->resourceId, $hide);
        self::assertSame([[], 404, 0, false], $this->shown($shop, $club));
        self::assertSame([], $this->directory->published('shop', 'fr', reader: Reader::Sitemap));
        $this->target()->apply($shop->resourceId, DecisionAction::Warn);
        $this->target()->apply($shop->resourceId, DecisionAction::Dismiss);
        self::assertTrue($this->directory->listing($shop)->isHidden());

        $this->target()->apply($shop->resourceId, $show);
        self::assertSame([['Zebre'], 200, 1, true], $this->shown($shop, $club));
        self::assertSame(Indexing::NotIndexed, $this->directory->listing($shop)->indexing(), "The author's choice is kept.");
        $this->target()->apply('00000000-0000-7000-8000-000000000000', $hide);
    }

    /**
     * @return array{list<string>, int, int, bool} what the list, the page and the related listings show
     */
    private function shown(ContentReference $shop, ContentReference $club): array
    {
        $this->manager->clear();
        $this->client->request('GET', '/commerces/zebre');

        return [
            array_map(static fn (PublishedContent $content): string => $content->title(), $this->directory->published('shop', 'fr')),
            $this->client->getResponse()->getStatusCode(),
            \count($this->directory->related($club, 'fr')),
            $this->directory->isOnline($shop, 'fr'),
        ];
    }

    private function target(): ListingModerationTarget
    {
        $genres = self::getContainer()->get(Genres::class);
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(Genres::class, $genres);
        self::assertInstanceOf(RouterInterface::class, $router);

        return new ListingModerationTarget($this->directory, $genres, $router, 'fr');
    }
}
