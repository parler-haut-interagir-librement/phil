<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\Repository\EventRepository;
use Phil\ClassifiedsBundle\Application\AdContent;
use Phil\ClassifiedsBundle\Application\AdPhotos;
use Phil\ClassifiedsBundle\Application\AdResponses;
use Phil\ClassifiedsBundle\Application\Ads;
use Phil\ClassifiedsBundle\Application\Contract\HandoverEvents;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Tests\Functional\App\TestKernel;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\Community;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\Images;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\DevTools\Testing\QueryBudget;
use Phil\Listings\Location;
use Phil\Listings\ResponseId;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\PrivacyBundle\Application\SubjectExport;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversNamespace;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The bundle in an application: the tables of its mapping, its services with the real photo library, and its templates
 * in the pages of the application.
 */
#[CoversNamespace('Phil\ClassifiedsBundle')]
final class AdPagesTest extends WebTestCase
{
    use QueryBudget;

    private const string HOSTILE = '<script>alert("x")</script> "\'>';

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->start('full');
    }

    public function testTheTablesAreThoseOfTheMapping(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);

        self::assertSame([], new SchemaValidator($entityManager)->validateMapping());
        self::assertSame([], new SchemaValidator($entityManager)->getUpdateSchemaList());
    }

    /**
     * Without the calendar nor the privacy requests, both optional.
     */
    public function testTheBundleWithWhatItRequiresOnly(): void
    {
        self::ensureKernelShutdown();
        $this->start('test');
        $this->publish();

        self::assertFalse(self::getContainer()->has(HandoverEvents::class));
        $this->client->request('GET', '/ads/ad-1');
        self::assertResponseIsSuccessful();
    }

    public function testThePageOfAnAd(): void
    {
        $this->publish(content: World::content(fields: ['condition' => ['used'], 'players' => 4], places: ['station']));
        $page = $this->client->request('GET', '/ads/ad-1');

        self::assertSame(['Cooperative board game'], $page->filter('h1')->extract(['_text']));
        self::assertSame(['CA$25.00', 'Board games', 'Used', '4', 'Rosemont'], $page->filter('dd')->each(static fn (Crawler $value): string => trim($value->text())));
        self::assertSame(['Police station'], $page->filter('#classified-places ~ ul strong')->extract(['_text']));
        self::assertSelectorExists('a[href="https://city.example/zone"]');
        self::assertSelectorNotExists('#classified-notice');
        self::assertSelectorTextNotContains('main', 'Example Street');
        $ids = $page->filter('[id]')->each(static fn (Crawler $element): string => (string) $element->attr('id'));
        self::assertSame($ids, array_unique($ids));
        self::assertSame([], array_diff($page->filter('[aria-labelledby]')->each(static fn (Crawler $element): string => (string) $element->attr('aria-labelledby')), $ids));
    }

    public function testAnAdOnlySentByMail(): void
    {
        $this->publish(content: World::content(location: Location::online()));

        self::assertSame('Sent by mail', trim($this->client->request('GET', '/ads/ad-1')->filter('dd')->last()->text()));
        self::assertSelectorTextContains('main > ul > li', 'Sent by mail', (string) $this->client->request('GET', '/ads')->getUri());
    }

    public function testTheExactPlaceIsShownToWhoWasAccepted(): void
    {
        $this->publish();
        $responses = $this->service(AdResponses::class);
        $responses->respond(World::id('ad-1'), ResponseId::of('r1'), World::member('bob'));

        $this->client->request('GET', '/ads/ad-1?as=bob');
        self::assertSelectorTextNotContains('main', 'Example Street');
        $responses->accept(ResponseId::of('r1'), World::member('ada'));
        $this->client->request('GET', '/ads/ad-1?as=bob');
        self::assertSelectorTextContains('dl', '12 Example Street');

        $responses->withdraw(ResponseId::of('r1'), World::member('bob'));
        $this->client->request('GET', '/ads/ad-1?as=bob');
        self::assertSelectorTextNotContains('main', 'Example Street');
    }

    public function testAPageInFrench(): void
    {
        $this->publish(content: World::content(category: 'toys', places: ['station']));
        $this->client->request('GET', '/ads/ad-1', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertSelectorExists('html[lang=fr]');
        self::assertSelectorExists('a[href="https://recalls.example/fr"]');
        self::assertSelectorTextContains('dl', "25,00\u{A0}\$CA");
        // A message without translation is shown by its key.
        self::assertDoesNotMatchRegularExpression('/\b(ad|notice|places|fraud|handover|price)\.[a-z_]+\b/', $this->client->getCrawler()->filter('main')->text());
        $this->client->request('GET', '/ads/ad-1');
        self::assertDoesNotMatchRegularExpression('/\b(ad|notice|places|fraud|handover|price)\.[a-z_]+\b/', $this->client->getCrawler()->filter('main')->text());
    }

    public function testATextTypedByAMemberIsEscaped(): void
    {
        $event = Event::schedule(self::HOSTILE, World::at('2027-04-10 09:00'), World::at('2027-04-10 17:00'), timezone: 'America/Toronto');
        $this->service(EventRepository::class)->save($event);
        $this->publish(content: World::content(title: self::HOSTILE, description: "Line one\n".self::HOSTILE, location: Location::area(self::HOSTILE, self::HOSTILE), event: $event->id, hours: [World::hours('2027-04-10 10:00', '2027-04-10 12:00')]));
        $this->photo('ad-1', self::HOSTILE);

        foreach (['/ads/ad-1', '/ads/ad-1?as=ada', '/ads'] as $path) {
            $page = $this->client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertCount(0, $page->filter('script'), $path);
            self::assertStringNotContainsString('<script', (string) $this->client->getResponse()->getContent());
        }

        $page = $this->client->request('GET', '/ads/ad-1');
        self::assertSame([self::HOSTILE], $page->filter('img')->extract(['alt']));
        self::assertSame([self::HOSTILE], $page->filter('h1')->extract(['_text']));
        self::assertCount(1, $page->filter('article > p > br'));
        self::assertSelectorTextContains('time[datetime="2027-04-10T10:00:00-04:00"]', 'Saturday, April 10, 2027');
    }

    /**
     * A photo taken upright with a phone, which writes where it was taken: shown upright, without its metadata.
     */
    public function testAPhotoIsServedUprightWithoutItsMetadata(): void
    {
        $this->publish();
        $this->photo('ad-1', 'The box', $this->phonePhoto());
        $image = $this->client->request('GET', '/ads/ad-1')->filter('img');
        self::assertSame([['The box', '20', '40', '']], $image->extract(['alt', 'width', 'height', 'loading']));

        $this->client->request('GET', (string) $image->attr('src'));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/webp');
        $bytes = (string) $this->client->getResponse()->getContent();
        self::assertSame([20, 40], \array_slice((array) getimagesizefromstring($bytes), 0, 2));

        foreach (['EXIF', 'Exif', 'SECRET', 'XMP '] as $metadata) {
            self::assertStringNotContainsString($metadata, $bytes);
        }
    }

    public function testAPhotoLeavesTheLibraryWithItsAd(): void
    {
        $this->publish();
        $id = $this->photo('ad-1', 'The box');
        $library = $this->service(MediaRepository::class);
        self::assertNotNull($library->get($id));
        $this->service(Ads::class)->close(World::id('ad-1'), World::member('ada'), Outcome::Sold);
        $clock = self::getContainer()->get('clock');
        self::assertInstanceOf(MockClock::class, $clock);
        $clock->modify('+366 days');

        $tester = new CommandTester(new Application($this->client->getKernel())->find('phil:classifieds:purge'));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('1 deleted.', $tester->getDisplay());
        self::assertNull($library->get($id));
    }

    public function testAListReadsAFixedNumberOfQueries(): void
    {
        foreach (range(1, 12) as $number) {
            $this->publish('ad-'.$number);
            $this->photo('ad-'.$number, 'Photo '.$number);
        }

        $this->service(EntityManagerInterface::class)->clear();
        $page = $this->assertQueryBudget(4, fn (): Crawler => $this->client->request('GET', '/ads'));

        self::assertCount(12, $page->filter('main > ul > li'));
        self::assertSame(array_fill(0, 12, ''), $page->filter('img')->extract(['alt']));
        self::assertCount(2, $page->filter('#classified-places ~ ul > li'));
    }

    public function testAListOfACategoryWithItsWarning(): void
    {
        $this->publish(content: World::content(category: 'toys'));
        $this->publish('ad-2');
        $this->client->request('GET', '/ads?category=toys');

        self::assertSelectorExists('a[href="https://recalls.example/en"]');
        self::assertSelectorCount(1, 'main > ul > li');
        self::assertSelectorExists('a[href="/ads/ad-1"]');
    }

    public function testTheMembersKeptApart(): void
    {
        $this->publish();
        $community = $this->service(Community::class);
        $community->blocks = [['bob', 'ada']];

        $this->client->request('GET', '/ads/ad-1?as=bob');
        self::assertResponseStatusCodeSame(404);
        self::assertCount(0, $this->client->request('GET', '/ads?as=bob')->filter('main > ul > li'));

        $community->suspended = ['ada'];
        $this->client->request('GET', '/ads/ad-1');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAccessRequestFindsTheAds(): void
    {
        $this->publish();
        $export = $this->service(SubjectExport::class)->export(DataSubject::fromString('ada'));

        self::assertStringContainsString('Cooperative board game', json_encode($export, \JSON_THROW_ON_ERROR));
    }

    private function start(string $environment): void
    {
        $this->client = self::createClient(['environment' => $environment]);
        $this->client->disableReboot();

        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function publish(string $id = 'ad-1', ?AdContent $content = null): void
    {
        $ads = $this->service(Ads::class);
        $ads->draft(World::id($id), World::member('ada'), $content ?? World::content());
        $ads->submit(World::id($id), World::member('ada'));
        self::assertNotNull($this->service(AdRepository::class)->get(World::id($id)));
    }

    private function photo(string $ad, string $alt, ?string $contents = null): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'phil-classifieds');

        try {
            if (null === $contents) {
                Images::png($path, 40, 20);
            } else {
                file_put_contents($path, $contents);
            }

            return $this->service(AdPhotos::class)->add(World::id($ad), World::member('ada'), $path, $alt)->photos()[0]->id;
        } finally {
            unlink($path);
        }
    }

    /**
     * A JPEG of 40 × 20 whose EXIF data say it is to be turned a quarter, and where it was taken.
     */
    private function phonePhoto(): string
    {
        ob_start();
        imagejpeg(Images::of(40, 20));
        $jpeg = (string) ob_get_clean();
        $place = "SECRET 45.5,-73.5\0";
        // Two entries, by their tag: the description (0x010E), after the directory, and the orientation (0x0112), 6.
        $tiff = "MM\0*".pack('Nn', 8, 2).pack('nnNN', 0x010E, 2, \strlen($place), 38).pack('nnNnn', 0x0112, 3, 1, 6, 0).pack('N', 0).$place;
        $exif = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', \strlen($exif) + 2).$exif.substr($jpeg, 2);
    }
}
