<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application;

use Closure;
use LogicException;
use Phil\SafeHttp\SafeHttpClient;
use Phil\WebmentionBundle\Application\Event\MentionHeld;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Application\MentionEvents;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Application\TrustedSources;
use Phil\WebmentionBundle\Application\Verifier;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\RecordedEvents;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(Verifier::class)]
#[CoversClass(TrustedSources::class)]
final class VerifierTest extends TestCase
{
    private const string LINKING = '<div class="h-entry"><a class="u-in-reply-to" href="https://example.com/post">re</a><p class="e-content">Hello</p></div>';

    private InMemoryMentionStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
    }

    private function verifier(SafeHttpClient $client, TrustedSources $approval = new TrustedSources()): Verifier
    {
        return new Verifier($this->store, $client, $approval, new MockClock(Web::at('2026-12-05 11:00:00')));
    }

    private function saved(Mention $mention): Mention
    {
        $this->store->save($mention);

        return $mention;
    }

    public function testALinkingSourceIsHeldWithItsFacts(): void
    {
        $requests = [];
        $client = Web::client(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['headers'] ?? []];

            return Web::html(self::LINKING);
        });

        $verified = $this->verifier($client)->verify($this->saved(Web::mention()));

        self::assertSame(MentionStatus::Held, $verified->status);
        self::assertFalse($verified->due);
        self::assertSame(MentionKind::Reply, $verified->kind);
        self::assertSame('Hello', $verified->content);
        self::assertEquals(Web::at('2026-12-05 11:00:00'), $verified->verifiedAt);
        self::assertSame($verified, $this->store->find(Web::ID));
        self::assertSame('GET', $requests[0][0]);
        self::assertSame(Web::SOURCE, $requests[0][1]);
        self::assertSame(['Accept: '.Verifier::ACCEPT], array_values(array_filter((array) $requests[0][2], static fn (mixed $header): bool => \is_string($header) && str_starts_with($header, 'Accept:'))));
    }

    public function testATrustedSourceIsApproved(): void
    {
        $verified = $this->verifier(Web::client([Web::html(self::LINKING)]), new TrustedSources(['source.example']))->verify($this->saved(Web::mention()));

        self::assertSame(MentionStatus::Approved, $verified->status);
    }

    public function testATrustedSourceRedirectingToAnotherDomainIsHeld(): void
    {
        $client = Web::client([
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://other.example/notes/1']]),
            Web::html(self::LINKING),
        ]);

        $verified = $this->verifier($client, new TrustedSources(['source.example']))->verify($this->saved(Web::mention()));

        self::assertSame(MentionStatus::Held, $verified->status);
        self::assertSame(Web::SOURCE, $verified->source->toString());
        self::assertSame('Hello', $verified->content);
    }

    public function testATrustedSourceRedirectingWithinItsDomainIsApproved(): void
    {
        $client = Web::client([
            new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location' => 'https://www.source.example/notes/1']]),
            Web::html(self::LINKING),
        ]);

        self::assertSame(MentionStatus::Approved, $this->verifier($client, new TrustedSources(['source.example']))->verify($this->saved(Web::mention()))->status);
    }

    public function testAnUntrustedSourceRedirectingToATrustedDomainIsHeld(): void
    {
        $client = Web::client([
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://source.example/notes/1']]),
            Web::html(self::LINKING),
        ]);

        self::assertSame(MentionStatus::Held, $this->verifier($client, new TrustedSources(['source.example']))->verify($this->saved(Web::mention('https://other.example/notes/1')))->status);
    }

    public function testAPlainTextSourceIsRead(): void
    {
        $verified = $this->verifier(Web::client([new MockResponse('See https://example.com/post', ['response_headers' => ['Content-Type' => 'text/plain']])]))->verify($this->saved(Web::mention()));

        self::assertSame(MentionStatus::Held, $verified->status);
    }

    public function testTheLinksAreResolvedAgainstTheAddressThatAnswered(): void
    {
        $client = Web::client([
            new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location' => 'https://example.com/notes/1']]),
            Web::html('<a href="../post">post</a>'),
        ]);

        self::assertSame(MentionStatus::Held, $this->verifier($client)->verify($this->saved(Web::mention()))->status);
    }

    public function testAnImageIsNotRead(): void
    {
        $verified = $this->verifier(Web::client([new MockResponse('https://example.com/post', ['response_headers' => ['Content-Type' => 'image/png']])]))->verify($this->saved(Web::mention()));

        self::assertSame(MentionStatus::Rejected, $verified->status);
    }

    public function testASourceWithoutTheLinkIsRejected(): void
    {
        $verified = $this->verifier(Web::client([Web::html('<a href="https://example.com/">home</a>')]))->verify($this->saved(Web::mention()));

        self::assertSame(MentionStatus::Rejected, $verified->status);
        self::assertEquals(Web::at('2026-12-05 11:00:00'), $verified->verifiedAt);
        self::assertSame($verified, $this->store->find(Web::ID));
    }

    public function testADeletedSourceIsGone(): void
    {
        $shown = Web::mention()->verified(MentionKind::Mention, null, '', null, true, Web::at())->resent();

        self::assertSame(MentionStatus::Gone, $this->verifier(Web::client([Web::html('', 410)]))->verify($this->saved($shown))->status);
        self::assertSame(MentionStatus::Gone, $this->verifier(Web::client([Web::html('', 410)]))->verify($this->saved(Web::mention()))->status);
    }

    #[TestWith([404])]
    #[TestWith([500])]
    #[TestWith([302])]
    #[TestWith([199])]
    public function testAnErrorKeepsAVerifiedMention(int $status): void
    {
        $shown = Web::mention()->verified(MentionKind::Mention, null, 'kept', null, true, Web::at())->resent();
        $headers = 302 === $status ? ['Location' => 'http://10.0.0.1/'] : [];

        $kept = $this->verifier(Web::client([Web::html(self::LINKING, $status, $headers)]))->verify($this->saved($shown));

        self::assertSame(MentionStatus::Approved, $kept->status);
        self::assertSame('kept', $kept->content);
        self::assertFalse($kept->due);
        self::assertSame(MentionStatus::Rejected, $this->verifier(Web::client([Web::html(self::LINKING, $status, $headers)]))->verify($this->saved(Web::mention()))->status);
    }

    public function testAPrivateSourceIsNeverRead(): void
    {
        $client = Web::client(static fn (): MockResponse => throw new LogicException('The private address was read.'));

        self::assertSame(MentionStatus::Rejected, $this->verifier($client)->verify($this->saved(Web::mention('https://private.example/')))->status);
    }

    public function testTheMentionsDueAreVerifiedTheOldestFirst(): void
    {
        $this->store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32), time: '2026-12-05 10:02:00'));
        $this->store->save(Web::mention('https://source.example/1', id: str_repeat('a', 32), time: '2026-12-05 10:01:00'));
        $this->store->save(Web::mention('https://source.example/3', id: str_repeat('c', 32), time: '2026-12-05 10:03:00'));

        $read = [];
        $client = Web::client(static function (string $method, string $url) use (&$read): MockResponse {
            $read[] = $url;

            return Web::html(self::LINKING);
        });

        $verified = $this->verifier($client)->verifyDue(2);

        self::assertSame(['https://source.example/1', 'https://source.example/2'], $read);
        self::assertSame([str_repeat('a', 32), str_repeat('b', 32)], array_map(static fn (Mention $mention): string => $mention->id, $verified));
        self::assertSame(1, $this->store->countDue());
        self::assertCount(1, $this->verifier($client)->verifyDue(10));
        self::assertSame([], $this->verifier($client)->verifyDue(10));
    }

    public function testAllMentionsCanBeApproved(): void
    {
        self::assertTrue(new TrustedSources([], true)->approves(Web::mention()));
        self::assertTrue(new TrustedSources(['example.org', 'example'])->approves(Web::mention()));
        self::assertFalse(new TrustedSources(['other.example'])->approves(Web::mention()));
        self::assertFalse(new TrustedSources()->approves(Web::mention()));
    }

    public function testTheParentOfAReplyIsKept(): void
    {
        $page = '<div class="h-entry"><a class="u-in-reply-to" href="https://other.example/notes/9">parent</a><a href="https://example.com/post">post</a></div>';
        $verified = $this->verifier(Web::client([Web::html($page)]))->verify($this->saved(Web::mention()));

        self::assertSame(MentionKind::Reply, $verified->kind);
        self::assertSame('https://other.example/notes/9', $verified->replyTo?->toString());
    }

    public function testAPageThatWouldExhaustTheMemoryIsRejectedWithoutBeingRead(): void
    {
        $this->store->save(Web::mention());

        $verified = $this->verifier(Web::client([Web::html(Web::costlyPage('<a href="https://example.com/post">post</a>'))]))->verifyDue(1);

        self::assertCount(1, $verified);
        self::assertSame(MentionStatus::Rejected, $verified[0]->status);
        self::assertSame(0, $this->store->countDue());
    }

    /**
     * The process dies while the source is read, which an exception the verifier does not catch stands for.
     */
    private function interruptedAt(string $time): void
    {
        $client = Web::client(static fn (): MockResponse => throw new LogicException('The process died.'));

        try {
            new Verifier($this->store, $client, new TrustedSources(), new MockClock(Web::at($time)))->verifyDue(1);
            self::fail('The source was not read.');
        } catch (LogicException) {
        }
    }

    public function testAMentionWhoseVerificationWasInterruptedPassesBehindTheOthers(): void
    {
        $this->store->save(Web::mention('https://source.example/1', id: str_repeat('a', 32), time: '2026-12-05 10:01:00'));
        $this->store->save(Web::mention('https://source.example/2', id: str_repeat('b', 32), time: '2026-12-05 10:02:00'));
        $this->interruptedAt('2026-12-05 10:55:00');

        $verified = $this->verifier(Web::client(static fn (): MockResponse => Web::html(self::LINKING)))->verifyDue(1);

        self::assertSame([str_repeat('b', 32)], array_map(static fn (Mention $mention): string => $mention->id, $verified));
        self::assertTrue($this->store->find(str_repeat('a', 32))?->due);
    }

    public function testAMentionInterruptedThreeTimesIsRejectedWithoutBeingRead(): void
    {
        $this->store->save(Web::mention());

        foreach (['10:00:00', '10:10:00', '10:20:00'] as $time) {
            $this->interruptedAt('2026-12-05 '.$time);
        }

        $verified = $this->verifier(Web::client(static fn (): MockResponse => throw new LogicException('The source was read again.')))->verifyDue(1);

        self::assertCount(1, $verified);
        self::assertSame(MentionStatus::Rejected, $verified[0]->status);
        self::assertSame(0, $this->store->countDue());
    }

    public function testAMentionInterruptedTwiceIsReadAgain(): void
    {
        $this->store->save(Web::mention());
        $this->interruptedAt('2026-12-05 10:00:00');
        $this->interruptedAt('2026-12-05 10:10:00');

        self::assertSame(MentionStatus::Held, $this->verifier(Web::client([Web::html(self::LINKING)]))->verifyDue(1)[0]->status);
    }

    #[TestWith(['2026-12-05 10:55:01', 0])]
    #[TestWith(['2026-12-05 10:55:00', 1])]
    public function testAMentionAnotherProcessIsVerifyingIsLeftToIt(string $started, int $verified): void
    {
        $this->store->save(Web::mention());
        $this->interruptedAt($started);

        self::assertCount($verified, $this->verifier(Web::client([Web::html(self::LINKING)]))->verifyDue(10));
        self::assertSame(1 - $verified, $this->store->countDue());
    }

    /**
     * A source that answers once a moderator did something meanwhile.
     *
     * @param Closure(Mentions): mixed $meanwhile
     */
    private function answersAfter(Closure $meanwhile, MockResponse $response, RecordedEvents $recorded = new RecordedEvents()): Verifier
    {
        $client = Web::client(function () use ($meanwhile, $response): MockResponse {
            $meanwhile(new Mentions($this->store));

            return $response;
        });

        return new Verifier($this->store, $client, new TrustedSources([], true), new MockClock(Web::at('2026-12-05 11:00:00')), new MentionEvents($recorded));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function answers(): iterable
    {
        yield 'the link' => [Web::html(self::LINKING)];
        yield 'no link' => [Web::html('')];
        yield 'deleted' => [Web::html('', 410)];
        yield 'an error' => [Web::html('', 500)];
    }

    #[DataProvider('answers')]
    public function testAMentionRefusedWhileItsSourceIsReadStaysRefused(MockResponse $response): void
    {
        $recorded = new RecordedEvents();
        $shown = Web::mention()->verified(MentionKind::Mention, null, '', null, true, Web::at())->resent();

        $verified = $this->answersAfter(static fn (Mentions $mentions): ?Mention => $mentions->decide(Web::ID, false), $response, $recorded)->verify($this->saved($shown));

        self::assertSame(MentionStatus::Refused, $verified->status);
        self::assertFalse($verified->due);
        self::assertSame($verified, $this->store->find(Web::ID));
        self::assertSame([], $recorded->events, 'the refusal told the withdrawal already');
    }

    #[DataProvider('answers')]
    public function testAMentionErasedWhileItsSourceIsReadStaysErased(MockResponse $response): void
    {
        $recorded = new RecordedEvents();
        $this->saved(Web::mention());

        $verified = $this->answersAfter(static fn (Mentions $mentions): null => $mentions->forget(Web::ID), $response, $recorded)->verifyDue(1);

        self::assertSame([], $verified);
        self::assertNull($this->store->find(Web::ID));
        self::assertSame([], $recorded->events);
    }

    public function testAChangeOfStatusIsTold(): void
    {
        $recorded = new RecordedEvents();
        $verifier = new Verifier($this->store, Web::client([Web::html(self::LINKING), Web::html('', 410)]), new TrustedSources(), new MockClock(Web::at()), new MentionEvents($recorded));

        $held = $verifier->verify($this->saved(Web::mention()));
        $shown = $held->decided(true);
        $gone = $verifier->verify($this->saved($shown->resent()));

        self::assertEquals([new MentionHeld($held), new MentionWithdrawn($shown->resent())], $recorded->events);
        self::assertSame($gone, $this->store->find(Web::ID));
    }
}
