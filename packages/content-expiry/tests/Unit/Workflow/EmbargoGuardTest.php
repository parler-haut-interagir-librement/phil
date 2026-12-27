<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Workflow;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Exception\TransitionRefused;
use Phil\ContentExpiry\Tests\Functional\ExpiryTestCase;
use Phil\ContentExpiry\Workflow\EmbargoGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\TransitionBlocker;

#[CoversClass(EmbargoGuard::class)]
final class EmbargoGuardTest extends ExpiryTestCase
{
    public function testAContentIsNotPublishedBeforeItsDate(): void
    {
        $article = $this->written('article', 'en', 'fr');
        $page = Publication::of($article, 'en');
        $this->planner()->embargo('ada', $page, self::at('2027-04-01 UTC'));
        $workflow = $this->service(Registry::class, 'workflow.registry')->get($page);

        self::assertFalse($workflow->can($page, 'publish'));
        $blockers = iterator_to_array($workflow->buildTransitionBlockerList($page, 'publish'));
        self::assertSame(['phil_content_expiry.dates'], array_map(static fn (TransitionBlocker $blocker): string => $blocker->getCode(), $blockers));
        self::assertSame('The embargo or the expiry date of the content does not allow it to be published now.', $blockers[0]->getMessage());

        try {
            // The administration and the commands of phil/content-bundle go this way.
            $this->contents()->publish($article, 'en');
            self::fail('The embargo holds.');
        } catch (TransitionRefused) {
            self::assertNull($this->contents()->status($article)[0]->liveVersion);
        }

        // The other language is free, and so is the first one at the very second.
        $this->contents()->publish($article, 'fr');
        $this->clock()->modify('2027-04-01 00:00:00 UTC');
        $this->contents()->publish($article, 'en');
        self::assertNotNull($this->contents()->status($article)[0]->liveVersion);
    }

    public function testAContentItsExpiryHidIsNotPublishedAgain(): void
    {
        $article = $this->online('article', 'en');
        $page = Publication::of($article, 'en');
        $this->planner()->expireAt('ada', $page, self::at('2027-04-01 UTC'), 'unpublish');
        self::assertSame(1, $this->runAt('2027-04-01 UTC')->applied);

        try {
            $this->contents()->publish($article, 'en');
            self::fail('The expiry holds.');
        } catch (TransitionRefused) {
            $this->planner()->keep('ada', $page);
        }

        $this->contents()->publish($article, 'en');
        self::assertSame('Secret en', $this->contents()->live($article, 'en')['excerptTitle']);
    }

    public function testAnotherSubjectIsLeftAlone(): void
    {
        $event = new GuardEvent(new stdClass(), new Marking(), new Transition('publish', 'a', 'b'));
        $this->service(EmbargoGuard::class)($event);

        self::assertFalse($event->isBlocked());
        self::assertSame(['workflow.phil_content_publication.guard.publish', 'workflow.phil_content.guard.publish'], [EmbargoGuard::EVENT, EmbargoGuard::DRAFT_EVENT]);
    }
}
