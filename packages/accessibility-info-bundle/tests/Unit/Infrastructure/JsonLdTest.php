<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Infrastructure;

use Phil\AccessibilityInfo\Subject;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\PageController;
use Phil\AccessibilityInfoBundle\Tests\Unit\Fixture\Infos;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PageController::class)]
final class JsonLdTest extends TestCase
{
    public function testAVenueIsAPlace(): void
    {
        self::assertSame(
            '{"@context":"https://schema.org","@type":"Place","name":"Centre des congrès","amenityFeature":[{"@type":"LocationFeatureSpecification","name":"Wheelchair accessible","value":true},{"@type":"LocationFeatureSpecification","name":"Wheelchair accessible toilet","value":true},{"@type":"LocationFeatureSpecification","name":"Service dog relief area","value":true},{"@type":"LocationFeatureSpecification","name":"Quebec Sign Language interpretation","value":true}]}',
            PageController::jsonLd(Infos::complete()),
        );
    }

    public function testAnEventTakesPlaceAtAPlace(): void
    {
        self::assertSame(
            '{"@context":"https://schema.org","@type":"Event","name":"Centre des congrès","location":{"@type":"Place","name":"Centre des congrès","amenityFeature":[]}}',
            PageController::jsonLd(Infos::empty(Subject::Event)),
        );
    }

    public function testNothingClosesTheScriptElement(): void
    {
        $jsonLd = PageController::jsonLd(Infos::empty()->withName('</script><b>"Q&A\'s"</b>'));

        self::assertStringNotContainsString('<', $jsonLd);
        self::assertStringNotContainsString('>', $jsonLd);
        self::assertStringNotContainsString('&', $jsonLd);
        self::assertStringNotContainsString("'", $jsonLd);
        self::assertStringContainsString('\u003C/script\u003E\u003Cb\u003E\u0022Q\u0026A\u0027s\u0022', $jsonLd);
    }
}
