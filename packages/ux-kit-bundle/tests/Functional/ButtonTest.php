<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Error\RuntimeError;

/**
 * `Button`: dressed by its element, its colour taken from the shared vocabulary of `variant`, a class only for what the
 * base cannot guess, no mark of a variant without a style.
 */
#[CoversNothing]
final class ButtonTest extends KitTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function variantsAndSizes(): iterable
    {
        yield 'secondary' => ['variant="secondary"', 'isSecondary'];
        yield 'success' => ['variant="success"', 'isSuccess'];
        yield 'warning' => ['variant="warning"', 'isWarning'];
        yield 'danger' => ['variant="danger"', 'isDanger'];
        yield 'neutral' => ['variant="neutral"', 'isNeutral'];
        yield 'outline' => ['variant="outline"', 'isOutline'];
        yield 'ghost' => ['variant="ghost"', 'isGhost'];
        yield 'link' => ['variant="link"', 'isLink'];
        yield 'xs' => ['size="xs"', 'isSmall'];
        yield 'sm' => ['size="sm"', 'isSmall'];
        yield 'lg' => ['size="lg"', 'isLarge'];
        yield 'icon' => ['size="icon"', 'hasIcon isIconOnly'];
        yield 'icon-xs' => ['size="icon-xs"', 'hasIcon isIconOnly isSmall'];
        yield 'icon-sm' => ['size="icon-sm"', 'hasIcon isIconOnly isSmall'];
        yield 'icon-lg' => ['size="icon-lg"', 'hasIcon isIconOnly isLarge'];
        yield 'danger and small' => ['variant="danger" size="sm"', 'isDanger isSmall'];
        yield 'an unknown size' => ['size="nope"', ''];
    }

    #[DataProvider('variantsAndSizes')]
    public function testEachVariantAndSizeIsAClassOfTheStylesheet(string $props, string $classes): void
    {
        $html = $this->render('<twig:Button '.$props.'>Go</twig:Button>');

        self::assertSame('' === $classes ? '<button data-slot="button" type="button">Go</button>' : '<button data-slot="button" class="'.$classes.'" type="button">Go</button>', $html);
        self::assertStringNotContainsString('data-variant', $html);
        self::assertStringNotContainsString('data-size', $html);
    }

    public function testAPrimaryButtonIsDressedByItsElementAlone(): void
    {
        self::assertSame('<button data-slot="button" type="button">Go</button>', $this->render('<twig:Button>Go</twig:Button>'));
        self::assertSame('<button data-slot="button" type="button">Go</button>', $this->render('<twig:Button variant="primary">Go</twig:Button>'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownVariants(): iterable
    {
        yield 'destructive, gone without an alias' => ['destructive'];
        yield 'default, now primary' => ['default'];
        yield 'a word of no vocabulary' => ['nope'];
    }

    #[DataProvider('unknownVariants')]
    public function testAnUnknownVariantFailsTheRendering(string $variant): void
    {
        $this->expectException(RuntimeError::class);

        $this->render('<twig:Button variant="'.$variant.'">Go</twig:Button>');
    }

    public function testALinkSaysItLooksLikeAButton(): void
    {
        self::assertSame(
            '<a data-slot="button" class="isButton isGhost" href="/e" aria-current="page">All</a>',
            $this->render('<twig:Button as="a" variant="ghost" href="/e" aria-current="page">All</twig:Button>'),
        );
        self::assertSame('<a data-slot="button" class="isButton" href="/e">All</a>', $this->render('<twig:Button as="a" href="/e">All</twig:Button>'));
    }

    public function testATagOtherThanALinkIsAButton(): void
    {
        self::assertStringStartsWith('<button ', $this->render('<twig:Button as="script">x</twig:Button>'));
    }

    public function testABusyButtonSaysSoWithoutAClassAndStaysEnabled(): void
    {
        $html = $this->render('<twig:Button :loading="true" type="submit" aria-pressed="true">Sending</twig:Button>');

        self::assertSame('<button data-slot="button" aria-busy="true" type="submit" aria-pressed="true">Sending</button>', $html);
    }

    public function testTheClassesOfThePageAreAddedToThoseOfTheVariant(): void
    {
        self::assertSame('<button data-slot="button" class="isDanger x" type="button">Go</button>', $this->render('<twig:Button variant="danger" class="x">Go</twig:Button>'));
        self::assertSame('<button data-slot="button" type="button" class="x">Go</button>', $this->render('<twig:Button class="x">Go</twig:Button>'));
    }

    public function testADataSlotOverridesTheOneOfAButton(): void
    {
        self::assertStringStartsWith('<button data-slot="dialog-close" ', $this->render('<twig:Button data-slot="dialog-close">x</twig:Button>'));
    }

    public function testTheLabelIsEscaped(): void
    {
        self::assertSame('<button data-slot="button" type="button">&lt;b&gt;</button>', $this->render('<twig:Button>{{ label }}</twig:Button>', ['label' => '<b>']));
    }
}
