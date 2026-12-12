<?php

declare(strict_types=1);

namespace Phil\LandingPages\Rendering;

use Phil\LandingPages\Exception\FormsUnavailable;
use Phil\LandingPages\Exception\UnsupportedSection;
use Phil\LandingPages\LandingPage;
use Phil\LandingPages\Section\Action;
use Phil\LandingPages\Section\Benefits;
use Phil\LandingPages\Section\CallToAction;
use Phil\LandingPages\Section\Faq;
use Phil\LandingPages\Section\Form;
use Phil\LandingPages\Section\Hero;
use Phil\LandingPages\Section\Image;
use Phil\LandingPages\Section\Proof;
use Phil\LandingPages\Section\Section;

/**
 * Writes a page as plain HTML for the site's layout: classes the theme styles, every text escaped, answers folded in
 * <details>, and no script or inline style, so that a landing page weighs no more than an ordinary content page.
 */
final readonly class LandingPageRenderer
{
    /**
     * @param string $classPrefix the prefix of every class the renderer writes, for the theme's stylesheet
     */
    public function __construct(
        private ?FormEmbedder $forms = null,
        private string $classPrefix = 'landing',
    ) {
    }

    /**
     * @throws FormsUnavailable   when the page shows a form and no FormEmbedder was given
     * @throws UnsupportedSection when the page holds a section of the application's own
     */
    public function render(LandingPage $page): RenderedPage
    {
        // The page's one <h1> is the opening hero's headline; a page that opens otherwise is headed by its title.
        $opensWithHero = $page->sections[0] instanceof Hero;
        $body = $opensWithHero ? '' : '<h1 class="'.$this->class('title').'">'.$this->escape($page->title).'</h1>';

        foreach ($page->sections as $position => $section) {
            $body .= $this->section($section, 0 === $position);
        }

        return new RenderedPage(
            '<article class="'.$this->class('page').'">'.$body.'</article>',
            $this->head($page),
            $page->noindex ? ['X-Robots-Tag' => 'noindex'] : [],
        );
    }

    /**
     * @throws FormsUnavailable
     * @throws UnsupportedSection
     */
    private function section(Section $section, bool $first): string
    {
        $content = match (true) {
            $section instanceof Hero => $this->hero($section, $first),
            $section instanceof Proof => $this->title($section->title).$this->proof($section),
            $section instanceof Benefits => $this->title($section->title).$this->benefits($section),
            $section instanceof CallToAction => $this->title($section->title).$this->paragraphs($section->note).$this->action($section->action),
            $section instanceof Faq => $this->title($section->title).$this->faq($section),
            $section instanceof Form => $this->title($section->title).$this->form($section),
            default => throw UnsupportedSection::for($section),
        };

        return '<section class="'.$this->class($section->kind()->value).'">'.$content.'</section>';
    }

    private function hero(Hero $hero, bool $first): string
    {
        return '<'.($first ? 'h1' : 'h2').'>'.$this->escape($hero->headline).'</'.($first ? 'h1' : 'h2').'>'
            .(null === $hero->lead ? '' : '<p class="'.$this->class('lead').'">'.$this->brokenLines($hero->lead).'</p>')
            .($hero->image instanceof Image ? $this->image($hero->image, $first) : '')
            .($hero->action instanceof Action ? $this->action($hero->action) : '');
    }

    private function proof(Proof $proof): string
    {
        $items = '';

        foreach ($proof->testimonials as $testimonial) {
            $items .= '<li><figure><blockquote>'.$this->paragraphs($testimonial->quote).'</blockquote><figcaption>'
                .$this->escape($testimonial->author)
                .(null === $testimonial->role ? '' : ', <span class="'.$this->class('role').'">'.$this->escape($testimonial->role).'</span>')
                .'</figcaption></figure></li>';
        }

        return '<ul>'.$items.'</ul>';
    }

    private function benefits(Benefits $benefits): string
    {
        $items = '';

        foreach ($benefits->benefits as $benefit) {
            $items .= '<li><h3>'.$this->escape($benefit->title).'</h3>'.$this->paragraphs($benefit->text).'</li>';
        }

        return '<ul>'.$items.'</ul>';
    }

    private function faq(Faq $faq): string
    {
        $items = '';

        foreach ($faq->questions as $question) {
            $items .= '<details><summary>'.$this->escape($question->question).'</summary>'.$this->paragraphs($question->answer).'</details>';
        }

        return $items;
    }

    /**
     * @throws FormsUnavailable
     */
    private function form(Form $form): string
    {
        return ($this->forms ?? throw FormsUnavailable::for($form->form))->embed($form->form);
    }

    private function action(Action $action): string
    {
        return '<p><a class="'.$this->class('action').'" href="'.$this->escape($action->href).'">'.$this->escape($action->label).'</a></p>';
    }

    /**
     * @param bool $first a picture at the top of the page is loaded at once, any other one as the visitor nears it
     */
    private function image(Image $image, bool $first): string
    {
        return '<img src="'.$this->escape($image->src).'" alt="'.$this->escape($image->alt).'"'
            .(null === $image->width ? '' : ' width="'.$image->width.'"')
            .(null === $image->height ? '' : ' height="'.$image->height.'"')
            .($first ? '' : ' loading="lazy"')
            .'>';
    }

    private function title(?string $title): string
    {
        return null === $title ? '' : '<h2>'.$this->escape($title).'</h2>';
    }

    /**
     * A blank line starts a paragraph; a single line break stays a line break.
     */
    private function paragraphs(?string $text): string
    {
        if (null === $text) {
            return '';
        }

        $paragraphs = '';
        $lines = [];

        // The texts are trimmed: the last line holds text, and closes the last paragraph.
        foreach ([...$this->lines($text), ''] as $line) {
            if ('' !== trim($line)) {
                $lines[] = $this->escape($line);
            } elseif ([] !== $lines) {
                $paragraphs .= '<p>'.implode('<br>', $lines).'</p>';
                $lines = [];
            }
        }

        return $paragraphs;
    }

    private function brokenLines(string $text): string
    {
        return implode('<br>', array_map($this->escape(...), $this->lines($text)));
    }

    /**
     * @return list<string>
     */
    private function lines(string $text): array
    {
        return explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    }

    private function head(LandingPage $page): string
    {
        return '<title>'.$this->escape($page->title).'</title>'
            .(null === $page->description ? '' : '<meta name="description" content="'.$this->escape($page->description).'">')
            .($page->noindex ? '<meta name="robots" content="noindex">' : '');
    }

    private function class(string $name): string
    {
        return $this->escape($this->classPrefix.'-'.$name);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
