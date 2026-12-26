<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Infrastructure;

use Closure;
use LogicException;
use Phil\IpAnonymizer\ForgottenSalt;
use Phil\IpAnonymizer\KeyedHash;
use Phil\PodcastBundle\Application\Downloads;
use Phil\PodcastBundle\Application\View\PodcastPage;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Infrastructure\Cache\CachedSalts;
use Phil\PodcastBundle\Infrastructure\Http\EpisodeFileController;
use Phil\PodcastBundle\Infrastructure\Http\FeedController;
use Phil\PodcastBundle\Infrastructure\Http\FileHeaders;
use Phil\PodcastBundle\Infrastructure\Http\PodcastPageController;
use Phil\PodcastBundle\Infrastructure\Http\RoutedPodcastUrls;
use Phil\PodcastBundle\Infrastructure\Http\UserAgentCrawlers;
use Phil\PodcastBundle\Tests\Unit\Fixture\Audio;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\TranscriptFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[CoversClass(EpisodeFileController::class)]
#[CoversClass(FeedController::class)]
#[CoversClass(FileHeaders::class)]
#[CoversClass(PodcastPageController::class)]
#[CoversClass(RoutedPodcastUrls::class)]
final class HttpTest extends WorldTestCase
{
    private const string VTT = "WEBVTT\n\n00:00.000 --> 00:01.000\nHello é\n";

    public function testThePublicFeed(): void
    {
        $this->world->published();
        $response = $this->feeds()(new Request(), 'show');
        self::assertSame([200, 'application/rss+xml; charset=UTF-8', 'max-age=300, public', '*', 'nosniff', null, null], $this->said($response));
        self::assertSame($this->world->feed->write($this->world->podcast()), $response->getContent());

        $again = new Request(server: ['HTTP_IF_NONE_MATCH' => $response->getEtag()]);
        self::assertSame(304, $this->feeds()($again, 'show')->getStatusCode());
        $this->world->episodes->update($this->world->published('two')->id, new EpisodeDetails('Changed'));
        self::assertSame(200, $this->feeds()($again, 'show')->getStatusCode());
        self::assertSame('no-cache, private', $this->feeds(0)(new Request(), 'show')->headers->get('Cache-Control'));
        $this->assertNotFound(fn (): Response => $this->feeds()(new Request(), 'none'));
    }

    public function testAPrivateFeedGoesToItsHolderOnly(): void
    {
        $this->world->reserved();
        $token = $this->world->token();
        $response = $this->feeds()(new Request(), 'show', $token);
        self::assertSame([200, 'application/rss+xml; charset=UTF-8', 'no-cache, private', '*', 'nosniff', 'noindex, nofollow', 'no-referrer'], $this->said($response));
        self::assertStringContainsString('Secret', (string) $response->getContent());
        $this->assertNotFound(fn (): Response => $this->feeds()(new Request(), 'show', strrev($token)));

        $this->world->podcasts->moveTo($this->world->podcast()->id, 'https://new.example/feed');
        self::assertSame(200, $this->feeds()(new Request(), 'show', $token)->getStatusCode(), 'served here still');
        $moved = $this->feeds()(new Request(), 'show');
        self::assertSame([301, 'https://new.example/feed', 'max-age=300, public'], [$moved->getStatusCode(), $moved->headers->get('Location'), $moved->headers->get('Cache-Control')]);
    }

    /**
     * What a visitor may not hear looks like what does not exist, down to its files.
     */
    public function testNothingLeaksOfAnEpisodeThatIsClosed(): void
    {
        $this->world->reserved();
        $this->world->draft('draft');
        $this->world->published('soon', at: '2027-04-01');
        $this->world->episodes->unpublish($this->world->published('withdrawn')->id);

        $token = $this->world->token();
        $wrong = $this->world->token('bob', 'other');

        foreach (['secret', 'draft', 'soon', 'withdrawn'] as $slug) {
            $id = $this->world->episodeRows->bySlug($this->world->podcast()->id, $slug)->id ?? '';
            $this->texts($id);
        }

        foreach ([['secret', null], ['secret', $wrong], ['draft', null], ['draft', $token], ['soon', null], ['soon', $token], ['withdrawn', null], ['withdrawn', $token], ['none', null]] as [$slug, $with]) {
            foreach ($this->files($slug, $with) as $open) {
                $this->assertNotFound($open);
            }
        }

        foreach ($this->files('secret', $token) as $open) {
            self::assertSame([200, 'no-cache, private', '*', 'noindex, nofollow', 'no-referrer'], array_values(array_intersect_key($this->said($open()), [0 => 1, 2 => 1, 3 => 1, 5 => 1, 6 => 1])));
        }

        $this->world->subscriber = true;

        foreach ($this->files('secret', null) as $open) {
            self::assertSame([200, 'no-cache, private', null, 'noindex, nofollow', 'no-referrer'], array_values(array_intersect_key($this->said($open()), [0 => 1, 2 => 1, 3 => 1, 5 => 1, 6 => 1])), 'a cookie opened it: no other origin reads it');
        }
    }

    public function testTheTextsOfAnEpisode(): void
    {
        $id = $this->world->published()->id;
        $files = $this->controller();

        foreach ($this->files('one', null) as $name => $open) {
            if ('audio' !== $name) {
                $this->assertNotFound($open);
            }
        }

        $this->texts($id);
        $chapters = $files->chapters(new Request(), 'show', 'one');
        self::assertSame([200, 'application/json+chapters', 'max-age=300, public', '*', 'nosniff', null, null], $this->said($chapters));
        self::assertJsonStringEqualsJsonString('{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"}]}', (string) $chapters->getContent());

        foreach (['vtt' => ['text/vtt; charset=UTF-8', "WEBVTT\n"], 'srt' => ['application/x-subrip; charset=UTF-8', "1\n"], 'json' => ['application/json', '{']] as $extension => [$type, $start]) {
            $response = $files->transcript(new Request(), 'show', 'one', 'FR', $extension);
            self::assertSame($type, $response->headers->get('Content-Type'));
            self::assertStringStartsWith($start, (string) $response->getContent());
            self::assertSame(304, $files->transcript(new Request(server: ['HTTP_IF_NONE_MATCH' => $response->getEtag()]), 'show', 'one', 'fr', $extension)->getStatusCode());
        }

        $this->assertNotFound(static fn (): Response => $files->transcript(new Request(), 'show', 'one', 'fr', 'html'));
        $this->assertNotFound(static fn (): Response => $files->transcript(new Request(), 'show', 'one', 'en', 'vtt'));
    }

    public function testAnAudioKeptHere(): void
    {
        $id = $this->world->published()->id;
        $this->world->audio->keep($id, $this->world->file(Audio::mp4()), 90_000);
        $response = $this->controller()->audio(self::request('GET'), 'show', 'one');
        self::assertInstanceOf(BinaryFileResponse::class, $response);
        self::assertSame([200, 'audio/mp4', 'no-cache, private', '*', 'nosniff', null, null], $this->said($response));
        self::assertSame(['inline; filename=one.m4a', '"'.hash('xxh128', (string) $this->world->episodes->get($id)?->audio()?->key).'"'], [$response->headers->get('Content-Disposition'), $response->getEtag()]);
        self::assertSame($this->world->directory.'/audio/'.$this->world->kept()[0], $response->getFile()->getPathname());
        self::assertSame(1, $this->counted($id));

        self::assertSame(304, $this->controller()->audio(new Request(server: ['HTTP_IF_NONE_MATCH' => $response->getEtag(), 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Player']), 'show', 'one')->getStatusCode());
        $this->controller()->audio(self::request('HEAD'), 'show', 'one');
        self::assertSame(1, $this->counted($id), 'nothing was sent');
        unlink($this->world->directory.'/audio/'.$this->world->kept()[0]);
        $this->assertNotFound(fn (): Response => $this->controller()->audio(new Request(), 'show', 'one'));
    }

    public function testAnAudioElsewhereIsCountedThenAskedThere(): void
    {
        $id = $this->world->published()->id;
        $response = $this->controller()->audio(self::request('GET'), 'show', 'one');
        self::assertSame([302, 'https://cdn.example/one.mp3', 'no-cache, private'], [$response->getStatusCode(), $response->headers->get('Location'), $response->headers->get('Cache-Control')]);
        self::assertSame(1, $this->counted($id));
        $silent = $this->world->published('silent')->id;
        $this->world->entityManager->getConnection()->update(Episode::TABLE, ['audio_format' => null], ['id' => $silent]);
        $this->world->entityManager->clear();
        $this->assertNotFound(fn (): Response => $this->controller()->audio(new Request(), 'show', 'silent'));
    }

    /**
     * A minute is 960 000 of the 1 440 000 bytes.
     *
     * @return iterable<string, array{string|null, bool}>
     */
    public static function ranges(): iterable
    {
        yield 'none' => [null, true];
        yield 'all of it' => ['bytes=0-', true];
        yield 'two bytes, to learn the size' => ['bytes=0-1', false];
        yield 'just under a minute' => ['bytes=0-959998', false];
        yield 'a minute' => ['bytes=0-959999', true];
        yield 'a minute, in capitals' => ['BYTES=0-1', false];
        yield 'a minute from further on' => ['bytes=480000-', true];
        yield 'less than a minute from further on' => ['bytes=480001-', false];
        yield 'past the end' => ['bytes=480001-99999999999999999999', false];
        yield 'from past the end' => ['bytes=1440001-', false];
        yield 'from far past the end' => ['bytes=99999999999999999999-', false];
        yield 'a minute, its end past the last byte' => ['bytes=480000-1440000', true];
        yield 'the last minute' => ['bytes=-960000', true];
        yield 'the last second' => ['bytes=-959999', false];
        yield 'more than there is, from the end' => ['bytes=-99999999', true];
        yield 'an end before the start: the whole file is sent' => ['bytes=5-2', true];
        yield 'an end at the start' => ['bytes=5-5', false];
        yield 'several parts: the whole file is sent' => ['bytes=0-1,5-6', true];
        yield 'nothing' => ['bytes=-', true];
        yield 'another unit' => ['seconds=0-1', true];
        yield 'words before' => ['x bytes=0-1', true];
    }

    #[DataProvider('ranges')]
    public function testARequestCountsByWhatItAsksFor(?string $range, bool $counts): void
    {
        $id = $this->world->published()->id;
        $this->controller()->audio(self::request('GET', null === $range ? [] : ['HTTP_RANGE' => $range]), 'show', 'one');
        self::assertSame($counts ? 1 : 0, $this->counted($id));
    }

    public function testThePagesAreRenderedInTheLayout(): void
    {
        $this->world->published();
        $this->world->reserved();

        $twig = new Environment(new ArrayLoader(['@PhilPodcast/show.html.twig' => 'show {{ layout }} {{ page.details.title }} {{ page.page }}', '@PhilPodcast/episode.html.twig' => 'episode {{ layout }} {{ page.episode.details.title }}']));
        $pages = new PodcastPageController($this->world->pages, $twig, 'base.html.twig');

        $show = $pages->show(new Request(), 'show');
        self::assertSame(['show base.html.twig The Show 1', null, 'no-cache, private'], [$show->getContent(), $show->headers->get('X-Robots-Tag'), $show->headers->get('Cache-Control')]);
        self::assertSame('episode @PhilPodcast/layout.html.twig One', new PodcastPageController($this->world->pages, $twig)->episode('show', 'one')->getContent());

        foreach ([['page' => '2'], ['page' => '0'], ['page' => 'x'], ['page' => ['1']], ['page' => '100001'], ['page' => '-1']] as $query) {
            $this->assertNotFound(static fn (): Response => $pages->show(new Request($query), 'show'));
        }

        self::assertSame(200, $pages->show(new Request(['page' => '1']), 'show')->getStatusCode());
        $this->assertNotFound(static fn (): Response => $pages->show(new Request(), 'none'));
        $this->assertNotFound(static fn (): Response => $pages->episode('show', 'secret'));
        $this->world->subscriber = true;

        foreach ([$pages->show(new Request(), 'show'), $pages->episode('show', 'secret')] as $private) {
            self::assertSame(['no-store, private', 'noindex, nofollow'], [$private->headers->get('Cache-Control'), $private->headers->get('X-Robots-Tag')]);
        }

        self::assertInstanceOf(PodcastPage::class, $this->world->pages->podcast('show'));
    }

    public function testAnEpisodeWithoutAudioHasNoAddressForIt(): void
    {
        $episode = $this->world->episodes->add($this->world->podcast()->id, 'one', new EpisodeDetails('One'));
        $this->expectExceptionObject(new LogicException('The episode has no audio.'));
        $this->world->urls->audio($this->world->podcast(), $episode);
    }

    private function feeds(int $maxAge = 300): FeedController
    {
        return new FeedController($this->world->gate, $this->world->feed, $maxAge);
    }

    private function controller(): EpisodeFileController
    {
        $salt = new ForgottenSalt(new CachedSalts(new ArrayAdapter()), $this->world->clock);

        return new EpisodeFileController($this->world->gate, $this->world->storage, new Downloads($this->world->log, $this->world->clock, new KeyedHash($salt), new UserAgentCrawlers()), 300);
    }

    /**
     * @return array<string, Closure(): Response>
     */
    private function files(string $slug, ?string $token): array
    {
        $files = $this->controller();
        $open = [
            'audio' => static fn (): Response => $files->audio(self::request('GET'), 'show', $slug, $token),
            'chapters' => static fn (): Response => $files->chapters(new Request(), 'show', $slug, $token),
        ];

        foreach (['vtt', 'srt', 'json'] as $extension) {
            $open[$extension] = static fn (): Response => $files->transcript(new Request(), 'show', $slug, 'fr', $extension, $token);
        }

        return $open;
    }

    private function texts(string $id): void
    {
        $this->world->texts->saveTranscript($id, 'fr', self::VTT, TranscriptFormat::WebVtt);
        $this->world->texts->saveChapters($id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"One"}]}', ChapterFormat::Json);
    }

    /**
     * @param array<string, string> $server
     */
    private static function request(string $method, array $server = []): Request
    {
        return Request::create('/', $method, server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Player', ...$server]);
    }

    private function counted(string $id): int
    {
        return $this->world->log->totals([$id])[$id] ?? 0;
    }

    /**
     * @return array{int, string|null, string|null, string|null, string|null, string|null, string|null}
     */
    private function said(Response $response): array
    {
        $header = $response->headers->get(...);

        return [$response->getStatusCode(), $header('Content-Type'), $header('Cache-Control'), $header('Access-Control-Allow-Origin'), $header('X-Content-Type-Options'), $header('X-Robots-Tag'), $header('Referrer-Policy')];
    }

    /**
     * @param Closure(): Response $open
     */
    private function assertNotFound(Closure $open): void
    {
        try {
            $open();
        } catch (NotFoundHttpException $notFoundHttpException) {
            self::assertSame('', $notFoundHttpException->getMessage(), 'nothing is said of what is closed');

            return;
        }

        self::fail('Something was found.');
    }
}
