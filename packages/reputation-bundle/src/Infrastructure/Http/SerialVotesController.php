<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Http;

use Phil\ReputationBundle\Application\Contract\SerialVotesInterface;
use Phil\ReputationBundle\Infrastructure\Security\ReputationVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The serial votes annulled lately, for the moderators: who recognized whom, on which day, how many times.
 */
final readonly class SerialVotesController
{
    public const string ROUTE = 'phil_reputation_serial_votes';

    public function __construct(
        private SerialVotesInterface $votes,
        private AuthorizationCheckerInterface $access,
        private Environment $twig,
        private string $layout,
    ) {
    }

    public function __invoke(): Response
    {
        if (!$this->access->isGranted(ReputationVoter::REVIEW)) {
            throw new AccessDeniedException('Only a moderator of the reputation reads the serial votes.');
        }

        return new Response($this->twig->render('@PhilReputation/serial_votes.html.twig', [
            'layout' => $this->layout,
            'votes' => $this->votes->latest(),
        ]), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }
}
