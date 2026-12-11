<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application;

use Phil\ChatCommunity\Application\Port\ServerMembersGateway;
use Phil\ChatCommunity\Domain\Moderation\Sanction;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * The sanctions in force on a member, as the moderators' board shows them. One whose end has passed is expired even
 * when the service still reports it; its end goes to the log, for the people allowed to read it.
 */
final readonly class ModerationBoard
{
    public function __construct(
        private ServerMembersGateway $gateway,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<Sanction>
     */
    public function activeSanctions(string $memberId): array
    {
        $now = $this->clock->now();
        $active = [];

        foreach ($this->gateway->sanctionsOf($memberId) as $sanction) {
            if ($sanction->isActiveAt($now)) {
                $active[] = $sanction;

                continue;
            }

            $this->logger->info('Chat sanction expired', [
                'member_id' => $sanction->memberId,
                'kind' => $sanction->kind->value,
                'ended_at' => $sanction->endsAt,
            ]);
        }

        return $active;
    }
}
