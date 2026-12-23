<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use Phil\UxKitBundle\Application\Quantities;
use Phil\UxKitBundle\Application\TermHighlighter;
use Phil\UxKitBundle\Infrastructure\Twig\TextExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(TextExtension::class)]
#[UsesClass(Quantities::class)]
#[UsesClass(TermHighlighter::class)]
final class TextExtensionTest extends TestCase
{
    public function testNothingIsWrittenForAMissingValue(): void
    {
        $filters = new TextExtension();

        self::assertSame('', $filters->signed(null));
        self::assertSame('', $filters->valueChange(null, 3));
        self::assertSame('', $filters->numberCompact(null));
        self::assertSame('', $filters->bytes(null));
        self::assertSame('', $filters->durationLong(null));
        self::assertSame('', $filters->highlightTerms(null, 'a'));
    }

    public function testAValueThatIsZeroIsWritten(): void
    {
        $filters = new TextExtension();

        self::assertSame('+0', $filters->signed(0, 'en'));
        self::assertSame('0', $filters->numberCompact(0, 'en'));
        self::assertStringStartsWith('0', $filters->bytes(0, 'en'));
        self::assertStringStartsWith('0', $filters->durationLong(0, 'en'));
    }

    public function testAChangeOfValue(): void
    {
        self::assertSame(
            '12 <span aria-hidden="true">➜</span><span class="isVisuallyHidden">becomes</span> 7 (−5)',
            new TextExtension()->valueChange(12, 7, 'en'),
        );
        self::assertStringEndsWith(' 0.3 (+0.2)', new TextExtension()->valueChange(0.1, 0.3, 'en'));
    }

    public function testTheWordOfTheChangeIsTranslatedAndEscaped(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['value_change.becomes' => 'devient <b>'], 'fr', 'phil_ux_kit');

        self::assertStringContainsString('>devient &lt;b&gt;</span>', new TextExtension(translator: $translator)->valueChange(1, 2, 'fr'));
    }

    public function testTheTermsAreMarkedAsWordsUnlessAsked(): void
    {
        self::assertSame('ab', new TextExtension()->highlightTerms('ab', 'a'));
        self::assertSame('<mark>a</mark>b', new TextExtension()->highlightTerms('ab', 'a', false));
    }
}
