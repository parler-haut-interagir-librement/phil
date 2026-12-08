<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use DateTimeImmutable;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\Event\PseudonymAssumed;
use Phil\TrustLevels\Event\PseudonymUnmasked;
use Phil\TrustLevels\Exception\InvalidTrustLevel;
use Phil\TrustLevels\Exception\PrivilegeMissing;
use Phil\TrustLevels\Exception\UnknownPseudonym;
use Phil\TrustLevels\InMemoryPseudonymStore;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Level;
use Phil\TrustLevels\Pseudonym;
use Phil\TrustLevels\PseudonymRecord;
use Phil\TrustLevels\Pseudonyms;
use Phil\TrustLevels\Requirement;
use Phil\TrustLevels\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Pseudonyms::class)]
#[CoversClass(Pseudonym::class)]
#[CoversClass(PseudonymRecord::class)]
#[CoversClass(PseudonymAssumed::class)]
#[CoversClass(PseudonymUnmasked::class)]
#[CoversClass(InMemoryPseudonymStore::class)]
#[CoversClass(UnknownPseudonym::class)]
final class PseudonymsTest extends TestCase
{
    private const string KEY = 'kkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk';

    private MockClock $clock;

    private TrustLevels $trust;

    private InMemoryPseudonymStore $store;

    private RecordingDispatcher $events;

    private Pseudonyms $pseudonyms;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-01 10:00:00 UTC');
        $this->trust = new TrustLevels(
            new TrustLadder([new Level('newcomer'), new Level('trusted', [Requirement::atLeast('posts', 5)])], ['pseudonym' => 'trusted', 'anonymous' => 'trusted']),
            new InMemoryTrustStore(),
            $this->clock,
        );
        $this->trust->evaluate('member-1', new Activity(new DateTimeImmutable('2026-01-01 UTC'), ['posts' => 5]));
        $this->trust->evaluate('member-2', new Activity(new DateTimeImmutable('2026-01-01 UTC'), ['posts' => 5]));

        $this->store = new InMemoryPseudonymStore();
        $this->events = new RecordingDispatcher();
        $this->pseudonyms = new Pseudonyms($this->trust, $this->store, self::KEY, $this->clock, $this->events);
    }

    public function testAPseudonymIsStableInItsContextAndUnrelatedElsewhere(): void
    {
        $pseudonym = $this->pseudonyms->mask('member-1', 'course:intro');

        self::assertSame('p-'.substr(hash_hmac('sha256', "course:intro\0member-1", self::KEY), 0, 20), $pseudonym->handle);
        self::assertSame($pseudonym->handle, $pseudonym->toString());
        self::assertSame('course:intro', $pseudonym->context);
        self::assertEquals($pseudonym, $this->pseudonyms->mask('member-1', 'course:intro'));
        self::assertNotSame($pseudonym->handle, $this->pseudonyms->mask('member-1', 'course:other')->handle);
        self::assertNotSame($pseudonym->handle, $this->pseudonyms->mask('member-2', 'course:intro')->handle);
    }

    public function testTheModerationIsToldOnceWhenAPseudonymIsFirstWorn(): void
    {
        $pseudonym = $this->pseudonyms->mask('member-1', 'course:intro');
        $this->clock->modify('+1 day');
        $this->pseudonyms->mask('member-1', 'course:intro');

        self::assertEquals([new PseudonymAssumed($pseudonym->handle, 'course:intro', 'member-1', new DateTimeImmutable('2026-12-01 10:00:00 UTC'))], $this->events->events);

        $record = $this->store->find('course:intro', $pseudonym->handle);
        self::assertNotNull($record);
        self::assertSame('member-1', $record->member);
        self::assertSame($pseudonym->handle, $record->handle);
        self::assertSame('course:intro', $record->context);
        self::assertSame('2026-12-01 10:00:00', $record->since->format('Y-m-d H:i:s'));
    }

    public function testAModeratorUnmasksAPseudonymWithAReason(): void
    {
        $pseudonym = $this->pseudonyms->mask('member-1', 'course:intro');
        $this->events->events = [];
        $this->clock->modify('+1 hour');

        self::assertSame('member-1', $this->pseudonyms->unmask($pseudonym->handle, 'course:intro', 'moderator-1', 'Threats in a reply'));
        self::assertEquals([new PseudonymUnmasked($pseudonym->handle, 'course:intro', 'member-1', 'moderator-1', 'Threats in a reply', new DateTimeImmutable('2026-12-01 11:00:00 UTC'))], $this->events->events);
    }

    public function testUnmaskingWithoutEventsStillGivesTheMember(): void
    {
        $pseudonyms = new Pseudonyms($this->trust, $this->store, self::KEY, $this->clock);
        $pseudonym = $pseudonyms->mask('member-1', 'course:intro');

        self::assertSame('member-1', $pseudonyms->unmask($pseudonym->handle, 'course:intro', 'moderator-1', 'Threats in a reply'));
    }

    public function testAPseudonymIsUnmaskedOnlyInItsContext(): void
    {
        $pseudonym = $this->pseudonyms->mask('member-1', 'course:intro');

        foreach ([[$pseudonym->handle, 'course:other'], ['p-0000000000000000000a', 'course:intro'], ['P-'.substr($pseudonym->handle, 2), 'course:intro'], [$pseudonym->handle."\n", 'course:intro']] as [$handle, $context]) {
            try {
                $this->pseudonyms->unmask($handle, $context, 'moderator-1', 'Check');
                self::fail('The pseudonym is unknown there.');
            } catch (UnknownPseudonym $unknown) {
                self::assertSame(\sprintf('No member wears this pseudonym in the context "%s".', $context), $unknown->getMessage());
            }
        }
    }

    public function testAHandleThatIsNotOneIsNeverLookedUp(): void
    {
        $this->store->add(new PseudonymRecord('forged', 'course:intro', 'member-2', new DateTimeImmutable()));

        $this->expectException(UnknownPseudonym::class);
        $this->pseudonyms->unmask('forged', 'course:intro', 'moderator-1', 'Check');
    }

    public function testThePrivilegeIsRequired(): void
    {
        $this->expectException(PrivilegeMissing::class);
        $this->expectExceptionMessageIsOrContains('The privilege "pseudonym" opens at the level "trusted".');

        $this->pseudonyms->mask('member-3', 'course:intro');
    }

    public function testThePrivilegeCanBeAnother(): void
    {
        $pseudonyms = new Pseudonyms($this->trust, $this->store, self::KEY, $this->clock, null, 'anonymous');

        self::assertStringStartsWith('p-', $pseudonyms->mask('member-1', 'forum')->handle);
        self::assertSame([], $this->events->events);

        $this->expectException(PrivilegeMissing::class);
        $this->expectExceptionMessageIsOrContains('The privilege "anonymous" opens');
        $pseudonyms->mask('member-3', 'forum');
    }

    public function testTheKeyIsAtLeastThirtyTwoBytes(): void
    {
        $this->expectException(InvalidTrustLevel::class);
        $this->expectExceptionMessageIsOrContains('The key of the pseudonyms is at least 32 bytes, read from the secrets vault.');

        new Pseudonyms($this->trust, $this->store, substr(self::KEY, 1), $this->clock);
    }

    public function testTheValuesAreChecked(): void
    {
        $refusals = 0;

        foreach ([
            fn (): mixed => $this->pseudonyms->mask('member-1', ''),
            fn (): mixed => $this->pseudonyms->mask('', 'forum'),
            fn (): mixed => $this->pseudonyms->unmask('p-0000000000000000000a', '', 'moderator-1', 'Why'),
            fn (): mixed => $this->pseudonyms->unmask('p-0000000000000000000a', 'forum', '', 'Why'),
            fn (): mixed => $this->pseudonyms->unmask('p-0000000000000000000a', 'forum', 'moderator-1', ''),
        ] as $call) {
            try {
                $call();
            } catch (InvalidTrustLevel) {
                ++$refusals;
            }
        }

        self::assertSame(5, $refusals);
    }

    public function testTheFirstRecordStays(): void
    {
        $first = new PseudonymRecord('p-0000000000000000000a', 'forum', 'member-1', new DateTimeImmutable('2026-12-01 UTC'));
        $this->store->add($first);
        $this->store->add(new PseudonymRecord('p-0000000000000000000a', 'forum', 'member-2', new DateTimeImmutable('2026-12-02 UTC')));

        self::assertSame($first, $this->store->find('forum', 'p-0000000000000000000a'));
        self::assertNull($this->store->find('forum2', 'p-0000000000000000000a'));
    }
}
