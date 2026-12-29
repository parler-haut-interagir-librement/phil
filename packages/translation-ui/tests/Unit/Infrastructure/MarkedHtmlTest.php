<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Infrastructure;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\MarkedSegment;
use Phil\TranslationUi\Application\TextMarks;
use Phil\TranslationUi\Infrastructure\Html\MarkedHtml;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * In the pages of the tests, `[1:texte]` stands for a text marked with the number 1, and in what comes out, `{1}` for the
 * link to it.
 */
#[CoversClass(MarkedHtml::class)]
final class MarkedHtmlTest extends TestCase
{
    #[DataProvider('parts')]
    public function testEachTextHasTheLinkToItsTranslation(string $html, string $expected): void
    {
        self::assertSame($expected, $this->linked($html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function parts(): iterable
    {
        yield 'a paragraph' => ['<p>Ah, [1:texte].</p>', '<p>Ah, {1}texte.</p>'];
        yield 'two texts' => ['<p>[1:un] [2:deux]</p>', '<p>{1}un {2}deux</p>'];
        yield 'elements in the text' => ['<p>[1:un <b>gros</b> texte]</p>', '<p>{1}un <b>gros</b> texte</p>'];
        yield 'a text in another' => ['<p>[1:un [2:petit] texte]</p>', '<p>{1}un {2}petit texte</p>'];
        yield 'twice the same text' => ['<p>[1:un]</p><p>[1:un]</p>', '<p>{1}un</p><p>{1}un</p>'];
        yield 'a link inside a paragraph' => ['<p>Lire <a href="/a">[1:un texte]</a>.</p>', '<p>Lire <a href="/a">un texte</a>{1}.</p>'];
        yield 'an element in a link' => ['<a href="/a"><b>[1:un]</b></a>', '<a href="/a"><b>un</b></a>{1}'];
        yield 'a button in a label' => ['<label>[1:un] <button>[2:deux]</button></label>', '<label>un <button>deux</button></label>{2}{1}'];
        yield 'a drawing' => ['<svg><text>[1:un]</text></svg>', '<svg><text>un</text></svg>{1}'];
        yield 'a formula' => ['<math><mtext>[1:un]</mtext></math>', '<math><mtext>un</mtext></math>{1}'];
        yield 'a tab' => ['<div role="tab">[1:un]</div>', '<div role="tab">un</div>{1}'];
        yield 'a summary' => ['<details><summary>[1:un]</summary>x</details>', '<details><summary>un</summary>{1}x</details>'];
        yield 'an attribute' => ['<img alt="[1:un]" src="a.png">', '<img alt="un" src="a.png">(1)'];
        yield 'two attributes' => ['<img alt="[2:deux]" title="[1:un]" src="a.png">', '<img alt="deux" title="un" src="a.png">(1)(2)'];
        yield 'an attribute, and shown elsewhere' => ['<p title="[1:un]">[1:un]</p>', '<p title="un">{1}un</p>'];
        yield 'an option' => ['<select><option>[1:un]</option></select>', '<select><option>un</option></select>(1)'];
        yield 'a field' => ['<textarea>[1:un]</textarea>', '<textarea>un</textarea>(1)'];
        yield 'a script' => ['<script>const a = "[1:un]";</script>', '<script>const a = "un";</script>(1)'];
        yield 'a template, which is not in the page' => ['<template><p>[1:un]</p></template>', '<template><p>un</p></template>'];
        yield 'a number nobody gave' => ['<p>[9:un]</p>', '<p>un</p>'];
        yield 'a text cut short' => ['<p>'.mb_substr(TextMarks::wrap(1, 'un texte'), 0, 5).'</p>', '<p>{1}un</p>'];
        yield 'an end alone' => ['<p>un'.TextMarks::CLOSE.' texte</p>', '<p>un texte</p>'];
        yield 'a comment' => ['<!--[1:un]--><p>a</p>', '<!--un--><p>a</p>'];
        yield 'no mark' => ['<p>un &amp; <br>deux</p>', '<p>un &amp; <br>deux</p>'];
        yield 'signs of HTML' => ['<p>[1:&lt;b&gt; &amp;amp;]</p>', '<p>{1}&lt;b&gt; &amp;amp;</p>'];
        yield 'brackets in an attribute' => ['<p title="[1:&lt;b&gt;] &lt;i&gt;">a</p>', '<p title="&lt;b&gt; &lt;i&gt;">a</p>(1)'];
        yield 'the end of a noscript in an attribute' => ['<noscript><img alt="&lt;/noscript&gt;&lt;script&gt;alert(1)&lt;/script&gt;"></noscript><p>[1:un]</p>', '<noscript><img alt="&lt;/noscript&gt;&lt;script&gt;alert(1)&lt;/script&gt;"></noscript><p>{1}un</p>'];
        yield 'nothing' => ['', ''];
    }

    public function testTheListOfTheTextsThatHoldNoLink(): void
    {
        $html = MarkedHtml::link($this->marked('<img alt="[1:un]">'), [1 => $this->segment(1, '<i>"Un"</i>')], static fn (): string => '/t?a=1&b="2"', static fn (string $excerpt): string => 'Traduire '.$excerpt, 'Textes <cachés>');

        self::assertSame('<img alt="un"><aside class="phil-translation-hidden" aria-labelledby="phil-translation-hidden-title"><h2 id="phil-translation-hidden-title">Textes &lt;cachés&gt;</h2><ul><li><a class="phil-translation-mark" href="/t?a=1&amp;b=&quot;2&quot;" aria-label="Traduire &lt;i&gt;&quot;Un&quot;&lt;/i&gt;">&lt;i&gt;"Un"&lt;/i&gt;</a></li></ul></aside>', $html);
    }

    public function testTheLinkBesideAText(): void
    {
        $html = MarkedHtml::link($this->marked('<p>[1:un]</p>'), [1 => $this->segment(1, 'Un')], static fn (MarkedSegment $segment): string => '/t/'.$segment->key, static fn (string $excerpt): string => 'Traduire '.$excerpt, '');

        self::assertSame('<p><a class="phil-translation-mark" href="/t/k1" aria-label="Traduire Un">✎</a>un</p>', $html);
    }

    /**
     * A page keeps its doctype and its characters; the marks of its title are listed at its end.
     */
    public function testAWholePage(): void
    {
        $html = $this->linked('<!DOCTYPE html><html lang="fr"><head><meta charset="ISO-8859-1"><title>[1:Été]</title></head><body><p>[2:œuvre 日本]</p></body></html>');

        self::assertSame('<!DOCTYPE html><html lang="fr"><head><meta charset="ISO-8859-1"><title>Été</title></head><body><p>{2}œuvre 日本</p>(1)</body></html>', $html);
        self::assertStringStartsWith('<html><head></head><body><p>{1}un</p>', $this->linked('<HTML><p>[1:un]</p>'));
    }

    /**
     * A browser reads what is in a `<noscript>` up to its first end tag, wherever it is: the caption of an image drawn there
     * must not hold one.
     */
    public function testAnAttributeOfAWholePageKeepsItsBracketsEscaped(): void
    {
        $caption = '&lt;/noscript&gt;&lt;script&gt;alert(1)&lt;/script&gt;';
        $html = $this->linked('<!DOCTYPE html><html><body><h1>[1:un]</h1><noscript><img alt="'.$caption.'"></noscript></body></html>');

        self::assertStringContainsString('<noscript><img alt="'.$caption.'"></noscript>', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    #[DataProvider('highlights')]
    public function testTheTextAskedForIsHighlighted(string $html, string $expected): void
    {
        self::assertSame($expected, $this->linked($html, 'k1'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function highlights(): iterable
    {
        yield 'a text' => ['<p>Ah, [1:un] [2:deux]</p>', '<p>Ah, {1}<mark id="phil-translated">un</mark> {2}deux</p>'];
        yield 'with its elements' => ['<p>[1:un <b>gros</b> texte] !</p>', '<p>{1}<mark id="phil-translated">un <b>gros</b> texte</mark> !</p>'];
        yield 'with a text inside' => ['<p>[1:un [2:petit] texte] !</p>', '<p>{1}<mark id="phil-translated">un {2}petit texte</mark> !</p>'];
        yield 'inside another text' => ['<p>[2:un [1:petit] texte] !</p>', '<p>{2}un {1}<mark id="phil-translated">petit</mark> texte !</p>'];
        yield 'in a link' => ['<p><a href="/">[1:un]</a> !</p>', '<p><a href="/"><mark id="phil-translated">un</mark></a>{1} !</p>'];
        yield 'twice: the first' => ['<p>[1:un]</p><p>[1:un]</p>', '<p>{1}<mark id="phil-translated">un</mark></p><p>{1}un</p>'];
        yield 'closed in another element' => ['<p>'.self::start(1).'un</p><p>deux'.TextMarks::CLOSE.'</p>', '<p>{1}<mark id="phil-translated">un</mark></p><p>deux</p>'];
        yield 'never closed' => ['<p>'.self::start(1).'un <b>deux</b></p><p>x</p>', '<p>{1}<mark id="phil-translated">un <b>deux</b></mark></p><p>x</p>'];
        yield 'in an attribute' => ['<img alt="[1:un]">', '<img alt="un">(1)'];
        yield 'another text' => ['<p>[2:deux]</p>', '<p>{2}deux</p>'];
    }

    private function linked(string $html, ?string $highlighted = null): string
    {
        $linked = MarkedHtml::link(
            $this->marked($html),
            [1 => $this->segment(1), 2 => $this->segment(2)],
            static fn (MarkedSegment $segment): string => $segment->key,
            static fn (string $excerpt): string => $excerpt,
            'Hidden',
            $highlighted,
        );
        self::assertFalse(TextMarks::isIn($linked));
        $linked = (string) preg_replace('~<a class="phil-translation-mark" href="k(\d)" aria-label="e\d">✎</a>~', '{$1}', $linked);
        $linked = (string) preg_replace('~<li><a class="phil-translation-mark" href="k(\d)" aria-label="e\d">e\d</a></li>~', '($1)', $linked);

        return (string) preg_replace('~<aside [^>]+><h2 [^>]+>Hidden</h2><ul>(.+)</ul></aside>~', '$1', $linked);
    }

    private function marked(string $html): string
    {
        return strtr((string) preg_replace_callback('~\[(\d):~', static fn (array $match): string => self::start((int) $match[1]), $html), [']' => TextMarks::CLOSE]);
    }

    private static function start(int $number): string
    {
        return mb_substr(TextMarks::wrap($number, ''), 0, -1);
    }

    private function segment(int $number, ?string $excerpt = null): MarkedSegment
    {
        return new MarkedSegment('page:1', LanguageTag::of('fr'), 'k'.$number, $excerpt ?? 'e'.$number);
    }
}
