<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Integration\Twig;

use Phil\TimelineBundle\Application\Chronology;
use Phil\TimelineBundle\Application\DateWriter;
use Phil\TimelineBundle\Application\Texts;
use Phil\TimelineBundle\Application\TimelineView;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * Timelines in templates: `timeline('career')` writes one as an ordered list, `timeline_view('career')` gives its
 * entries to a template of the application, `date|timeline_date` writes a date as a reader says it.
 */
final readonly class TimelineExtension
{
    public const string TEMPLATE = '@PhilTimeline/timeline.html.twig';

    public function __construct(
        private Chronology $chronology,
        private DateWriter $writer,
        private Texts $texts,
    ) {
    }

    /**
     * A timeline as an ordered list, readable without a script and by a screen reader.
     *
     * @param array{level?: int, by?: 'era'|'thread', title?: string} $options `level`, the level of its heading, 2 by
     *                                                                         default; `by`, `era` or `thread`; `title`,
     *                                                                         the heading instead of the timeline's title
     */
    #[AsTwigFunction('timeline', needsEnvironment: true, isSafe: ['html'])]
    public function render(Environment $twig, string $name, array $options = []): string
    {
        return $twig->render(self::TEMPLATE, [
            'view' => $this->chronology->view($name),
            'level' => self::level($options['level'] ?? 2),
            'by' => 'thread' === ($options['by'] ?? 'era') ? 'thread' : 'era',
            'title' => $options['title'] ?? null,
        ]);
    }

    #[AsTwigFunction('timeline_view')]
    public function view(string $name): TimelineView
    {
        return $this->chronology->view($name);
    }

    /**
     * A date as a reader says it; a text is read in the notation of {@see FuzzyDate::parse()}.
     */
    #[AsTwigFilter('timeline_date')]
    public function date(FuzzyDate|string $date, ?string $locale = null): string
    {
        return $this->writer->write(\is_string($date) ? FuzzyDate::parse($date) : $date, $locale);
    }

    /**
     * A span from a start to an end. Without an end, the start alone, or, when the span is open, "since" the start:
     * an entry without an end happened at its date, an era without an end still lasts.
     */
    #[AsTwigFunction('timeline_span')]
    public function span(FuzzyDate $start, ?FuzzyDate $end = null, ?string $locale = null, bool $open = false): string
    {
        if (!$end instanceof FuzzyDate) {
            return $open ? $this->writer->span($start, null, $locale) : $this->writer->write($start, $locale);
        }

        return $end->equals($start) ? $this->writer->write($start, $locale) : $this->writer->span($start, $end, $locale);
    }

    /**
     * A text of the bundle's domain `phil_timeline`, from the translator when the application has one.
     *
     * @param array<string, string|int> $parameters
     */
    #[AsTwigFunction('timeline_text')]
    public function text(string $key, array $parameters = []): string
    {
        return $this->texts->text($key, $parameters);
    }

    /**
     * A heading level from 1 to 6: a level outside is brought back to the nearest.
     */
    public static function level(mixed $level): int
    {
        return max(1, min(6, \is_int($level) ? $level : 2));
    }
}
