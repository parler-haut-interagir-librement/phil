<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Infrastructure\UserBlocks;

use Phil\ConversationBundle\Application\Event\MessageSent;
use Phil\ConversationBundle\Domain\Exception\InvalidParticipant;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Infrastructure\UserBlocks\UserBlocksInteractions;
use Phil\ConversationBundle\Tests\Unit\Fixture\Store;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(UserBlocksInteractions::class)]
final class UserBlocksInteractionsTest extends TestCase
{
    public function testNobodyStartsAConversationThroughABlockNorAnIgnore(): void
    {
        $store = new Store();
        $store->blocks->ignore('bob', 'ada');

        $store->conversations->startDirect(Store::id('bob'), Store::id('ada'), 'I write first');

        $this->expectException(WritingRefused::class);
        $this->expectExceptionMessageIs('This participant does not receive messages from you.');

        $store->conversations->startDirect(Store::id('ada'), Store::id('bob'), 'Let me in');
    }

    public function testAMuteOrAHidingFilterSilencesTheNotificationInTheOrderOfTheGroup(): void
    {
        $store = new Store();
        $group = $store->conversations->startGroup(Store::id('ada'), array_map(Store::id(...), ['dee', 'bob', 'cy', 'eve']), 'Club', 'Hi');
        $store->blocks->mute('bob', 'ada');
        $store->blocks->addFilter('cy', $this->hides('spoiler'));

        $store->conversations->reply($group->id, Store::id('ada'), 'A spoiler for Friday');
        $store->conversations->reply($group->id, Store::id('ada'), 'See you on Friday');

        [, $spoiler, $plain] = $store->events->of(MessageSent::class);
        self::assertSame(array_values(array_diff($spoiler->recipients, ['bob', 'cy'])), $spoiler->notified);
        self::assertSame(array_values(array_diff($plain->recipients, ['bob'])), $plain->notified);
        self::assertCount(4, $plain->recipients, 'the message reaches everyone in the group');
    }

    public function testABodyLongerThanTheFiltersReadIsCutForThem(): void
    {
        $store = new Store();
        $store->blocks->addFilter('bob', $this->hides('spoiler'));

        $interactions = new UserBlocksInteractions($store->blocks);
        $filling = Content::MAX_TEXT_BYTES - \strlen('spoiler ');

        self::assertSame([], $interactions->toNotify(Store::id('ada'), [Store::id('bob')], 'spoiler, '.str_repeat('é', Content::MAX_TEXT_BYTES)), 'a character cut in two included');
        self::assertSame([], $interactions->toNotify(Store::id('ada'), [Store::id('bob')], str_repeat('a', $filling).' spoiler'.str_repeat(' ', 10)));
    }

    public function testTheListHoldsTheBlocksAlone(): void
    {
        $store = new Store();
        $interactions = new UserBlocksInteractions($store->blocks);
        $store->blocks->mute('bob', 'eve');
        $interactions->block(Store::id('bob'), Store::id('cy'));
        $interactions->block(Store::id('bob'), Store::id('ada'));

        $store->blocks->restrict('bob', Target::group('club'), RestrictionLevel::Ignore);

        self::assertEquals([Store::id('cy'), Store::id('ada')], $interactions->blockedBy(Store::id('bob')));
        self::assertSame([], $interactions->blockedBy(Store::id('ada')));

        $interactions->unblock(Store::id('bob'), Store::id('cy'));
        self::assertEquals([Store::id('ada')], $interactions->blockedBy(Store::id('bob')));
    }

    public function testNobodyBlocksThemselves(): void
    {
        $this->expectException(InvalidParticipant::class);
        $this->expectExceptionMessageIs('A participant does not block themselves.');

        new UserBlocksInteractions(new Store()->blocks)->block(Store::id('ada'), Store::id('ada'));
    }

    public function testTheLimitOfTheMeasuresIsSaid(): void
    {
        $clock = new MockClock('2026-12-23 10:00:00 UTC');
        $kept = new InMemoryUserBlocksStore();

        for ($index = 0; $index < UserBlocks::MAX_RESTRICTIONS; ++$index) {
            $kept->save(new Restriction('ada', Target::member('member-'.$index), RestrictionLevel::Mute, $clock->now()));
        }

        $this->expectException(InvalidParticipant::class);
        $this->expectExceptionMessageIs('A participant holds 10000 measures at most.');

        new UserBlocksInteractions(new UserBlocks($kept, $clock))->block(Store::id('ada'), Store::id('bob'));
    }

    private function hides(string $word): FilterDefinition
    {
        return new FilterDefinition($word, [new Keyword($word)], [Context::Notifications], FilterAction::Hide);
    }
}
