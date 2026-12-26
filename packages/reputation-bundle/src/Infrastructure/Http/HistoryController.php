<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Http;

use Phil\Reputation\ReputationRules;
use Phil\ReputationBundle\Application\Contract\CurrentMemberInterface;
use Phil\ReputationBundle\Application\Histories;
use Phil\ReputationBundle\Application\Standings;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The member's own page: the points they earned, what they may still earn today, the history that explains the number, and
 * the private "not helpful" signals. Nobody else has this page.
 */
final readonly class HistoryController
{
    public const string ROUTE = 'phil_reputation_history';

    public function __construct(
        private Standings $standings,
        private Histories $histories,
        private ReputationRules $rules,
        private CurrentMemberInterface $current,
        private Environment $twig,
        private string $layout,
        private int $lines,
    ) {
    }

    public function __invoke(): Response
    {
        $member = $this->current->current() ?? throw new AccessDeniedException('Sign in to read your reputation.');

        return new Response($this->twig->render('@PhilReputation/history.html.twig', [
            'layout' => $this->layout,
            'standing' => $this->standings->of($member),
            'history' => $this->histories->of($member, $member, $this->lines),
            'not_helpful' => $this->histories->notHelpfulOf($member),
            'rules' => $this->rules,
        ]), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }
}
