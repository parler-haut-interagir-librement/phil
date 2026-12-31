<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Dom\XMLDocument;
use Override;
use Phil\Audio\AudioFormat;
use Phil\DevTools\Testing\QueryBudget;
use Phil\PodcastBundle\Application\Downloads;
use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Application\Episodes;
use Phil\PodcastBundle\Application\EpisodeTexts;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Application\PrivateFeeds;
use Phil\PodcastBundle\Domain\Enum\Audience;
use Phil\PodcastBundle\Domain\Enum\EpisodeType;
use Phil\PodcastBundle\Domain\Enum\ShowType;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\Funding;
use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;
use Phil\PodcastBundle\Infrastructure\Http\PodcastPageController;
use Phil\PodcastBundle\Tests\Functional\App\TestKernel;
use Phil\PodcastBundle\Tests\Unit\Fixture\Audio;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Application\SubjectExport;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use PHPUnit\Framework\Attributes\CoversNamespace;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: its tables, its routes, its pages and its files, over HTTP.
 */
#[CoversNamespace('Phil\PodcastBundle')]
final class PodcastTest extends WebTestCase
{
    use QueryBudget;

    private const string HOSTILE = '<script>alert("x")</script> "\'>';

    private const string VTT = "WEBVTT\n\n00:00.000 --> 00:01.000\n<v Ada>Hello\n\n01:01:01.000 --> 01:01:02.000\nBye\n";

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

    protected function tearDown(): void
    {
        parent::tearDown();
        new Filesystem()->remove(TestKernel::root().'/audio');
    }

    public function testTheTablesAreThoseOfTheMapping(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        self::assertSame([], new SchemaValidator($entityManager)->validateMapping());
        self::assertSame([], new SchemaValidator($entityManager)->getUpdateSchemaList());
    }

    /**
     * Without Twig, the translator, a firewall nor a key.
     */
    public function testTheBundleWithWhatItRequiresOnly(): void
    {
        self::ensureKernelShutdown();
        $this->start('test');
        $this->publish();
        $this->publish('secret', new EpisodeDetails('Secret', audience: Audience::Subscribers));
        self::assertFalse(self::getContainer()->has(PodcastPageController::class));
        self::assertFalse(self::getContainer()->has(PrivateFeeds::class));
        self::assertSame(1, substr_count($this->body('/podcasts/show/feed.xml'), '<item>'));
        self::assertSame(302, $this->get('/podcasts/show/episodes/one/audio.mp3')->getStatusCode());

        foreach (['/episodes/secret/audio.mp3', '/private/'.str_repeat('a', 43).'/feed.xml'] as $closed) {
            self::assertSame(404, $this->get('/podcasts/show'.$closed)->getStatusCode());
        }
    }

    public function testThePageOfAPodcast(): void
    {
        $this->show(new ShowDetails('The Show', "Line\nLine", 'fr-ca', 'Ada', 'https://site.example/c.jpg', [new Category('Arts')], true, website: 'https://site.example/', copyright: '© Ada', funding: [new Funding('https://give.example/', 'Give')], persons: [new Person('Bob', url: 'https://bob.example/'), new Person('Eve', 'custom craft')]));
        $this->publish('one', new EpisodeDetails('One', type: EpisodeType::Bonus, season: 2, number: 3), '2027-03-01');
        $this->publish('two', at: '2027-03-02');
        $this->publish('three', at: '2027-03-03');
        $page = $this->page('/podcasts/show');
        self::assertSame('en', $page->filter('html')->attr('lang'));
        self::assertSame('fr-ca', $page->filter('header')->attr('lang'));
        self::assertSame(['The Show', 'Three', 'Two'], $page->filter('h1, h3')->extract(['_text']));
        self::assertSame(['1:30', '1:30'], $page->filter('article article time[datetime^=P]')->extract(['_text']));
        self::assertSame(['Bob (host)', 'Eve (custom craft)'], $page->filter('.phil-podcast__persons li')->each(static fn (Crawler $one): string => $one->text()));
        self::assertSame(['http://localhost/podcasts/show/feed.xml', 'https://site.example/', 'https://give.example/'], $page->filter('.phil-podcast__links a')->extract(['href']));
        self::assertSame('http://localhost/podcasts/show/feed.xml', $page->filter('link[rel=alternate]')->attr('href'));
        self::assertSame([['/podcasts/show?page=2', 'Older episodes']], $page->filter('nav a')->extract(['href', '_text']));
        $older = $this->client->click($page->filter('nav a')->link());
        self::assertSame(['One'], $older->filter('h3')->extract(['_text']));
        self::assertSame([['/podcasts/show?page=1', 'Newer episodes']], $older->filter('nav a')->extract(['href', '_text']));
        self::assertSame(['Bonus', 'Explicit content'], $older->filter('[data-slot=badge]')->extract(['_text']));
        self::assertSame('March 1, 2027 · Duration: 1:30 · Season 2 · Episode 3 Bonus Explicit content', $older->filter('article article .phil-podcast__facts')->text());
    }

    /**
     * A serial podcast begins with its oldest episode: the way to the newer ones goes the other way.
     */
    public function testThePagesOfASerialPodcast(): void
    {
        $this->show(World::show(type: ShowType::Serial));

        foreach (range(1, 5) as $day) {
            $this->publish('e'.$day, at: '2027-03-0'.$day);
        }

        $first = $this->page('/podcasts/show');
        self::assertSame(['E1', 'E2'], $first->filter('h3')->extract(['_text']));
        self::assertSame([['/podcasts/show?page=2', 'next', 'Newer episodes']], $first->filter('nav a')->extract(['href', 'rel', '_text']));
        self::assertSame([['/podcasts/show?page=1', 'prev', 'Older episodes'], ['/podcasts/show?page=3', 'next', 'Newer episodes']], $this->page('/podcasts/show?page=2')->filter('nav a')->extract(['href', 'rel', '_text']));
    }

    public function testThePageOfAnEpisode(): void
    {
        $id = $this->publish('one', new EpisodeDetails('One', "Notes\nMore", persons: [new Person('Eve', 'guest')]))->id;
        $texts = $this->service(EpisodeTexts::class);

        foreach (['fr-CA', 'zh-Hant', 'en', 'xx-yy'] as $language) {
            $texts->saveTranscript($id, $language, self::VTT, TranscriptFormat::WebVtt);
        }

        $texts->saveChapters($id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"Start"},{"startTime":61.5,"url":"https://more.example/"}]}', ChapterFormat::Json);
        $page = $this->page('/podcasts/show/episodes/one');
        self::assertSame('One – The Show', $page->filter('title')->text());
        self::assertSame('#main', $page->filter('body > a')->attr('href'));
        self::assertCount(1, $page->filter('link[rel=stylesheet][href="/phil-ux/phil-ux.css"]'));
        // AssetMapper, when the application has it, serves the public files of the bundles under a versioned name.
        self::assertMatchesRegularExpression('{^(/assets)?/bundles/philpodcast/podcast(-[\w-]+)?\.css$}', (string) $page->filter('link[rel=stylesheet]')->last()->attr('href'));
        self::assertFileExists(\dirname(__DIR__, 2).'/public/podcast.css');
        self::assertCount(0, $page->filter('style, [style]'), 'a strict content security policy refuses an inline style');
        self::assertSame('http://localhost/podcasts/show/episodes/one', $page->filter('link[rel=canonical]')->attr('href'));
        self::assertSame([['http://localhost/podcasts/show/episodes/one/audio.mp3', 'audio/mpeg']], $page->filter('audio source')->extract(['src', 'type']));
        self::assertSame(['http://localhost/podcasts/show/episodes/one/audio.mp3#t=0', 'http://localhost/podcasts/show/episodes/one/audio.mp3#t=61.5'], $page->filter('.phil-podcast__chapters li > a')->extract(['href']) |> (static fn (array $links): array => array_values(array_filter($links, static fn (mixed $link): bool => \is_string($link) && str_contains($link, '#t=')))));
        self::assertSame(['0:00 Start', '1:01 Chapter 2 (link)'], $page->filter('.phil-podcast__chapters li')->each(static fn (Crawler $one): string => $one->text()));
        self::assertSame(['English: VTT, SRT, JSON', 'French (fr-ca): VTT, SRT, JSON', 'Xx (xx-yy): VTT, SRT, JSON', 'Chinese (zh-hant): VTT, SRT, JSON'], $page->filter('.phil-podcast__transcript-files li')->each(static fn (Crawler $one): string => $one->text()));
        self::assertStringContainsString('0:00 Ada: Hello', $page->filter('.phil-podcast__transcript')->first()->text());
        self::assertStringNotContainsString('phil_podcast.', $page->html());

        $this->client->request('GET', '/podcasts/show/episodes/one', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $french = $this->client->getCrawler();
        self::assertSame('fr', $french->filter('html')->attr('lang'));
        self::assertSame(['Anglais', 'Français (fr-ca)'], \array_slice($french->filter('.phil-podcast__transcript-files li')->each(static fn (Crawler $one): string => (string) preg_replace('/\s*:.*$/su', '', $one->text())), 0, 2));

        foreach ([$page, $french] as $one) {
            foreach ($one->filter('*[aria-labelledby]')->each(static fn (Crawler $labelled): string => (string) $labelled->attr('aria-labelledby')) as $label) {
                self::assertCount(1, $one->filter('[id="'.$label.'"]'));
            }

            $ids = $one->filter('[id]')->each(static fn (Crawler $named): string => (string) $named->attr('id'));
            self::assertSame($ids, array_unique($ids));
        }
    }

    public function testTheRichNotesAreHtmlMadeSafe(): void
    {
        $this->publish('one', new EpisodeDetails('One', 'Plain', richNotes: '<h3>More</h3><p>See <a href="https://ada.example/" onclick="x()">Ada</a> <img src="https://ada.example/a.png" alt="Her dice" style="width:9999px"></p>'.self::HOSTILE));
        $page = $this->page('/podcasts/show/episodes/one');
        $notes = $page->filter('section[aria-labelledby=phil-podcast-notes] .phil-podcast__notes');
        self::assertSame(['en', 'More'], [$notes->attr('lang'), $notes->filter('h3')->text()]);
        self::assertSame([['https://ada.example/', 'Ada']], $notes->filter('a')->extract(['href', '_text']));
        self::assertSame([['https://ada.example/a.png', 'Her dice']], $notes->filter('img')->extract(['src', 'alt']));
        self::assertCount(0, $page->filter('script, [onclick], [style]'));
        self::assertStringNotContainsString('Plain', $page->filter('article')->text());
        self::assertStringContainsString('<content:encoded>&lt;h3&gt;More', $this->body('/podcasts/show/feed.xml'));
    }

    public function testWhatIsWrittenIsNeverMarkup(): void
    {
        $person = new Person(self::HOSTILE);
        $this->show(new ShowDetails(self::HOSTILE, self::HOSTILE, 'en', self::HOSTILE, 'https://site.example/c.jpg', [new Category('Arts')], false, copyright: self::HOSTILE, funding: [new Funding('https://give.example/', self::HOSTILE)], persons: [$person]));
        $id = $this->publish('one', new EpisodeDetails(self::HOSTILE, self::HOSTILE, persons: [$person]))->id;
        $texts = $this->service(EpisodeTexts::class);
        $said = json_encode(['version' => '1.0.0', 'segments' => [['startTime' => 0, 'endTime' => 1, 'speaker' => self::HOSTILE, 'body' => self::HOSTILE]]], \JSON_THROW_ON_ERROR);
        $texts->saveTranscript($id, 'en', $said, TranscriptFormat::Json);
        $texts->saveChapters($id, json_encode(['version' => '1.2.0', 'chapters' => [['startTime' => 0, 'title' => self::HOSTILE]]], \JSON_THROW_ON_ERROR), ChapterFormat::Json);

        foreach (['/podcasts/show', '/podcasts/show/episodes/one'] as $path) {
            $page = $this->page($path);
            self::assertCount(0, $page->filter('script'), $path);
            self::assertStringContainsString('<script>alert(', $page->filter('h1')->text());
            self::assertStringNotContainsString('<script', $page->html());
        }

        $feed = $this->body('/podcasts/show/feed.xml');
        self::assertStringNotContainsString('<script', $feed);
        self::assertSame('rss', XMLDocument::createFromString($feed)->documentElement?->localName);
    }

    /**
     * What a visitor may not hear answers like what does not exist: neither its status nor its body tells them apart.
     */
    public function testNothingTellsOfAClosedEpisode(): void
    {
        // The page of an error is that of production: the debug one repeats the address and the code.
        self::ensureKernelShutdown();
        new Filesystem()->remove(TestKernel::root().'/cache/full');
        $this->start('full', false);
        $this->publish();
        $texts = $this->service(EpisodeTexts::class);
        $secret = $this->publish('hidden-members', new EpisodeDetails('Hidden members', audience: Audience::Subscribers));
        $draft = $this->publish('hidden-draft', publish: false);
        $soon = $this->publish('hidden-soon', at: '2027-04-01');
        $withdrawn = $this->publish('hidden-withdrawn');
        $this->service(Episodes::class)->unpublish($withdrawn->id);

        foreach ([$secret, $draft, $soon, $withdrawn] as $episode) {
            $texts->saveTranscript($episode->id, 'en', self::VTT, TranscriptFormat::WebVtt);
            $texts->saveChapters($episode->id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"}]}', ChapterFormat::Json);
        }

        foreach (['', '/audio.mp3', '/chapters.json', '/transcript.en.vtt', '/transcript.en.srt', '/transcript.en.json'] as $file) {
            $none = $this->get('/podcasts/show/episodes/none'.$file);
            self::assertSame(404, $none->getStatusCode());

            foreach ([$secret, $draft, $soon, $withdrawn] as $episode) {
                $closed = $this->get('/podcasts/show/episodes/'.$episode->slug.$file);
                self::assertSame([404, $none->getContent()], [$closed->getStatusCode(), $closed->getContent()], $episode->slug.$file);
                self::assertSame($none->headers->get('Cache-Control'), $closed->headers->get('Cache-Control'));
            }
        }

        foreach (['/podcasts/show', '/podcasts/show/feed.xml'] as $path) {
            self::assertDoesNotMatchRegularExpression('/hidden/i', $this->body($path));
        }
    }

    public function testASubscriberHearsTheReservedEpisodes(): void
    {
        $this->publish('secret', new EpisodeDetails('Secret', audience: Audience::Subscribers));

        foreach (['bob' => ['ROLE_USER', 404], 'ada' => ['ROLE_SUBSCRIBER', 200]] as $name => [$role, $status]) {
            $this->client->loginUser(new InMemoryUser($name, 'unused', [$role]));

            foreach (['', '/audio.mp3'] as $file) {
                $response = $this->get('/podcasts/show/episodes/secret'.$file);
                self::assertSame($status, $response->getStatusCode(), $role.$file);
                self::assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
                self::assertFalse($response->headers->has('Access-Control-Allow-Origin'));
            }
        }

        self::assertStringContainsString('no-store', (string) $this->get('/podcasts/show')->headers->get('Cache-Control'));
        self::assertStringNotContainsString('Secret', $this->body('/podcasts/show/feed.xml'), 'the public feed is the same for everyone');
        self::assertStringContainsString('public', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testThePrivateFeedOfASubscriber(): void
    {
        $episode = $this->publish('secret', new EpisodeDetails('Secret', audience: Audience::Subscribers));
        $this->service(EpisodeTexts::class)->saveTranscript($episode->id, 'en', self::VTT, TranscriptFormat::WebVtt);
        $show = $this->show()->id;
        $feeds = $this->service(PrivateFeeds::class);
        $address = $feeds->issue($show, 'ada')->url;
        $token = basename(\dirname($address));
        $response = $this->get($address);
        self::assertSame([200, 'no-referrer', 'noindex, nofollow'], [$response->getStatusCode(), $response->headers->get('Referrer-Policy'), $response->headers->get('X-Robots-Tag')]);
        self::assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
        $feed = new Crawler();
        $feed->addXmlContent((string) $response->getContent());

        $inside = [(string) $feed->filterXPath('//enclosure')->attr('url'), ...$feed->filterXPath('//podcast:transcript')->extract(['url'])];
        self::assertCount(4, $inside);

        foreach ($inside as $file) {
            self::assertIsString($file);
            self::assertStringContainsString('/private/'.$token.'/', $file);
            self::assertSame(200, $this->get($file)->getStatusCode(), $file);
        }

        self::assertStringNotContainsString($token, json_encode($this->service(EntityManagerInterface::class)->getConnection()->fetchAllAssociative('SELECT * FROM '.PrivateFeed::TABLE), \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE));
        $other = basename(\dirname($feeds->issue($this->show(slug: 'other')->id, 'ada')->url));
        $again = $feeds->issue($show, 'ada')->url;

        foreach ([$address, str_replace($token, $other, $address), str_replace($token, 'short', $address), str_replace($token, str_repeat('a', 43), $address), ...$inside] as $closed) {
            self::assertIsString($closed);
            self::assertSame(404, $this->get($closed)->getStatusCode(), $closed);
        }

        self::assertSame(200, $this->get($again)->getStatusCode());
        self::assertTrue($feeds->revoke($show, 'ada'));
        self::assertSame(404, $this->get($again)->getStatusCode());
    }

    public function testAnAudioFileByParts(): void
    {
        $episode = $this->publish('kept', kept: true);
        $path = '/podcasts/show/episodes/kept/audio.mp3';
        $content = Audio::mp3();
        $whole = $this->get($path);
        self::assertSame([200, 'bytes', (string) \strlen($content), 'audio/mpeg'], [$whole->getStatusCode(), $whole->headers->get('Accept-Ranges'), $whole->headers->get('Content-Length'), $whole->headers->get('Content-Type')]);
        self::assertSame($content, $this->client->getInternalResponse()->getContent());
        $etag = (string) $whole->getEtag();

        foreach ([[['HTTP_RANGE' => 'bytes=0-1'], 206, 'bytes 0-1/'], [['HTTP_RANGE' => 'bytes=0-1', 'HTTP_IF_RANGE' => $etag], 206, 'bytes 0-1/'], [['HTTP_RANGE' => 'bytes=0-1', 'HTTP_IF_RANGE' => '"old"'], 200, null], [['HTTP_RANGE' => 'bytes=9999999-'], 416, 'bytes */'], [['HTTP_IF_NONE_MATCH' => $etag], 304, null]] as [$headers, $status, $range]) {
            $response = $this->get($path, $headers);
            self::assertSame([$status, null === $range ? null : $range.\strlen($content)], [$response->getStatusCode(), $response->headers->get('Content-Range')]);
        }

        $this->client->request('HEAD', $path);
        self::assertSame([200, ''], [$this->client->getResponse()->getStatusCode(), $this->client->getInternalResponse()->getContent()]);
        self::assertSame([$episode->id => 1], $this->service(Downloads::class)->totals([$episode->id]), 'one listener, one day');
        $this->get($path, ['REMOTE_ADDR' => '203.0.113.99']);
        $this->get($path, ['HTTP_USER_AGENT' => 'Googlebot/2.1', 'REMOTE_ADDR' => '203.0.113.100']);
        self::assertSame([$episode->id => 2], $this->service(Downloads::class)->totals([$episode->id]));
    }

    public function testTheFeedCostsTheSameWhateverItHolds(): void
    {
        $this->publish();
        self::assertSame(200, $this->get('/podcasts/show/feed.xml')->getStatusCode());

        foreach (range(1, 12) as $number) {
            $episode = $this->publish('e'.$number);
            $this->service(EpisodeTexts::class)->saveTranscript($episode->id, 'en', self::VTT, TranscriptFormat::WebVtt);
        }

        $this->assertQueryBudget(5, fn (): Response => $this->get('/podcasts/show/feed.xml'));
        self::assertSame(13, substr_count((string) $this->client->getResponse()->getContent(), '<item>'));
        $this->assertQueryBudget(4, fn (): Response => $this->get('/podcasts/show'));
        $this->assertQueryBudget(5, fn (): Response => $this->get('/podcasts/show/episodes/e1'));
    }

    public function testThePrivacyRequests(): void
    {
        $show = $this->show()->id;
        $this->service(PrivateFeeds::class)->issue($show, 'ada');
        $this->service(PrivateFeeds::class)->issue($show, 'bob');
        $export = $this->service(SubjectExport::class)->export(DataSubject::fromString('ada'));
        self::assertStringContainsString($show, json_encode($export, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('bob', json_encode($export, \JSON_THROW_ON_ERROR));
    }

    public function testTheCommands(): void
    {
        $this->publish();
        $application = new Application($this->client->getKernel());

        foreach (['phil:podcast:purge' => [], 'phil:podcast:check' => ['slug' => 'show'], 'lint:container' => []] as $name => $arguments) {
            $tester = new CommandTester($application->find($name));
            self::assertSame(0, $tester->execute($arguments), $tester->getDisplay());
        }
    }

    /**
     * Except the rich notes, which are safe HTML.
     */
    public function testTheTemplatesEscapeEverythingElse(): void
    {
        $templates = glob(\dirname(__DIR__, 2).'/templates/*.twig');
        self::assertIsArray($templates);
        self::assertNotSame([], $templates);

        foreach ($templates as $template) {
            self::assertDoesNotMatchRegularExpression('/\|\s*raw|autoescape/', str_replace('{{ episode.details.richNotes|raw }}', '', (string) file_get_contents($template)), $template);
        }
    }

    private function start(string $environment, bool $debug = true): void
    {
        $this->client = self::createClient(['environment' => $environment, 'debug' => $debug], ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Player', 'HTTP_ACCEPT_LANGUAGE' => 'en']);
        $kernel = $this->client->getKernel();
        $this->assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
        $cache = self::getContainer()->get('cache.app');
        self::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
        $this->client->disableReboot();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    private function show(?ShowDetails $details = null, string $slug = 'show'): Podcast
    {
        $podcasts = $this->service(Podcasts::class);

        return $podcasts->bySlug($slug) ?? $podcasts->create($slug, $details ?? World::show());
    }

    private function publish(string $slug = 'one', ?EpisodeDetails $details = null, ?string $at = null, bool $publish = true, bool $kept = false): Episode
    {
        $details ??= new EpisodeDetails(ucfirst($slug));
        $episodes = $this->service(Episodes::class);
        $audio = $this->service(EpisodeAudio::class);
        $episode = $episodes->add($this->show()->id, $slug, $details);

        if ($kept || Audience::Subscribers === $details->audience) {
            $file = new Filesystem()->tempnam(sys_get_temp_dir(), 'phil-podcast-bundle-test-');
            new Filesystem()->dumpFile($file, Audio::mp3());
            $audio->keep($episode->id, $file, 90_000);
            new Filesystem()->remove($file);
        } else {
            $audio->link($episode->id, 'https://cdn.example/'.$slug.'.mp3', AudioFormat::Mp3, 1_440_000, 90_000);
        }

        return $publish ? $episodes->publish($episode->id, null === $at ? null : new DateTimeImmutable($at.' UTC')) : $episode;
    }

    /**
     * @param array<string, string> $headers
     */
    private function get(string $path, array $headers = []): Response
    {
        $this->client->request('GET', $path, server: $headers);

        return $this->client->getResponse();
    }

    private function body(string $path): string
    {
        $response = $this->get($path);
        self::assertSame(200, $response->getStatusCode(), $path);

        return (string) $response->getContent();
    }

    private function page(string $path): Crawler
    {
        $this->body($path);

        return $this->client->getCrawler();
    }
}
