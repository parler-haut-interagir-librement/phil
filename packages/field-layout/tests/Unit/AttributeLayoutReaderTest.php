<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit;

use Phil\FieldLayout\Attribute\LayoutTab;
use Phil\FieldLayout\Attribute\Place;
use Phil\FieldLayout\AttributeLayoutReader;
use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayout\Tests\Unit\Fixture\CourseForm;
use Phil\FieldLayout\Tests\Unit\Fixture\TwiceDeclaredTabForm;
use Phil\FieldLayout\Tests\Unit\Fixture\UndeclaredTabForm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The layout a class declares by attributes.
 */
#[CoversClass(AttributeLayoutReader::class)]
#[CoversClass(LayoutTab::class)]
#[CoversClass(Place::class)]
final class AttributeLayoutReaderTest extends TestCase
{
    public function testItReadsTheTabsInOrderAndThePropertiesInOrderWithinEach(): void
    {
        $layout = new AttributeLayoutReader()->read(CourseForm::class, ['is_staff']);

        self::assertSame([
            'context' => ['is_staff'],
            'tabs' => [
                ['name' => 'general', 'label' => 'General', 'fields' => [
                    ['field' => 'title', 'label' => 'Title'],
                    ['field' => 'summary', 'visible_when' => ['var' => 'title'], 'always_save' => true],
                ]],
                ['name' => 'pricing', 'label' => 'Pricing', 'fields' => [
                    ['field' => 'price', 'width' => 2, 'label' => 'Price', 'instructions' => 'Before taxes.', 'tip' => 'In dollars.', 'warning' => 'Public.', 'editable_when' => ['var' => 'is_staff']],
                    ['field' => 'title', 'handle' => 'title_again', 'width' => 1],
                ]],
            ],
        ], $layout->toArray());
    }

    public function testWithoutContextAConditionOnAContextVariableIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('A condition of "price" reads "is_staff", which is neither placed before it nor a context variable.');

        new AttributeLayoutReader()->read(CourseForm::class);
    }

    public function testAPlacementInAnUndeclaredTabIsRefused(): void
    {
        $this->expectExceptionObject(InvalidLayout::because(\sprintf('The property "title" of %s is placed in the tab "missing", which the class does not declare.', UndeclaredTabForm::class)));

        new AttributeLayoutReader()->read(UndeclaredTabForm::class);
    }

    public function testATabDeclaredTwiceIsRefused(): void
    {
        $this->expectExceptionObject(InvalidLayout::because(\sprintf('%s declares the tab "general" twice.', TwiceDeclaredTabForm::class)));

        new AttributeLayoutReader()->read(TwiceDeclaredTabForm::class);
    }
}
