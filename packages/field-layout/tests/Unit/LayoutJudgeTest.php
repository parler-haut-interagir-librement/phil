<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit;

use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\Decision;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayout\LayoutJudge;
use Phil\FieldLayout\PlacementState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The server's decision on a submission: hidden, read-only and editable placements, what is validated and written.
 */
#[CoversClass(LayoutJudge::class)]
#[CoversClass(Decision::class)]
final class LayoutJudgeTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $fields
     * @param list<string>               $context
     */
    private function layout(array $fields, array $context = []): FieldLayout
    {
        return new ArrayLayoutReader()->read(['context' => $context, 'tabs' => [['name' => 't', 'label' => 'T', 'fields' => $fields]]]);
    }

    public function testAPlacementWithoutConditionsIsEditable(): void
    {
        $decision = new LayoutJudge()->judge($this->layout([['field' => 'title'], ['field' => 'summary']]), ['title' => 'Hello', 'other' => 'ignored'], ['summary' => 'kept']);

        self::assertSame(['title' => PlacementState::Editable, 'summary' => PlacementState::Editable], $decision->states);
        self::assertSame(['title' => 'Hello'], $decision->values);
        self::assertSame(['title'], $decision->validated());
        self::assertTrue($decision->isVisible('title'));
        self::assertTrue($decision->isEditable('summary'));
        self::assertSame([], $decision->hidden());
        self::assertSame([], $decision->readOnly());
    }

    public function testASubmittedNullIsWritten(): void
    {
        $decision = new LayoutJudge()->judge($this->layout([['field' => 'title']]), ['title' => null], ['title' => 'old']);

        self::assertSame(['title' => null], $decision->values);
        self::assertSame(['title'], $decision->validated());
    }

    public function testAHiddenPlacementIsNeitherValidatedNorWrittenAndReadsAsNull(): void
    {
        $layout = $this->layout([
            ['field' => 'guest'],
            ['field' => 'guest_name', 'visible_when' => ['var' => 'guest']],
            ['field' => 'meal', 'visible_when' => ['missing' => ['guest_name']]],
        ]);

        $decision = new LayoutJudge()->judge($layout, ['guest' => false, 'guest_name' => 'Ana', 'meal' => 'fish'], ['guest_name' => 'Old']);

        self::assertSame(['guest' => PlacementState::Editable, 'guest_name' => PlacementState::Hidden, 'meal' => PlacementState::Editable], $decision->states);
        self::assertSame(['guest' => false, 'meal' => 'fish'], $decision->values);
        self::assertSame(['guest_name'], $decision->hidden());
        self::assertFalse($decision->isVisible('guest_name'));
        self::assertFalse($decision->isEditable('guest_name'));

        $shown = new LayoutJudge()->judge($layout, ['guest' => true, 'guest_name' => 'Ana', 'meal' => 'fish']);

        self::assertSame(['guest' => true, 'guest_name' => 'Ana'], $shown->values);
        self::assertSame(['guest_name' => PlacementState::Editable, 'meal' => PlacementState::Hidden], [...\array_slice($shown->states, 1)]);
    }

    public function testAnAlwaysSavedHiddenPlacementIsValidatedAndWrittenWhenEditable(): void
    {
        $layout = $this->layout([
            ['field' => 'mode'],
            ['field' => 'code', 'visible_when' => ['==' => [['var' => 'mode'], 'manual']], 'always_save' => true],
            ['field' => 'locked', 'visible_when' => false, 'editable_when' => ['var' => 'is_staff'], 'always_save' => true],
            ['field' => 'after', 'visible_when' => ['missing' => ['code']]],
        ], ['is_staff']);

        $decision = new LayoutJudge()->judge($layout, ['mode' => 'auto', 'code' => 'X1', 'locked' => 'yes', 'after' => 1], ['locked' => 'stored']);

        self::assertSame(['mode' => PlacementState::Editable, 'code' => PlacementState::Hidden, 'locked' => PlacementState::Hidden, 'after' => PlacementState::Editable], $decision->states);
        self::assertSame(['mode' => 'auto', 'code' => 'X1', 'after' => 1], $decision->values);
        self::assertSame(['mode', 'code', 'after'], $decision->validated());

        $staff = new LayoutJudge()->judge($layout, ['locked' => 'yes'], [], ['is_staff' => true]);

        self::assertSame(['locked' => 'yes'], $staff->values);

        $notSent = new LayoutJudge()->judge($layout, [], ['code' => 'kept'], ['is_staff' => true]);

        self::assertSame([], $notSent->values);
    }

    public function testAReadOnlyPlacementKeepsItsStoredValueWhateverWasSent(): void
    {
        $layout = $this->layout([
            ['field' => 'price', 'editable_when' => ['var' => 'is_staff']],
            ['field' => 'discount', 'visible_when' => ['>' => [['var' => 'price'], 100]]],
        ], ['is_staff']);

        $member = new LayoutJudge()->judge($layout, ['price' => 500, 'discount' => 10], ['price' => 50], ['is_staff' => false, 'price' => 'not a context variable']);

        self::assertSame(['price' => PlacementState::ReadOnly, 'discount' => PlacementState::Hidden], $member->states);
        self::assertSame([], $member->values);
        self::assertSame(['price'], $member->readOnly());
        self::assertTrue($member->isVisible('price'));
        self::assertFalse($member->isEditable('price'));
        self::assertSame(PlacementState::Editable, new LayoutJudge()->judge($layout, ['price' => 50], ['price' => 150])->state('discount'));

        $staff = new LayoutJudge()->judge($layout, ['price' => 500, 'discount' => 10], ['price' => 50], ['is_staff' => true]);

        self::assertSame(['price' => 500, 'discount' => 10], $staff->values);

        $stored = new LayoutJudge()->judge($layout, ['discount' => 10], ['price' => 150], ['is_staff' => true]);

        self::assertSame(['price' => PlacementState::Editable, 'discount' => PlacementState::Editable], $stored->states);
        self::assertSame(['discount' => 10], $stored->values);
    }

    public function testAMissingContextVariableReadsAsNull(): void
    {
        $layout = $this->layout([['field' => 'a', 'visible_when' => ['missing' => ['ctx']]]], ['ctx']);

        self::assertSame(PlacementState::Editable, new LayoutJudge()->judge($layout, [])->state('a'));
        self::assertSame(PlacementState::Hidden, new LayoutJudge()->judge($layout, [], [], ['ctx' => 'x'])->state('a'));
    }

    public function testAnUnknownHandleHasNoState(): void
    {
        $decision = new Decision(['a' => PlacementState::ReadOnly], []);

        self::assertNull($decision->state('b'));
        self::assertFalse($decision->isVisible('b'));
        self::assertFalse($decision->isEditable('b'));
    }
}
