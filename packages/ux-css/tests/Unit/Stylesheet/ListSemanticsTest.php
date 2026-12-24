<?php

declare(strict_types=1);

namespace Phil\UxCss\Tests\Unit\Stylesheet;

use Dom\Element;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Safari with VoiceOver stops announcing a list whose bullets are gone, unless it is in a `nav` or carries a role: every
 * component that takes them off is named in the rule of the elements page, and every list it dresses in the examples
 * of the documentation carries one.
 */
#[CoversNothing]
final class ListSemanticsTest extends TestCase
{
    private const string PACKAGE = __DIR__.'/../../../';

    private const array RULES = ['doc/elements.md' => '## Lists without bullets', 'doc/fr/elements.md' => '## Les listes sans puces'];

    public function testTheComponentsThatTakeTheBulletsOffAListAreFound(): void
    {
        self::assertSame(
            [
                '.isGallery > ul',
                '[data-slot="hotspots-list"]',
                '[data-slot="dropdown-menu-content"]',
                '[data-slot="dropdown-menu-sub-content"]',
                '.isCarousel',
                '[data-slot="stepper"]',
                '[data-slot="activity-calendar-days"]',
                '[data-slot="podium-places"]',
                '[data-slot="tree"]',
                '[data-slot="tree-group"]',
                '[data-slot="file-input-list"]',
                '[data-slot="chart-legend"]',
                '[data-slot="field-error"]',
                '[data-slot="item-group"]',
                '[data-slot="timeline"]',
            ],
            $this->selectorsWithoutBullets(),
        );
    }

    public function testTheRuleOfTheElementsPageNamesEachComponentThatTakesTheBulletsOff(): void
    {
        foreach (self::RULES as $page => $heading) {
            $rule = $this->section($this->read($page), $heading);

            foreach ($this->selectorsWithoutBullets() as $selector) {
                $name = trim((string) preg_replace('/^\[data-slot=|\]$/', '', explode(' ', $selector)[0]), '."');
                self::assertStringContainsString('`'.$name.'`', $rule, \sprintf('%s does not name %s', $page, $name));
            }
        }
    }

    public function testEveryListWithoutBulletsInTheExamplesKeepsItsSemantics(): void
    {
        $lists = 0;

        foreach ($this->examples() as $where => $html) {
            $document = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, \LIBXML_NOERROR);

            foreach ($this->selectorsWithoutBullets() as $selector) {
                foreach ($document->querySelectorAll($selector) as $element) {
                    if (!\in_array($element->localName, ['ul', 'ol'], true)) {
                        continue;
                    }

                    ++$lists;
                    self::assertTrue($this->keepsItsSemantics($element), \sprintf('a list of %s in %s has no role', $selector, $where));
                }
            }
        }

        self::assertGreaterThan(0, $lists, 'the examples show lists without bullets');
    }

    private function keepsItsSemantics(Element $list): bool
    {
        return $list->hasAttribute('role') || $list->closest('nav') instanceof Element;
    }

    /**
     * @return list<string> the selectors of the components whose rule sets `list-style: none`, but the marker of a
     *                      disclosure's `summary`, which is no list
     */
    private function selectorsWithoutBullets(): array
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $this->read('css/layers/components.css'));
        preg_match_all('/([^{}]+)\{[^{}]*list-style:\s*none\b[^{}]*\}/', $css, $rules);

        $selectors = [];

        foreach ($rules[1] as $rule) {
            foreach (explode(',', $rule) as $selector) {
                $selector = trim(str_replace([':where(', ')'], '', $selector));

                if (!str_ends_with($selector, 'summary')) {
                    $selectors[] = $selector;
                }
            }
        }

        return $selectors;
    }

    /**
     * @return array<string, string> the HTML blocks of the documentation, by page and position
     */
    private function examples(): array
    {
        $examples = [];

        foreach (['doc', 'doc/fr'] as $directory) {
            $pages = glob(self::PACKAGE.$directory.'/*.md');
            self::assertNotFalse($pages);

            foreach ($pages as $page) {
                preg_match_all('/```html\n(.*?)```/s', (string) file_get_contents($page), $blocks, \PREG_OFFSET_CAPTURE);

                foreach ($blocks[1] as [$html, $offset]) {
                    $examples[$directory.'/'.basename($page).'@'.$offset] = $html;
                }
            }
        }

        return $examples;
    }

    private function section(string $page, string $heading): string
    {
        $start = strpos($page, $heading."\n");
        self::assertNotFalse($start, \sprintf('no section %s', $heading));
        $end = strpos($page, "\n## ", $start + \strlen($heading));

        return substr($page, $start, false === $end ? null : $end - $start);
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(self::PACKAGE.$path);
    }
}
