<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Integration\Twig;

use Phil\TimelineBundle\Application\ChronicleView;
use Phil\TimelineBundle\Application\Chronology;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * The chronicle view, registered when `phil_timeline.chronicle` is on: `timeline_chronicle('campaign')` writes a
 * timeline by place, `timeline_chronicle_view('campaign')` gives it to a template of the application.
 */
final readonly class ChronicleExtension
{
    public const string TEMPLATE = '@PhilTimeline/chronicle.html.twig';

    public function __construct(private Chronology $chronology)
    {
    }

    /**
     * A timeline by place, each place a list of its entries, with its coordinates in `data-latitude` and
     * `data-longitude` for a map to read.
     *
     * @param array{level?: int, title?: string} $options `level`, the level of its heading, 2 by default; `title`, the
     *                                                    heading instead of the timeline's title
     */
    #[AsTwigFunction('timeline_chronicle', needsEnvironment: true, isSafe: ['html'])]
    public function render(Environment $twig, string $name, array $options = []): string
    {
        return $twig->render(self::TEMPLATE, [
            'chronicle' => $this->chronology->chronicle($name),
            'level' => TimelineExtension::level($options['level'] ?? 2),
            'title' => $options['title'] ?? null,
        ]);
    }

    #[AsTwigFunction('timeline_chronicle_view')]
    public function view(string $name): ChronicleView
    {
        return $this->chronology->chronicle($name);
    }
}
