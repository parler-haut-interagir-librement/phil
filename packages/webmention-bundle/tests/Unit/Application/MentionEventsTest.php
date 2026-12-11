<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application;

use Phil\WebmentionBundle\Application\Event\MentionHeld;
use Phil\WebmentionBundle\Application\Event\MentionShown;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Application\MentionEvents;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Tests\Fixtures\RecordedEvents;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MentionEvents::class)]
#[CoversClass(MentionHeld::class)]
#[CoversClass(MentionShown::class)]
#[CoversClass(MentionWithdrawn::class)]
final class MentionEventsTest extends TestCase
{
    private function held(): Mention
    {
        return Web::mention()->verified(MentionKind::Reply, null, '', null, false, Web::at());
    }

    private function shown(): Mention
    {
        return Web::mention()->verified(MentionKind::Reply, null, '', null, true, Web::at());
    }

    public function testAMentionThatStartsWaitingIsHeld(): void
    {
        $held = $this->held();

        self::assertEquals([new MentionHeld($held)], MentionEvents::between(Web::mention(), $held));
        self::assertEquals([new MentionHeld($held)], MentionEvents::between(null, $held));
        self::assertEquals([new MentionHeld($held)], MentionEvents::between(Web::mention()->unlinked(false, Web::at()), $held));
        self::assertSame([], MentionEvents::between($held, $held->resent()->verified(MentionKind::Reply, null, 'new', null, false, Web::at())));
    }

    public function testAMentionThatBecomesShownIsShown(): void
    {
        $shown = $this->shown();

        self::assertEquals([new MentionShown($shown)], MentionEvents::between(Web::mention(), $shown));
        self::assertEquals([new MentionShown($shown)], MentionEvents::between(null, $shown));
        self::assertEquals([new MentionShown($shown)], MentionEvents::between($this->held(), $shown));
        self::assertSame([], MentionEvents::between($shown, $shown->resent()->verified(MentionKind::Reply, null, 'new', null, true, Web::at())));
    }

    public function testAShownMentionThatStopsBeingShownIsWithdrawn(): void
    {
        $shown = $this->shown();

        self::assertEquals([new MentionWithdrawn($shown)], MentionEvents::between($shown, $shown->decided(false)));
        self::assertEquals([new MentionWithdrawn($shown)], MentionEvents::between($shown, $shown->unlinked(true, Web::at())));
        self::assertEquals([new MentionWithdrawn($shown)], MentionEvents::between($shown, null));
        self::assertSame([], MentionEvents::between($this->held(), null));
        self::assertSame([], MentionEvents::between($this->held(), $this->held()->decided(false)));
        self::assertSame([], MentionEvents::between(null, null));
        self::assertSame([], MentionEvents::between(Web::mention(), Web::mention()->unreachable()));
    }

    public function testTheEventsAreDispatchedWhenADispatcherIsGiven(): void
    {
        $recorded = new RecordedEvents();
        $shown = $this->shown();

        new MentionEvents($recorded)->dispatch($this->held(), $shown);
        new MentionEvents()->dispatch($this->held(), $shown);

        self::assertEquals([new MentionShown($shown)], $recorded->events);
    }

    public function testAWithdrawnMentionCanBeHeldAgainInOneChange(): void
    {
        $recorded = new RecordedEvents();
        $shown = $this->shown();
        $held = Mention::fromArray(['status' => 'held'] + $shown->toArray());

        new MentionEvents($recorded)->dispatch($shown, $held);

        self::assertEquals([new MentionWithdrawn($shown), new MentionHeld($held)], $recorded->events);
    }
}
