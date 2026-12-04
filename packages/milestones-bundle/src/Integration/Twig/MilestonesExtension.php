<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Integration\Twig;

use Phil\Milestones\Progress;
use Phil\MilestonesBundle\Application\GoalDefinition;
use Phil\MilestonesBundle\Application\Milestones;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * The goals in Twig: `milestones_goal()` and `milestones_progress()` give a goal and where it stands, for a template of
 * the application's own; `milestones_bar()` renders `@PhilMilestones/progress.html.twig`, which the application
 * overrides like any bundle template.
 */
final readonly class MilestonesExtension
{
    public const string TEMPLATE = '@PhilMilestones/progress.html.twig';

    public function __construct(
        private Milestones $milestones,
    ) {
    }

    #[AsTwigFunction(name: 'milestones_goal')]
    public function goal(string $goalId): GoalDefinition
    {
        return $this->milestones->goal($goalId);
    }

    #[AsTwigFunction(name: 'milestones_progress')]
    public function progress(string $goalId): Progress
    {
        return $this->milestones->progress($goalId);
    }

    /**
     * @param array<string, mixed> $context more variables for the template: `title`, the heading, and `texts`, the
     *                                      words it shows
     */
    #[AsTwigFunction(name: 'milestones_bar', needsEnvironment: true, isSafe: ['html'])]
    public function bar(Environment $twig, string $goalId, array $context = []): string
    {
        return $twig->render(self::TEMPLATE, ['goal' => $this->goal($goalId), 'progress' => $this->progress($goalId), ...$context]);
    }
}
