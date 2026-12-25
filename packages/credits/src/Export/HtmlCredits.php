<?php

declare(strict_types=1);

namespace Phil\Credits\Export;

use Phil\CreationDisclosure\CreationDisclosure;
use Phil\Credits\Attribution;
use Phil\Credits\Credit;
use Phil\Credits\CreditGroup;
use Phil\Credits\Credits;
use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\RightsLine;
use Phil\Credits\Internal\Segment;
use Phil\Credits\Internal\Text;
use Phil\Credits\LocalizedText;
use Phil\Credits\Rights;
use Phil\Credits\Role;
use Phil\Credits\Terms;

/**
 * The credits page of a work as HTML, without style: a heading and a list for each group, then the works used, the use
 * of generative AI and the rights. Every text is escaped, a text in another language carries its `lang`, and names are
 * isolated from the direction of the text around them.
 */
final readonly class HtmlCredits
{
    /**
     * @param int    $headingLevel the level of its headings, 2 to 6: one below the title of the page
     * @param string $idPrefix     starts the id of each heading; another one for a second list on the same page
     *
     * @throws InvalidCredits
     */
    public function __construct(
        private Terms $terms,
        private int $headingLevel = 2,
        private string $idPrefix = 'credits',
    ) {
        Text::id($idPrefix, 'prefix of the ids');

        if ($headingLevel < 2 || $headingLevel > 6) {
            throw InvalidCredits::because('the heading level is not from 2 to 6');
        }
    }

    public function render(Credits $credits): string
    {
        $sections = array_map($this->group(...), $credits->groups);

        if ([] !== $credits->attributions) {
            $sections[] = $this->section('works-used', $this->escape($this->terms->attributionsHeading), $this->items(array_map($this->attribution(...), $credits->attributions)));
        }

        if ($credits->disclosure instanceof CreationDisclosure && [] !== $credits->disclosure->parts()) {
            $sections[] = $this->section('generative-ai', $this->escape($this->terms->disclosureHeading), $this->disclosure($credits->disclosure));
        }

        $sections[] = $this->section('rights', $this->escape($this->terms->rightsHeading), '<p>'.$this->rights($credits->rights).'</p>'."\n");

        return '<div class="phil-credits">'."\n".implode('', $sections).'</div>'."\n";
    }

    /**
     * A group without credits is left out.
     */
    private function group(CreditGroup $group): string
    {
        if ([] === $group->credits) {
            return '';
        }

        $heading = $group->heading instanceof LocalizedText ? $this->localized($group->heading) : $this->escape($group->title($this->terms));

        return $this->section('group-'.$group->id, $heading, $this->items(array_map(fn (Credit $credit): string => $this->credit($credit, $group->showRoles), $group->credits)));
    }

    private function credit(Credit $credit, bool $showRoles): string
    {
        $html = '<span class="phil-credits-name">'.$this->link('<bdi>'.$this->escape($credit->contributor->name).'</bdi>', $credit->contributor->url).'</span>';

        if ($showRoles && [] !== $credit->roles) {
            $html .= $this->escape($this->terms->colon).'<span class="phil-credits-roles">'.implode(', ', array_map($this->role(...), $credit->roles)).'</span>';
        }

        return $html.($credit->note instanceof LocalizedText ? ' <span class="phil-credits-note">('.$this->localized($credit->note).')</span>' : '');
    }

    private function role(Role $role): string
    {
        return $role->label instanceof LocalizedText ? $this->localized($role->label) : $this->escape($role->text($this->terms));
    }

    private function attribution(Attribution $attribution): string
    {
        $mention = '<bdi>'.$this->escape($attribution->mention).'</bdi>';
        $html = null === $attribution->title
            ? $this->link($mention, $attribution->url)
            : '<cite>'.$this->link('<bdi>'.$this->escape($attribution->title).'</bdi>', $attribution->url).'</cite>, '.$mention;

        // The full stop the credit line lacks, outside the link.
        $html .= substr(RightsLine::sentence($attribution->mention), \strlen($attribution->mention)).' <span class="phil-credits-rights">'.$this->rights($attribution->rights).'</span>';

        return $html.($attribution->changes instanceof LocalizedText
            ? ' <span class="phil-credits-changes">'.$this->escape($this->terms->changes.$this->terms->colon).$this->segment(RightsLine::localized($attribution->changes, $this->terms)).'</span>'
            : '');
    }

    private function disclosure(CreationDisclosure $disclosure): string
    {
        $items = [];

        foreach ($disclosure->parts() as $part) {
            $items[] = $this->escape($this->terms->part($part).$this->terms->colon.$this->terms->generativeAi($disclosure->generativeAiOf($part)));
        }

        return $this->items($items);
    }

    private function rights(Rights $rights): string
    {
        return implode(' ', array_map($this->segment(...), RightsLine::segments($rights, $this->terms)));
    }

    private function segment(Segment $segment): string
    {
        $html = $this->link($this->escape($segment->text), $segment->url);

        if (null !== $segment->name) {
            $after = str_ends_with($segment->text, $segment->name) ? '' : '.';
            $before = substr($segment->text, 0, -\strlen($segment->name) - \strlen($after));
            $html = $this->escape($before).'<bdi>'.$this->escape($segment->name).'</bdi>'.$after;
        }

        return null === $segment->language ? $html : '<span lang="'.$this->escape($segment->language).'">'.$html.'</span>';
    }

    private function localized(LocalizedText $text): string
    {
        $language = RightsLine::foreign($text->languageFor($this->terms->language), $this->terms);
        $html = $this->escape($text->in($this->terms->language));

        return null === $language ? $html : '<span lang="'.$this->escape($language).'">'.$html.'</span>';
    }

    /**
     * @param list<string> $items
     */
    private function items(array $items): string
    {
        // Safari drops the list semantics of a list styled without markers, unless its role is written.
        return '<ul role="list">'."\n".implode('', array_map(static fn (string $item): string => '<li>'.$item.'</li>'."\n", $items)).'</ul>'."\n";
    }

    private function section(string $id, string $heading, string $body): string
    {
        return \sprintf('<h%1$d id="%2$s">%3$s</h%1$d>'."\n".'%4$s', $this->headingLevel, $this->escape($this->idPrefix.'-'.$id), $heading, $body);
    }

    private function link(string $html, ?string $url): string
    {
        return null === $url ? $html : '<a href="'.$this->escape($url).'">'.$html.'</a>';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
