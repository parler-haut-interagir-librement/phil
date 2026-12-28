<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Infrastructure\Scheduling\PublicationReferences;
use Phil\ContentExpiry\Event\PublicationMissed;
use Phil\ContentExpiry\MissedDates;
use Phil\ContentExpiry\State\Audience;
use Phil\ContentExpiry\Visibility;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use PHPUnit\Framework\Attributes\CoversNamespace;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * An embargo end to end, over HTTP and with the real scheduler: nothing comes out before the hour, whoever asks.
 */
#[CoversNamespace('Phil\ContentExpiry')]
final class EmbargoTest extends ExpiryTestCase
{
    public function testNothingComesOutBeforeTheHour(): void
    {
        $article = $this->written('article', 'fr');
        $page = Publication::of($article, 'fr');
        $this->planner()->embargo('ada', $page, self::at('2027-03-02 06:00:00 America/Toronto'));
        $visibility = $this->service(Visibility::class);

        foreach (['2027-03-01 12:00:00 UTC', '2027-03-02 10:59:59 UTC'] as $before) {
            self::assertSame(0, $this->runAt($before)->applied);
            $response = $this->request('/fr/articles/secret');
            self::assertSame(404, $response->getStatusCode());
            self::assertStringNotContainsString('Secret', (string) $response->getContent());
            // The regional language that falls back on it says nothing either.
            self::assertSame(404, $this->request('/fr_CA/articles/secret')->getStatusCode());
            self::assertFalse($visibility->isVisible($page));
            // Whoever writes it reads its draft all along.
            self::assertTrue($visibility->isVisible($page, Audience::Drafts));
            self::assertSame('Secret fr', $this->contents()->draft($article, 'fr')['excerptTitle']);
        }

        self::assertSame(1, $this->runAt('2027-03-02 11:00:00 UTC')->applied);
        self::assertTrue($visibility->isVisible($page));
        $response = $this->request('/fr/articles/secret');
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Secret fr', (string) $response->getContent());
        // Followed from its publication, not from the day its embargo was set.
        self::assertEquals(self::at('2027-03-02 11:00:00 UTC'), $this->record($page)->trackedAt);
    }

    public function testNoOtherDoorPublishesItEither(): void
    {
        $article = $this->written('article', 'fr', 'en');
        $page = Publication::of($article, 'fr');
        $this->planner()->embargo('ada', $page, self::at('2027-04-01 UTC'));
        self::assertNotNull(self::$kernel);
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);

        $command = new ApplicationTester($application);

        self::assertNotSame(0, $command->run(['command' => 'phil:content:publish', 'reference' => $article->toString(), 'locale' => 'fr']));
        self::assertSame(404, $this->request('/fr/articles/secret')->getStatusCode());

        // Its translation is published: its readers in French are not served the text under embargo.
        $this->contents()->publish($article, 'en');
        self::assertStringNotContainsString('Secret fr', (string) $this->request('/fr/articles/secret')->getContent());
        self::assertStringContainsString('Secret en', (string) $this->request('/en/articles/secret')->getContent());
    }

    /**
     * The administration moves the planned publication before the end of the embargo: it is refused at that date, and the
     * daily run plans it again at the right one.
     */
    public function testAPublicationBroughtForwardIsPlannedAgain(): void
    {
        $page = Publication::of($this->written('article', 'fr'), 'fr');
        $this->planner()->embargo('ada', $page, self::at('2027-04-01 UTC'));
        $this->service(Scheduler::class)->schedule($this->service(PublicationReferences::class)->referenceOf($page), 'publish', self::at('2027-03-10 UTC'));

        self::assertSame(1, $this->runAt('2027-03-10 UTC')->stale);
        self::assertSame(404, $this->request('/fr/articles/secret')->getStatusCode());

        self::assertSame(1, $this->service(MissedDates::class)->run()->embargoes);
        self::assertSame(0, $this->runAt('2027-03-31 23:59:59 UTC')->applied);
        self::assertSame(1, $this->runAt('2027-04-01 UTC')->applied);
        self::assertSame(200, $this->request('/fr/articles/secret')->getStatusCode());
    }

    /**
     * The daily run came after the end of the embargo: the content is published at the next run of the schedule, once, and
     * taking it offline afterwards holds.
     */
    public function testAnEmbargoOverBeforeTheDailyRunIsPublishedLate(): void
    {
        $article = $this->written('article', 'fr');
        $page = Publication::of($article, 'fr');
        $this->planner()->embargo('ada', $page, self::at('2027-04-01 UTC'));
        $this->service(Scheduler::class)->schedule($this->service(PublicationReferences::class)->referenceOf($page), 'publish', self::at('2027-03-31 23:00 UTC'));
        self::assertSame(1, $this->runAt('2027-03-31 23:00 UTC')->stale);

        $this->clock()->modify('2027-04-01 03:00 UTC');
        self::assertSame(1, $this->service(MissedDates::class)->run()->publications);
        self::assertEquals([new PublicationMissed($page, null, self::at('2027-04-01 UTC'))], $this->announcements()->of(PublicationMissed::class));
        self::assertSame(1, $this->runAt('2027-04-01 03:01 UTC')->applied);
        self::assertSame(200, $this->request('/fr/articles/secret')->getStatusCode());

        $this->contents()->unpublish($article, 'fr');
        $this->clock()->modify('2027-04-02 03:00 UTC');
        self::assertSame(0, $this->service(MissedDates::class)->run()->publications);
        self::assertSame(0, $this->runAt('2027-04-02 03:01 UTC')->applied);
        self::assertSame(404, $this->request('/fr/articles/secret')->getStatusCode());
    }
}
