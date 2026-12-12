<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use Phil\LandingPages\Exception\FormsUnavailable;
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Exception\LandingPagesException;
use Phil\LandingPages\Exception\UnsupportedSection;
use Phil\LandingPages\Tests\Support\Custom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FormsUnavailable::class)]
#[CoversClass(InvalidLandingPage::class)]
#[CoversClass(UnsupportedSection::class)]
final class ExceptionsTest extends TestCase
{
    public function testEveryExceptionIsOneOfThePackage(): void
    {
        self::assertInstanceOf(LandingPagesException::class, InvalidLandingPage::because('A reason.'));
        self::assertSame('A reason.', InvalidLandingPage::because('A reason.')->getMessage());
        self::assertSame('The page shows the form "signup": give the renderer a FormEmbedder.', FormsUnavailable::for('signup')->getMessage());
        self::assertInstanceOf(LandingPagesException::class, FormsUnavailable::for('signup'));
        self::assertSame('The section '.Custom::class.' is not one of the package: write and render it with your own code.', UnsupportedSection::for(new Custom())->getMessage());
        self::assertInstanceOf(LandingPagesException::class, UnsupportedSection::for(new Custom()));
    }
}
