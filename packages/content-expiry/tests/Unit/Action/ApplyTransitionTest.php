<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Action;

use Override;
use Phil\ContentExpiry\Action\ApplyTransition;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\Transition;

#[CoversClass(ApplyTransition::class)]
final class ApplyTransitionTest extends TestCase
{
    public function testATransitionIsAppliedOnce(): void
    {
        $place = 'online';
        $action = new ApplyTransition($this->workflow($place), 'archive', 'archived');

        $action->apply(World::page(), null);
        self::assertSame('archived', $place);
        $action->apply(World::page(), null);
        self::assertSame('archived', $place);
        self::assertSame(['archive', true], [$action->name(), $action->hides()]);
    }

    public function testATransitionTheWorkflowDoesNotAllowIsRefused(): void
    {
        $place = 'draft';
        $action = new ApplyTransition($this->workflow($place), 'archive', 'archived', 'retire', false);
        self::assertSame(['retire', false], [$action->name(), $action->hides()]);

        $this->expectExceptionObject(ActionRefused::because('The workflow "life" does not allow "archive" on page:1@en.'));
        $action->apply(World::page(), null);
    }

    public function testItsNameIsThatOfAnAction(): void
    {
        $place = '';
        $this->expectException(InvalidExpiry::class);

        new ApplyTransition($this->workflow($place), 'archive', 'archived', 'To archive');
    }

    private function workflow(string &$place): StateMachine
    {
        $store = new class($place) implements MarkingStoreInterface {
            public function __construct(private string &$place)
            {
            }

            #[Override]
            public function getMarking(object $subject): Marking
            {
                return new Marking([$this->place => 1]);
            }

            /**
             * @param array<array-key, mixed> $context
             */
            #[Override]
            public function setMarking(object $subject, Marking $marking, array $context = []): void
            {
                $this->place = (string) array_key_first($marking->getPlaces());
            }
        };

        return new StateMachine(new Definition(['draft', 'online', 'archived'], [new Transition('archive', 'online', 'archived')]), $store, null, 'life');
    }
}
