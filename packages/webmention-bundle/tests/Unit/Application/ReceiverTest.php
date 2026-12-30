<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application;

use Phil\WebmentionBundle\Application\HostTargetPolicy;
use Phil\WebmentionBundle\Application\Receiver;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Exception\MentionRefused;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Receiver::class)]
#[CoversClass(HostTargetPolicy::class)]
final class ReceiverTest extends TestCase
{
    private InMemoryMentionStore $store;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
        $this->clock = new MockClock(Web::at());
    }

    /**
     * @param positive-int $maxDue
     */
    private function receiver(int $maxDue = 10): Receiver
    {
        return new Receiver($this->store, new HostTargetPolicy(['EXAMPLE.com', 'localhost']), $this->clock, $maxDue);
    }

    public function testAMentionIsKeptDue(): void
    {
        $mention = $this->receiver()->receive(Web::SOURCE, Web::TARGET);

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $mention->id);
        self::assertSame(MentionStatus::Pending, $mention->status);
        self::assertTrue($mention->due);
        self::assertEquals(Web::at(), $mention->receivedAt);
        self::assertEquals($mention, $this->store->find($mention->id));
        self::assertNotSame($mention->id, $this->receiver()->receive(Web::SOURCE, 'https://example.com/other')->id);
    }

    public function testALocalTargetIsAccepted(): void
    {
        self::assertSame('http://localhost:8000/post', $this->receiver()->receive(Web::SOURCE, 'http://localhost:8000/post')->target->toString());
    }

    /**
     * @return iterable<string, array{?string, ?string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no source' => [null, Web::TARGET, 'The parameter "source" is missing.'];
        yield 'empty source' => ['', Web::TARGET, 'The parameter "source" is missing.'];
        yield 'no target' => [Web::SOURCE, null, 'The parameter "target" is missing.'];
        yield 'empty target' => [Web::SOURCE, '', 'The parameter "target" is missing.'];
        yield 'bad source' => ['ftp://source.example/', Web::TARGET, 'The source is not a public http or https address.'];
        yield 'local source' => ['http://localhost/', Web::TARGET, 'The source is not a public http or https address.'];
        yield 'bad target' => [Web::SOURCE, 'http://10.0.0.1/', 'The target is not a public http or https address.'];
        yield 'same' => ['https://example.com/post#a', 'https://example.com/post#b', 'The source and the target are the same address.'];
        yield 'unknown target' => [Web::SOURCE, 'https://www.example.com/post', 'The target is not a page of this site that accepts mentions.'];
    }

    #[DataProvider('refused')]
    public function testAWrongRequestIsRefused(?string $source, ?string $target, string $reason): void
    {
        try {
            $this->receiver()->receive($source, $target);
            self::fail('The request was accepted.');
        } catch (MentionRefused $mentionRefused) {
            self::assertSame($reason, $mentionRefused->getMessage());
            self::assertFalse($mentionRefused->tooMany);
        }

        self::assertSame(0, $this->store->countDue());
    }

    public function testAPairSentAgainIsDueAgain(): void
    {
        $first = $this->receiver()->receive(Web::SOURCE, Web::TARGET);
        $verified = $first->verified(MentionKind::Like, null, 'x', null, true, Web::at());
        $this->store->save($verified);
        $this->clock->modify('+1 hour');

        $again = $this->receiver()->receive(Web::SOURCE, Web::TARGET);

        self::assertSame($first->id, $again->id);
        self::assertTrue($again->due);
        self::assertSame(MentionStatus::Approved, $again->status);
        self::assertEquals(Web::at(), $again->receivedAt);
        self::assertEquals($again, $this->store->find($first->id));
    }

    public function testAPairStillDueTakesNoLock(): void
    {
        $due = Web::mention();
        $store = $this->createMock(MentionStore::class);
        $store->method('findPair')->willReturn($due);
        $store->expects($this->never())->method('admit');

        self::assertSame($due, new Receiver($store, new HostTargetPolicy(['example.com']), new MockClock(Web::at()), 1)->receive(Web::SOURCE, Web::TARGET));
    }

    public function testAPairStillDueIsLeftAsItIs(): void
    {
        $first = $this->receiver(1)->receive(Web::SOURCE, Web::TARGET);

        self::assertEquals($first, $this->receiver(1)->receive(Web::SOURCE, Web::TARGET));
    }

    /**
     * @param positive-int $maxDue
     */
    #[TestWith([1])]
    #[TestWith([2])]
    public function testAFullQueueRefusesANewMention(int $maxDue): void
    {
        $receiver = $this->receiver($maxDue);

        for ($i = 0; $i < $maxDue; ++$i) {
            $receiver->receive(Web::SOURCE, 'https://example.com/'.$i);
        }

        try {
            $receiver->receive(Web::SOURCE, Web::TARGET);
            self::fail('The queue took one more.');
        } catch (MentionRefused $mentionRefused) {
            self::assertTrue($mentionRefused->tooMany);
        }

        self::assertSame($maxDue, $this->store->countDue());
    }
}
