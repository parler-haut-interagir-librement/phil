<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application;

use Phil\PressKitBundle\Domain\Biography;
use Phil\PressKitBundle\Domain\Fact;
use Phil\PressKitBundle\Domain\Link;
use Phil\PressKitBundle\Domain\PressRelease;
use Phil\PressKitBundle\Domain\Quote;

/**
 * The texts of the archive, in Markdown: the kit in `press-kit.md`, each release in a file of its own. They are written
 * in the language the kit was written in; the headings are given by the application, already translated.
 */
final readonly class PressKitText
{
    public const array HEADINGS = [
        'facts' => 'Fact sheet',
        'description' => 'Description',
        'history' => 'History',
        'features' => 'Features',
        'logos' => 'Logos',
        'team' => 'Team',
        'quotes' => 'What the press says',
        'awards' => 'Awards',
        'links' => 'Links',
        'contact' => 'Press contact',
        'credits' => 'Credits and licenses',
    ];

    /** @var array<string, string> */
    private array $headings;

    /**
     * @param array<string, string> $headings the headings, by section, that replace those of HEADINGS
     */
    public function __construct(array $headings = [])
    {
        $this->headings = $headings + self::HEADINGS;
    }

    /**
     * @param array<string, string> $files the medium of each file of the archive, by its name: their credits and
     *                                     licenses close the text
     */
    public function kit(ShownPressKit $shown, array $files = []): string
    {
        $kit = $shown->kit;
        $sections = ['# '.$kit->name];

        if ([] !== $kit->facts) {
            $sections[] = $this->heading('facts')."\n\n".implode("\n", array_map(static fn (Fact $fact): string => \sprintf('- **%s:** %s', $fact->label, $fact->value), $kit->facts));
        }

        foreach (['description' => $kit->description, 'history' => $kit->history, 'logos' => $kit->logoGuidelines] as $section => $text) {
            if (null !== $text) {
                $sections[] = $this->heading($section)."\n\n".$text;
            }
        }

        if ([] !== $kit->features) {
            $sections[] = $this->heading('features')."\n\n".$this->items($kit->features);
        }

        if ([] !== $kit->biographies) {
            $sections[] = $this->heading('team')."\n\n".implode("\n\n", array_map(static fn (Biography $biography): string => \sprintf('### %s%s', $biography->name, null === $biography->role ? '' : ', '.$biography->role)."\n\n".$biography->text, $kit->biographies));
        }

        if ([] !== $kit->quotes) {
            $sections[] = $this->heading('quotes')."\n\n".implode("\n\n", array_map(static fn (Quote $quote): string => '> '.str_replace("\n", "\n> ", $quote->text)."\n\n— ".$quote->source.(null === $quote->url ? '' : ' <'.$quote->url.'>'), $kit->quotes));
        }

        if ([] !== $kit->awards) {
            $sections[] = $this->heading('awards')."\n\n".$this->items($kit->awards);
        }

        if ([] !== $kit->links) {
            $sections[] = $this->heading('links')."\n\n".implode("\n", array_map(static fn (Link $link): string => \sprintf('- %s: <%s>', $link->label, $link->url), $kit->links));
        }

        $contact = array_filter([$kit->contactName, null === $kit->contactEmail ? null : '<'.$kit->contactEmail.'>'], static fn (?string $part): bool => null !== $part);

        if ([] !== $contact) {
            $sections[] = $this->heading('contact')."\n\n".implode(' ', $contact);
        }

        $credits = [];

        foreach ($files as $name => $medium) {
            $written = array_filter([$shown->media[$medium]->credit ?? null, $shown->media[$medium]->license ?? null], static fn (?string $part): bool => null !== $part);

            if ([] !== $written) {
                $credits[] = \sprintf('`%s`: %s', $name, implode(', ', $written));
            }
        }

        if ([] !== $credits) {
            $sections[] = $this->heading('credits')."\n\n".$this->items($credits);
        }

        return implode("\n\n", $sections)."\n";
    }

    public function release(PressRelease $release): string
    {
        $text = '# '.$release->title."\n\n".$release->date->format('Y-m-d');

        if (null !== $release->dateline) {
            $text .= ' — '.$release->dateline;
        }

        if (null !== $release->summary) {
            $text .= "\n\n**".$release->summary.'**';
        }

        return $text."\n\n".$release->body."\n";
    }

    /**
     * The name of the file of a release in the archive: its date, then its key.
     */
    public static function releaseFile(PressRelease $release): string
    {
        return \sprintf('releases/%s-%s.md', $release->date->format('Y-m-d'), $release->key);
    }

    private function heading(string $section): string
    {
        return '## '.$this->headings[$section];
    }

    /**
     * @param list<string> $items
     */
    private function items(array $items): string
    {
        return implode("\n", array_map(static fn (string $item): string => '- '.$item, $items));
    }
}
