<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Input, Label, Textarea, Checkbox, Switch, Select.
 */
#[CoversNothing]
final class FormRecipesTest extends KitTestCase
{
    public function testAnInputAndItsLabel(): void
    {
        self::assertSame('<input data-slot="input" type="email" name="e">', $this->render('<twig:Input type="email" name="e" />'));
        self::assertSame('<label data-slot="label" for="e">Email</label>', $this->render('<twig:Label for="e">Email</twig:Label>'));
    }

    public function testATextareaKeepsItsValueExactly(): void
    {
        self::assertSame('<textarea data-slot="textarea" name="b">Hello</textarea>', $this->render('<twig:Textarea name="b">Hello</twig:Textarea>'));
    }

    public function testACheckbox(): void
    {
        self::assertSame('<input type="checkbox" data-slot="checkbox" name="t" checked="">', $this->render('<twig:Checkbox name="t" checked />'));
    }

    public function testASwitchIsACheckboxWithItsRole(): void
    {
        self::assertSame('<input type="checkbox" role="switch" data-slot="switch" data-size="default" class="isSwitch" name="n">', $this->render('<twig:Switch name="n" />'));
        self::assertSame('<input type="checkbox" role="switch" data-slot="switch" data-size="sm" checked class="isSwitch isSmall">', $this->render('<twig:Switch size="sm" :checked="true" />'));
    }

    public function testASelectIsTheNativeSelectWithItsOptionsAndGroups(): void
    {
        self::assertSame(
            '<select data-slot="select" data-size="sm" name="c" required=""><option data-slot="select-option" value="">Pick</option><optgroup label="G" data-slot="select-optgroup"><option data-slot="select-option" value="a" selected="">A</option><option data-slot="select-option" value="b" disabled="">B</option></optgroup></select>',
            $this->render('<twig:Select size="sm" name="c" :required="true"><twig:Select:Option value="">Pick</twig:Select:Option><twig:Select:OptGroup label="G"><twig:Select:Option value="a" :selected="true">A</twig:Select:Option><twig:Select:Option value="b" :disabled="true" :selected="false">B</twig:Select:Option></twig:Select:OptGroup></twig:Select>'),
        );
        self::assertSame('<select data-slot="select" data-size="default"></select>', $this->render('<twig:Select />'));
    }

    public function testASelectWritesNoClassNorController(): void
    {
        $html = $this->render('<twig:Select size="sm" class="mine"><twig:Select:Option value="a">A</twig:Select:Option></twig:Select>');

        self::assertStringContainsString(' class="mine"', $html);
        self::assertStringNotContainsString('isSmall', $html);
        self::assertStringNotContainsString('data-controller', $html);
        self::assertStringNotContainsString('popover', $html);
    }
}
