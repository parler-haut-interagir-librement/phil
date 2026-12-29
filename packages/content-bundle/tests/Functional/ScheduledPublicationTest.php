<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Contract\PublicationSchedule;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Draft\ApprovedDraft;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Http\ContentAdminController;
use Phil\ContentBundle\Tests\Functional\App\ContentOwnersByName;
use Phil\ContentBundle\Tests\Functional\App\TestKernel;
use Phil\Resource\ResourceReference;
use Phil\ScheduledTransitionsBundle\Application\BatchEntry;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * A publication scheduled by dora, who holds the right to publish a static page, while alice, who may only save it,
 * works on the draft. The moments are past: the next run applies them.
 */
#[CoversClass(ContentAdminController::class)]
final class ScheduledPublicationTest extends WebTestCase
{
    private KernelBrowser $client;

    private ContentReference $page;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        $entityManager = $this->entityManager();
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $this->page = $this->contents()->create('static_page', 'fr', ['slug' => 'a-propos', 'bodyFormat' => 'bbcode', 'bodySource' => 'En ligne']);
        $this->contents()->publish($this->page, 'fr');
        $this->contents()->edit($this->page, 'fr', ['bodySource' => 'Approuvé']);
        $owners = self::getContainer()->get(ContentOwnersByName::class);
        self::assertInstanceOf(ContentOwnersByName::class, $owners);
        $owners->owners[$this->page->toString()] = 'alice';
    }

    public function testWhoMayOnlySaveDoesNotChangeWhatGoesOnline(): void
    {
        $this->schedule();
        self::assertResponseRedirects($this->url().'?done=scheduled');

        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->url());
        $this->client->submit($crawler->selectButton('Save the draft')->form(['content[bodySource]' => 'Glissé après coup']));
        self::assertResponseRedirects($this->url().'?done=saved');

        self::assertSame([0, 1, 0], $this->runDue(), 'The publication is stale: it is not tried again.');
        self::assertSame('En ligne', $this->online());
        self::assertSame('Glissé après coup', $this->contents()->draft($this->page, 'fr')['bodySource'], 'The work is kept.');
    }

    public function testAValueSharedByTheLocalesIsNotChangedThroughAnotherOne(): void
    {
        $news = $this->contents()->create('news', 'fr', ['templateKey' => 'news', 'slug' => 'ouverture', 'excerptTitle' => 'Ouverture']);
        $this->contents()->publish($news, 'fr');
        $this->contents()->edit($news, 'fr', ['excerptTitle' => 'Grande ouverture']);
        $this->publications()->schedule(Publication::of($news, 'fr'), 'publish', new DateTimeImmutable('2020-01-02'));
        $this->contents()->edit($news, 'en', ['templateKey' => 'other']);

        self::assertSame([0, 1, 0], $this->runDue());
        self::assertSame('news', $this->contents()->live($news, 'fr')['templateKey']);
    }

    public function testAPublicationThatJoinsABatchKeepsItsApprovedDraft(): void
    {
        $this->publications()->schedule(Publication::of($this->page, 'fr'), 'publish', new DateTimeImmutable('2030-01-02'));
        $this->scheduler()->scheduleBatch('launch', new DateTimeImmutable('2020-01-02'), BatchEntry::of(ResourceReference::of('static_page', $this->page->resourceId.'@fr'), 'publish'));
        $this->contents()->edit($this->page, 'fr', ['bodySource' => 'Glissé après coup']);

        self::assertSame([0, 1, 0], $this->runDue());
        self::assertSame('En ligne', $this->online());
    }

    public function testAPublicationPlannedThroughTheSchedulerItselfHasNoApprovedDraft(): void
    {
        $this->publications()->schedule(Publication::of($this->page, 'fr'), 'publish', new DateTimeImmutable('2030-01-02'));
        $resource = ResourceReference::of('static_page', $this->page->resourceId.'@fr');
        $this->scheduler()->cancel($resource);
        $this->scheduler()->schedule($resource, 'publish', new DateTimeImmutable('2020-01-02'));
        $this->contents()->edit($this->page, 'fr', ['bodySource' => 'Le plus récent']);

        self::assertSame([1, 0, 0], $this->runDue(), 'The approval of a transition cancelled there does not bind the next one.');
        self::assertSame('Le plus récent', $this->online());
    }

    public function testDeletingTheContentForgetsWhatWasApproved(): void
    {
        $other = $this->contents()->create('static_page', 'fr', ['slug' => 'contact']);

        foreach ([$this->page, $other] as $content) {
            foreach (['fr', 'en'] as $locale) {
                $this->publications()->schedule(Publication::of($content, $locale), 'publish', new DateTimeImmutable('2030-01-02'));
            }
        }

        $this->contents()->delete($this->page);

        self::assertSame([2, 2], [
            $this->entityManager()->getRepository(ApprovedDraft::class)->count([]),
            $this->entityManager()->getRepository(ApprovedDraft::class)->count(['resourceId' => $other->resourceId]),
        ]);
    }

    public function testTheApprovedDraftGoesOnlineAtItsMoment(): void
    {
        $this->schedule();
        // Saving the same text again changes nothing of what was approved.
        $this->contents()->edit($this->page, 'fr', ['bodySource' => 'Approuvé']);

        self::assertSame([1, 0, 0], $this->runDue());
        self::assertSame('Approuvé', $this->online());
    }

    public function testTheEditorsSeeThatAScheduledPublicationNoLongerHoldsAndTheChiefSchedulesAgain(): void
    {
        $this->schedule();
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->url());
        self::assertSame('Publish — 2020-01-02 08:00', $crawler->filter('#phil-content-pending li')->text());
        self::assertCount(0, $crawler->selectButton('Schedule'), 'Shown to who may only save, without the form.');

        $this->client->submit($crawler->selectButton('Save the draft')->form(['content[bodySource]' => 'Corrigé']));
        $crawler = $this->client->request('GET', $this->url());
        self::assertStringContainsString('The draft changed since', $crawler->filter('#phil-content-pending li')->text());

        $this->schedule();
        self::assertStringNotContainsString('The draft changed since', $this->client->request('GET', $this->url())->filter('#phil-content-pending li')->text());
        self::assertSame([1, 0, 0], $this->runDue());
        self::assertSame('Corrigé', $this->online());
    }

    public function testADraftChangedSinceThePageWasOpenedIsNotScheduled(): void
    {
        $this->signIn('dora');
        $crawler = $this->client->request('GET', $this->url());
        $this->contents()->edit($this->page, 'fr', ['bodySource' => 'Jamais relu']);

        $crawler = $this->submitSchedule($crawler);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('changed', $crawler->filter('[role=alert]')->text());
        self::assertCount(0, $crawler->filter('#phil-content-pending'));
        self::assertSame([0, 0, 0], $this->runDue());
    }

    public function testACancelledPublicationLeavesNothingBehind(): void
    {
        $this->schedule();
        $crawler = $this->client->request('GET', $this->url());
        $this->client->submit($crawler->selectButton('Cancel what is scheduled')->form());
        self::assertResponseRedirects($this->url().'?done=schedule_cancelled');

        self::assertSame([0, 0, 0], $this->runDue());
        self::assertSame('En ligne', $this->online());
    }

    private function online(): string
    {
        $body = $this->contents()->live($this->page, 'fr')['bodySource'];
        self::assertIsString($body);
        self::assertSame(1, preg_match('/"text":"([^"]*)"/', $body, $text));

        return $text[1];
    }

    private function schedule(): void
    {
        $this->signIn('dora');
        $this->submitSchedule($this->client->request('GET', $this->url()));
    }

    private function submitSchedule(Crawler $page): Crawler
    {
        return $this->client->submit($page->selectButton('Schedule')->form(['transition' => 'publish', 'at' => '2020-01-02T08:00']));
    }

    /**
     * @return array{int, int, int} how many scheduled transitions were applied, stale and failed
     */
    private function runDue(): array
    {
        $report = $this->scheduler()->runDue();

        return [$report->applied, $report->stale, $report->failed];
    }

    private function scheduler(): Scheduler
    {
        $scheduler = self::getContainer()->get(Scheduler::class);
        self::assertInstanceOf(Scheduler::class, $scheduler);
        $this->entityManager()->clear();

        return $scheduler;
    }

    private function publications(): PublicationSchedule
    {
        $schedule = self::getContainer()->get(PublicationSchedule::class);
        self::assertInstanceOf(PublicationSchedule::class, $schedule);
        $this->entityManager()->clear();

        return $schedule;
    }

    private function signIn(string $user): void
    {
        $provider = self::getContainer()->get('security.user.provider.concrete.editors');
        self::assertInstanceOf(UserProviderInterface::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier($user));
    }

    private function url(): string
    {
        return '/admin/contents/'.$this->page->toString().'/fr';
    }

    private function contents(): ContentManager
    {
        $service = self::getContainer()->get(ContentManager::class);
        self::assertInstanceOf(ContentManager::class, $service);
        $this->entityManager()->clear();

        return $service;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
