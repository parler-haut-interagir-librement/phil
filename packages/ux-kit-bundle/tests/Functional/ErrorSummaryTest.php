<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class ErrorSummaryTest extends KitTestCase
{
    public function testEachMessageLinksToItsControl(): void
    {
        self::assertSame(
            '<div id="error-summary" tabindex="-1" aria-labelledby="error-summary-title" data-slot="error-summary" data-error-summary-focus-value="true" class="isErrorSummary" data-controller="error-summary"><div role="alert">'
            .'<h2 id="error-summary-title" class="isErrorSummaryTitle">Problem</h2>'
            .'<ul><li><a href="#email" data-action="error-summary#follow">Enter &lt;one&gt;</a></li><li><a href="#plan-monthly" data-action="error-summary#follow">Choose</a></li><li><a href="#plan-monthly" data-action="error-summary#follow">Again</a></li></ul>'
            .'</div></div>',
            $this->render('<twig:ErrorSummary title="Problem" :errors="{email: \'Enter <one>\', \'plan-monthly\': [\'Choose\', \'Again\']}" />'),
        );
    }

    public function testItsTextItsLevelItsIdentifierAndNoFocus(): void
    {
        self::assertSame(
            '<div id="s" tabindex="-1" aria-labelledby="s-title" data-slot="error-summary" data-error-summary-focus-value="false" class="isErrorSummary" data-controller="error-summary"><div role="alert">'
            .'<h3 id="s-title" class="isErrorSummaryTitle">T</h3><p>Fix</p>'
            .'<ul><li><a href="#a%20b" data-action="error-summary#follow">M</a></li></ul>'
            .'</div></div>',
            $this->render('<twig:ErrorSummary id="s" title="T" :level="3" :focus="false" :errors="{\'a b\': \'M\'}"><p>Fix</p></twig:ErrorSummary>'),
        );
        self::assertStringContainsString('<h2 id="error-summary-title"', $this->render('<twig:ErrorSummary title="T" :level="7" :errors="{a: \'M\'}" />'));
        self::assertStringContainsString('<h6 id="error-summary-title"', $this->render('<twig:ErrorSummary title="T" :level="6" :errors="{a: \'M\'}" />'));
    }

    public function testNothingIsWrittenWithoutAnError(): void
    {
        self::assertSame('', $this->render('<twig:ErrorSummary title="T" />'));
    }
}
