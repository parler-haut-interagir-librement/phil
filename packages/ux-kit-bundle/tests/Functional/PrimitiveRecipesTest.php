<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Badge, ButtonGroup, Separator, Spinner, Skeleton, QrCode.
 */
#[CoversNothing]
final class PrimitiveRecipesTest extends KitTestCase
{
    public function testABadge(): void
    {
        self::assertSame('<span data-slot="badge" data-variant="default" class="isBadge">New</span>', $this->render('<twig:Badge>New</twig:Badge>'));
        self::assertSame(
            '<a data-slot="badge" data-variant="destructive" class="isBadge isDanger x" href="/t">Late</a>',
            $this->render('<twig:Badge as="a" variant="destructive" href="/t" class="x">Late</twig:Badge>'),
        );
    }

    public function testTheColourOfABadgeIsWrittenOnlyWhenItIsOne(): void
    {
        self::assertSame(
            '<span data-slot="badge" data-variant="default" data-color="#7c3aed" class="isBadge">W</span>',
            $this->render('<twig:Badge color="#7c3aed">W</twig:Badge>'),
        );
        self::assertStringContainsString('data-color="oklch(0.5 0.2 300)"', $this->render('<twig:Badge color="oklch(0.5 0.2 300)">W</twig:Badge>'));
        self::assertSame(
            '<span data-slot="badge" data-variant="default" class="isBadge">W</span>',
            $this->render('<twig:Badge color="red; background: url(x)">W</twig:Badge>'),
        );
        self::assertStringNotContainsString('style=', $this->render('<twig:Badge color="#7c3aed">W</twig:Badge>'));
    }

    public function testAButtonGroupAndItsParts(): void
    {
        self::assertSame(
            '<div data-slot="button-group" role="group" data-orientation="horizontal" class="isButtonGroup" aria-label="View">a<hr data-slot="button-group-separator" data-orientation="vertical" role="none" class="isSeparator isVertical"><div data-slot="button-group-text" class="isButtonGroupText">b</div></div>',
            $this->render('<twig:ButtonGroup aria-label="View">a<twig:ButtonGroup:Separator /><twig:ButtonGroup:Text>b</twig:ButtonGroup:Text></twig:ButtonGroup>'),
        );
        self::assertStringStartsWith('<span data-slot="button-group-text"', $this->render('<twig:ButtonGroup:Text as="span">b</twig:ButtonGroup:Text>'));
    }

    public function testASeparatorDecorativeOrAnnounced(): void
    {
        self::assertSame('<hr data-slot="separator" data-orientation="horizontal" role="none" class="isSeparator">', $this->render('<twig:Separator />'));
        self::assertSame(
            '<hr data-slot="separator" data-orientation="vertical" aria-orientation="vertical" class="isSeparator isVertical">',
            $this->render('<twig:Separator orientation="vertical" :decorative="false" />'),
        );
    }

    public function testASpinnerAnnouncesItsLabel(): void
    {
        self::assertSame(
            '<span role="status" data-slot="spinner" class="isSpinner"><span class="isVisuallyHidden">Chargement</span></span>',
            $this->render('<twig:Spinner label="Chargement" />'),
        );
        self::assertStringContainsString('>Loading<', $this->render('<twig:Spinner />'));
    }

    public function testASkeletonIsHiddenFromScreenReaders(): void
    {
        self::assertSame('<div data-slot="skeleton" aria-hidden="true" class="isSkeleton"></div>', $this->render('<twig:Skeleton />'));
    }

    public function testAQrCodeThroughItsBundle(): void
    {
        $html = $this->render('<twig:QrCode content="https://example.com/t" class="ticket" />');

        self::assertStringStartsWith('<figure class="phil-qr-code isQrCode ticket"><svg aria-hidden="true"', $html);
        self::assertStringContainsString('<a href="https://example.com/t" rel="noopener">https://example.com/t</a>', $html);
        self::assertStringContainsString('role="img"', $this->render('<twig:QrCode content="HI" alt="Hi" :caption="false" size="{{ 96 }}" level="H" />'));
    }
}
