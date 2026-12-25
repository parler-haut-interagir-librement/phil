<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Conversation;

use Override;
use Phil\CarpoolBundle\Application\Contract\MessageLinks;
use Phil\ConversationBundle\Infrastructure\Http\ConversationController;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The page of `phil/conversation-bundle` that starts a private conversation with a member, when its routes are
 * imported.
 */
final readonly class ConversationLinks implements MessageLinks
{
    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {
    }

    #[Override]
    public function to(string $member): ?string
    {
        try {
            return $this->urls->generate(ConversationController::START_ROUTE, ['participant' => $member]);
        } catch (ExceptionInterface) {
            return null;
        }
    }
}
