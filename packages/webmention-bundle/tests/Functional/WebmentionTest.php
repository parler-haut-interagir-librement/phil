<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Functional;

use Override;
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Application\MentionThread;
use Phil\WebmentionBundle\Application\Sending\Sender;
use Phil\WebmentionBundle\Application\Sending\SendOutcome;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Infrastructure\Doctrine\MentionTables;
use Phil\WebmentionBundle\PhilWebmentionBundle;
use Phil\WebmentionBundle\Tests\Functional\App\OtherSites;
use Phil\WebmentionBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(PhilWebmentionBundle::class)]
final class WebmentionTest extends WebTestCase
{
    private const string TARGET = 'http://localhost/post';

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $kernel = $this->client->getKernel();
        $this->assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
        OtherSites::reset();
    }

    private function send(string $source, string $target = self::TARGET): int
    {
        $this->client->request('POST', '/webmention/', server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], content: http_build_query(['source' => $source, 'target' => $target]));

        return $this->client->getResponse()->getStatusCode();
    }

    private function verify(string $command = 'phil:webmention:verify'): string
    {
        $kernel = $this->client->getKernel();
        $tester = new CommandTester(new Application($kernel)->find($command));
        $tester->execute([]);

        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    private function mentions(): Mentions
    {
        $mentions = self::getContainer()->get(Mentions::class);
        $this->assertInstanceOf(Mentions::class, $mentions);

        return $mentions;
    }

    public function testAMentionIsReceivedVerifiedAndModerated(): void
    {
        OtherSites::$pages['GET https://source.example/notes/1'] = new MockResponse('<article class="h-entry"><a class="p-author h-card" href="/">Ada</a><a class="u-in-reply-to" href="http://localhost/post">re</a><p class="e-content">Hello</p></article>', ['response_headers' => ['Content-Type' => 'text/html']]);
        OtherSites::$pages['GET https://friend.example/like'] = new MockResponse('<div class="h-entry"><a class="u-like-of" href="http://localhost/post">♥</a></div>', ['response_headers' => ['Content-Type' => 'text/html']]);

        self::assertSame(202, $this->send('https://source.example/notes/1'));
        self::assertSame(202, $this->send('https://friend.example/like'));
        self::assertSame(400, $this->send('https://source.example/notes/1', 'https://example.com/post'));
        $kernel = $this->client->getKernel();
        $this->assertInstanceOf(TestKernel::class, $kernel);
        self::assertEquals(2, $kernel->connection()->fetchOne('SELECT COUNT(*) FROM '.MentionTables::MENTIONS.' WHERE due = ?', [true], ['boolean']));

        self::assertStringContainsString('2 mentions verified, approved: 1, held: 1.', $this->verify());

        $shown = $this->mentions()->shownFor(self::TARGET);
        self::assertSame(['https://friend.example/like'], array_map(static fn (Mention $mention): string => $mention->source->toString(), $shown));
        self::assertSame(MentionKind::Like, $shown[0]->kind);

        $held = $this->mentions()->held(10);
        self::assertCount(1, $held);
        self::assertSame(MentionKind::Reply, $held[0]->kind);
        self::assertSame('Ada', $held[0]->author?->name);
        self::assertSame('Hello', $held[0]->content);

        self::assertSame(MentionStatus::Approved, $this->mentions()->decide($held[0]->id, true)?->status);
        self::assertCount(2, $this->mentions()->shownFor(self::TARGET));

        OtherSites::$pages['GET https://source.example/notes/1'] = new MockResponse('', ['http_code' => 410]);
        self::assertSame(202, $this->send('https://source.example/notes/1'));
        self::assertStringContainsString('1 mentions verified, gone: 1.', $this->verify());
        self::assertCount(1, $this->mentions()->shownFor(self::TARGET));
    }

    public function testARepliedReplyJoinsItsParentAndTheDiscardedArePurged(): void
    {
        $html = ['response_headers' => ['Content-Type' => 'text/html']];
        OtherSites::$pages['GET https://friend.example/child'] = new MockResponse('<div class="h-entry"><a class="u-in-reply-to" href="https://friend.example/parent">re</a> <a href="http://localhost/post">post</a></div>', $html);
        OtherSites::$pages['GET https://friend.example/parent'] = new MockResponse('<div class="h-entry"><a class="u-in-reply-to" href="http://localhost/post">re</a></div>', $html);

        self::assertSame(202, $this->send('https://friend.example/child'));
        self::assertSame(202, $this->send('https://source.example/missing'));
        self::assertStringContainsString('2 mentions verified, approved: 1, rejected: 1.', $this->verify());
        self::assertSame(202, $this->send('https://friend.example/parent'));
        $this->verify();

        $threads = $this->mentions()->threadsFor(self::TARGET);
        self::assertCount(1, $threads);
        self::assertSame('https://friend.example/parent', $threads[0]->mention->source->toString());
        self::assertSame(['https://friend.example/child'], array_map(static fn (MentionThread $reply): string => $reply->mention->source->toString(), $threads[0]->replies));

        self::assertStringContainsString('0 mentions erased.', $this->verify('phil:webmention:purge'));
        $clock = self::getContainer()->get('clock');
        $this->assertInstanceOf(MockClock::class, $clock);
        $clock->modify('+31 days');
        self::assertStringContainsString('1 mentions erased.', $this->verify('phil:webmention:purge'));
    }

    public function testThePagesNameTheEndpoint(): void
    {
        $this->client->request('GET', '/post');

        self::assertResponseIsSuccessful();
        self::assertSame('<http://localhost/webmention/>; rel="webmention"', $this->client->getResponse()->headers->get('Link'));
    }

    public function testTheEndpointTakesOnlyAPost(): void
    {
        $this->client->request('GET', '/webmention/');

        self::assertResponseStatusCodeSame(405);
    }

    public function testAContentTellsItsTargets(): void
    {
        OtherSites::$pages['GET https://example.com/post'] = new MockResponse('<link rel="webmention" href="https://endpoint.example/wm">', ['response_headers' => ['Content-Type' => 'text/html']]);
        OtherSites::$pages['POST https://endpoint.example/wm'] = new MockResponse('', ['http_code' => 202]);
        $sender = self::getContainer()->get(Sender::class);
        $this->assertInstanceOf(Sender::class, $sender);

        $results = $sender->sendFor(Url::fromString('https://source.example/mine'), '<a href="https://example.com/post">a</a>');

        self::assertSame(SendOutcome::Accepted, $results[0]->outcome);
        self::assertSame(['POST', 'https://endpoint.example/wm', 'source=https%3A%2F%2Fsource.example%2Fmine&target=https%3A%2F%2Fexample.com%2Fpost'], OtherSites::$requests[1]);
    }
}
