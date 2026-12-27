<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Infrastructure\Check;

use Phil\AccessibilityCheck\AccessibilityChecker;
use Phil\AccessibilityCheck\Severity;
use Phil\LivePreviewBundle\Application\CheckLevel;
use Phil\LivePreviewBundle\Application\CheckResult;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Phil\LivePreviewBundle\Infrastructure\Check\AccessibilityPreviewCheck;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\Words;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessibilityPreviewCheck::class)]
final class AccessibilityPreviewCheckTest extends TestCase
{
    public function testWhatTheRulesFindIsListedInTheLanguageOfThePerson(): void
    {
        $page = new PreviewPage('<!doctype html><html lang="en"><title>A page</title><main><h1>A page</h1><img src="/dice.png"></main>');
        $english = $this->check($page, 'en');
        $french = $this->check($page, 'fr');

        self::assertCount(1, $english);
        self::assertSame(CheckLevel::Error, $english[0]->level);
        self::assertSame('<img src="/dice.png">', $english[0]->detail);
        self::assertCount(1, $french);
        self::assertNotSame($english[0]->message, $french[0]->message);
    }

    public function testEveryLevelOfTheRulesHasOneHere(): void
    {
        foreach (Severity::cases() as $severity) {
            self::assertSame($severity->value, CheckLevel::from($severity->value)->value);
        }
    }

    public function testTheLanguageOfThePageIsGivenToTheRules(): void
    {
        $html = '<!doctype html><title>Une page</title><main><h1>Une page</h1><a href="/dice">Cliquez ici</a></main>';
        $links = fn (?string $language): int => \count(array_filter($this->check(new PreviewPage($html, $language), 'en'), static fn (CheckResult $result): bool => str_starts_with((string) $result->detail, '<a')));

        // « Click here » says nothing of a link, once the rules know the language it is said in.
        self::assertSame([0, 1], [$links('de'), $links('fr')]);
    }

    public function testAPageThatCannotBeReadIsAWarning(): void
    {
        foreach (["<!doctype html><p>\xFF", '<!doctype html>'.str_repeat('<div>', 300)] as $html) {
            $results = $this->check(new PreviewPage($html), 'fr');
            self::assertEquals([new CheckResult(CheckLevel::Warning, Words::of('fr')['phil_live_preview.check.accessibilityFailed'])], $results);
        }
    }

    /**
     * @return list<CheckResult>
     */
    private function check(PreviewPage $page, string $locale): array
    {
        $check = new AccessibilityPreviewCheck(new AccessibilityChecker(), Words::translator());

        return array_values([...$check->check($page, new PreviewRequest(new PreviewMode('page', 'Page'), null, [], $locale))]);
    }
}
