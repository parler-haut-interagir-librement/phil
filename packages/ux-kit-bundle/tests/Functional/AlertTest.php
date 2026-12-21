<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Error\RuntimeError;

/**
 * `Alert`: dressed by its data-slot and those of its parts, its colour from the shared vocabulary of `variant`, and no
 * role of its own, the page choosing `status` or, for an urgent notice alone, `alert`.
 */
#[CoversNothing]
final class AlertTest extends KitTestCase
{
    public function testAnAlertAndItsPartsCarryTheirSlotsAndNoClass(): void
    {
        self::assertSame(
            '<div data-slot="alert" class="isDanger"><p data-slot="alert-title"><strong>T</strong></p><div data-slot="alert-description">D</div><div data-slot="alert-action">A</div></div>',
            $this->render('<twig:Alert variant="danger"><twig:Alert:Title>T</twig:Alert:Title><twig:Alert:Description>D</twig:Alert:Description><twig:Alert:Action>A</twig:Alert:Action></twig:Alert>'),
        );
    }

    public function testANeutralAlertTakesNoRoleClassNorMark(): void
    {
        self::assertSame('<div data-slot="alert">x</div>', $this->render('<twig:Alert>x</twig:Alert>'));
        self::assertSame('<div data-slot="alert">x</div>', $this->render('<twig:Alert variant="neutral">x</twig:Alert>'));
        self::assertSame('<div data-slot="alert">x</div>', $this->render('<twig:Alert variant="secondary">x</twig:Alert>'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function variants(): iterable
    {
        yield 'primary' => ['primary', 'isPrimary'];
        yield 'success' => ['success', 'isSuccess'];
        yield 'warning' => ['warning', 'isWarning'];
        yield 'danger' => ['danger', 'isDanger'];
    }

    #[DataProvider('variants')]
    public function testEachColourIsAToneOfTheStylesheet(string $variant, string $class): void
    {
        self::assertSame('<div data-slot="alert" class="'.$class.'">x</div>', $this->render('<twig:Alert variant="'.$variant.'">x</twig:Alert>'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownVariants(): iterable
    {
        yield 'destructive, gone without an alias' => ['destructive'];
        yield 'default, now neutral' => ['default'];
        yield 'a look of a button' => ['outline'];
    }

    #[DataProvider('unknownVariants')]
    public function testAnUnknownVariantFailsTheRendering(string $variant): void
    {
        $this->expectException(RuntimeError::class);

        $this->render('<twig:Alert variant="'.$variant.'">x</twig:Alert>');
    }

    public function testThePageGivesTheRoleItsUseAsksFor(): void
    {
        self::assertSame('<div data-slot="alert" role="status">x</div>', $this->render('<twig:Alert role="status">x</twig:Alert>'));
        self::assertSame('<div data-slot="alert" class="isDanger" role="alert">x</div>', $this->render('<twig:Alert variant="danger" role="alert">x</twig:Alert>'));
    }

    public function testADangerousAlertIsNoAlertRoleOfItself(): void
    {
        self::assertStringNotContainsString('role=', $this->render('<twig:Alert variant="danger">x</twig:Alert>'));
    }

    public function testTheAttributesOfThePageReachTheAlertAndItsParts(): void
    {
        self::assertSame(
            '<div data-slot="alert" class="isWarning x" id="a"><p data-slot="alert-title" id="t"><strong>T</strong></p></div>',
            $this->render('<twig:Alert variant="warning" class="x" id="a"><twig:Alert:Title id="t">T</twig:Alert:Title></twig:Alert>'),
        );
    }

    public function testTheTextIsEscaped(): void
    {
        self::assertSame('<div data-slot="alert">&lt;b&gt;</div>', $this->render('<twig:Alert>{{ text }}</twig:Alert>', ['text' => '<b>']));
    }
}
