<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\ContentBundle\Application\Contract\PublicationSchedule;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Infrastructure\Search\VisibleListings;
use Phil\DirectoryBundle\Infrastructure\Sitemap\DirectoryUrlProvider;
use Phil\DirectoryBundle\Tests\Functional\GenreDataApp\TestKernel;
use Phil\IndexingConsent\Indexing;
use Phil\SearchBundle\Application\Search;
use Phil\SearchBundle\Domain\ValueObject\SearchQuery;
use Phil\Sitemap\Sitemap;
use Phil\Sitemap\Url;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * A museum published, then taken offline, at a set moment by the scheduled transitions, the command of their background
 * task run as cron runs it. What readers see is read from the list, the page, the sitemap, the related listings and the
 * search.
 */
abstract class ScheduledListingTestCase extends GenreDataTestCase
{
    private const string OPENING = '2027-01-04 09:00';

    private const string CLOSING = '2027-02-01 17:30';

    abstract protected static function databaseUrl(): string;

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(TestKernel::SCHEDULED, true, static::databaseUrl());
    }

    public function testAListingGoesOnlineThenOfflineAtItsMoments(): void
    {
        $museum = $this->museumWithItsClub();
        $this->plan($museum, 'publish', self::OPENING);
        $this->plan($museum, 'unpublish', self::CLOSING);

        $this->runAt('2027-01-04 08:59');
        self::assertSame($this->everywhere(false), $this->seen());

        $this->runAt(self::OPENING);
        self::assertSame($this->everywhere(true), $this->seen());
        $published = $this->directory->published('museum', 'fr')[0]->publishedAt();
        self::assertSame('2027-01-04T14:00:00+00:00', $published?->setTimezone(new DateTimeZone('UTC'))->format(\DATE_ATOM));

        $this->runAt('2027-02-01 17:29');
        self::assertSame($this->everywhere(true), $this->seen());

        $this->runAt(self::CLOSING);
        self::assertSame($this->everywhere(false), $this->seen());
        self::assertSame('Horlogium', $this->directory->draft($museum, 'fr')['excerptTitle'], 'What was written is kept.');

        $this->plan($museum, 'publish', '2027-03-01 09:00');
        $this->runAt('2027-03-01 09:00');
        self::assertSame($this->everywhere(true), $this->seen());
    }

    public function testAnAuthorDoesNotChangeWhatWasApproved(): void
    {
        $museum = $this->museumWithItsClub();
        $this->plan($museum, 'publish', self::OPENING);
        $this->directory->edit($museum, 'fr', ['excerptTitle' => 'Jamais relu'], new Actor('ada'));

        $this->runAt(self::OPENING, 1);

        self::assertSame($this->everywhere(false), $this->seen());
        self::assertSame([], $this->schedule()->pending(Publication::of($museum, 'fr')));
    }

    public function testAListingItsAuthorWithdrewIsNotFoundByTheSearch(): void
    {
        $museum = $this->museumWithItsClub();
        $this->directory->publish($museum, 'fr', self::admin());
        self::assertSame(['listing-'.$museum->resourceId.'-fr'], $this->found('horlogium'));

        $this->directory->changeIndexing($museum, Indexing::Unlisted, new Actor('ada'));
        self::assertSame([], $this->found('horlogium'));
        self::assertCount(1, $this->found('aiguilles'));

        $this->directory->changeIndexing($museum, Indexing::NotIndexed, new Actor('ada'));
        self::assertCount(1, $this->found('horlogium'), 'The visitors of the site still find it.');

        $this->directory->moderate($museum, hidden: true);
        self::assertSame([], $this->found('horlogium'), 'The moderation hid it.');
    }

    public function testOnlyTheDocumentsOfUnlistedAndLostListingsAreLeftOut(): void
    {
        $visible = $this->service('test.visible_listings', VisibleListings::class);
        $listed = $this->museumWithItsClub()->resourceId;
        $unlisted = $this->directory->create('club', 'fr', ['excerptTitle' => 'Secret', 'slug' => 'secret'], new Actor('ada'));
        $this->directory->changeIndexing($unlisted, Indexing::Unlisted, new Actor('ada'));

        self::assertSame(
            ['news-42-fr', 'listing-'.$listed.'-fr-CA', 'listing-'.$listed.'-en', 'page-listing-'.$unlisted->resourceId.'-fr'],
            $visible->visible([
                'news-42-fr',
                'listing-'.$unlisted->resourceId.'-fr',
                'listing-'.$listed.'-fr-CA',
                'listing-0197b6d2-7c1e-7000-8000-000000000000-fr',
                'listing-'.$listed.'-en',
                'listing-'.str_repeat('0', 36).'-fr',
                'page-listing-'.$unlisted->resourceId.'-fr',
            ]),
        );
        self::assertSame(['news-42-fr'], $visible->visible(['news-42-fr']));
        self::assertSame('content', $visible->index());
    }

    public function testTheDocumentsStayThoseOfTheContents(): void
    {
        $visible = $this->service('test.visible_listings', VisibleListings::class);

        self::assertFalse($visible->supports($this));
        self::assertNull($visible->document($this));
        self::assertSame('', $visible->id($this));
        self::assertSame([], [...$visible->all()]);
    }

    /**
     * A draft by its author, which no one published, and a published club that names it.
     */
    private function museumWithItsClub(): ContentReference
    {
        $museum = $this->directory->create('museum', 'fr', ['excerptTitle' => 'Horlogium', 'slug' => 'horlogium', 'fields' => ['founded' => 1902], 'categories' => ['art']], new Actor('ada'));
        $this->directory->create('club', 'fr', ['excerptTitle' => 'Les Aiguilles', 'slug' => 'aiguilles', 'related' => ['meets_at' => [$museum->resourceId]]], self::admin());

        return $museum;
    }

    private function plan(ContentReference $listing, string $transition, string $moment): void
    {
        $this->schedule()->schedule(Publication::of($listing, 'fr'), $transition, $this->moment($moment));
    }

    private function schedule(): PublicationSchedule
    {
        return $this->service('test.schedule', PublicationSchedule::class);
    }

    private function runAt(string $moment, int $exitCode = 0): void
    {
        self::mockTime($this->moment($moment));
        $this->manager->clear();
        $kernel = self::$kernel;
        self::assertInstanceOf(KernelInterface::class, $kernel);
        $command = new CommandTester(new Application($kernel)->find('phil:scheduled-transitions:run'));
        self::assertSame($exitCode, $command->execute([]), Clock::get()->now()->format(\DATE_ATOM).' '.$command->getDisplay());
        $this->manager->clear();
    }

    private function moment(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('America/Toronto'));
    }

    /**
     * @return array{list: bool, page: int, sitemap: bool, related: bool, category: bool, search: int}
     */
    private function everywhere(bool $online): array
    {
        return ['list' => $online, 'page' => $online ? 200 : 404, 'sitemap' => $online, 'related' => $online, 'category' => $online, 'search' => $online ? 1 : 0];
    }

    /**
     * @return array{list: bool, page: int, sitemap: bool, related: bool, category: bool, search: int}
     */
    private function seen(): array
    {
        $this->client->request('GET', '/musees/horlogium');
        $page = $this->client->getResponse()->getStatusCode();
        $sitemap = new Sitemap();
        $this->service('test.sitemap', DirectoryUrlProvider::class)->provide($sitemap, 'museum');

        return [
            'list' => $this->shows('/musees'),
            'page' => $page,
            'sitemap' => \in_array('http://localhost/musees/horlogium', array_map(static fn (Url $url): string => $url->loc, $sitemap->sections()['museum'] ?? []), true),
            'related' => $this->shows('/clubs/aiguilles'),
            'category' => $this->shows('/musees?category=art'),
            'search' => \count($this->found('horlogium')),
        ];
    }

    /**
     * @return list<string>
     */
    private function found(string $text): array
    {
        return $this->service(Search::class, Search::class)->search('content', SearchQuery::of($text))->ids;
    }

    private function shows(string $path): bool
    {
        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful($path);

        return $crawler->filter('a[href="/musees/horlogium"]')->count() > 0;
    }
}
