<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Infrastructure\Discord;

use InvalidArgumentException;
use Phil\ChatCommunity\Application\Port\AnnouncementOptions;
use Phil\ChatCommunity\Domain\Announcement\Announcement;
use Symfony\Component\Notifier\Bridge\Discord\DiscordOptions;

/**
 * The options of the Discord webhook transport: `allowed_mentions` always sent, so Discord parses no mention out of
 * the text and notifies only whom the announcement names.
 */
final class DiscordAnnouncementOptions implements AnnouncementOptions
{
    public const int SUPPRESS_NOTIFICATIONS = 1 << 12;

    /** Discord takes at most this many role ids, and as many member ids, in `allowed_mentions`. */
    public const int MAXIMUM_IDS = 100;

    public function for(Announcement $announcement): DiscordOptions
    {
        $mentions = $announcement->mentions;
        $allowed = ['parse' => $mentions->everyone ? ['everyone'] : []];

        if ([] !== $mentions->roles) {
            $allowed['roles'] = $this->ids($mentions->roles, 'role');
        }

        if ([] !== $mentions->users) {
            $allowed['users'] = $this->ids($mentions->users, 'member');
        }

        $options = ['allowed_mentions' => $allowed];

        if ($announcement->silent) {
            $options['flags'] = self::SUPPRESS_NOTIFICATIONS;
        }

        return new DiscordOptions($options);
    }

    /**
     * @param list<non-empty-string> $ids
     *
     * @return list<non-empty-string>
     */
    private function ids(array $ids, string $what): array
    {
        if (\count($ids) > self::MAXIMUM_IDS) {
            throw new InvalidArgumentException(\sprintf('An announcement mentions %d of each kind at most.', self::MAXIMUM_IDS));
        }

        foreach ($ids as $id) {
            Snowflake::assert($id, $what);
        }

        return $ids;
    }
}
