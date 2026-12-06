<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Notifications;

use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Domain\Exception\InvalidNotification;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\TrustLevels\Event\TrustLevelChanged;

/**
 * Tells a member through phil/notifications-bundle that their level changed: `trust_levels.raised` — "you can now post
 * links" — or `trust_levels.lowered`, the explanation of a loss.
 *
 * The notification is about the level reached (`trust_level:<level>`, whose label and page the application resolves)
 * and carries identifiers only: the former level, the new one, why it moved, and the privileges it opened or closed,
 * separated by `:`. The reason a moderator wrote and who they are never travel. A member whose identifier the
 * notifications refuse — longer than 190 bytes, or not ASCII — is not told, and the change stands.
 */
final readonly class TrustChangeNotifier
{
    public const string RAISED = 'trust_levels.raised';

    public const string LOWERED = 'trust_levels.lowered';

    public const string SUBJECT = 'trust_level';

    /** The length of an identifier of phil/notifications-bundle. */
    private const int MAX_PRIVILEGES_LENGTH = 190;

    public function __construct(
        private Notifications $notifications,
    ) {
    }

    public function __invoke(TrustLevelChanged $event): void
    {
        $change = $event->change;
        [$privileges, $more] = $this->privileges($change->upward ? $change->unlocked : $change->lost);

        try {
            $this->notifications->send(
                $change->upward ? self::RAISED : self::LOWERED,
                $change->member,
                new SubjectReference(self::SUBJECT, $change->to),
                array_filter([
                    'from' => $change->from,
                    'to' => $change->to,
                    'reason' => $change->reason->value,
                    'privileges' => $privileges,
                    'more' => $more,
                ], static fn (int|string $value): bool => '' !== $value && 0 !== $value),
            );
        } catch (InvalidNotification) {
            // The member's identifier is not one a notification carries: the change stands untold.
        }
    }

    /**
     * The types the bundle declares to phil/notifications-bundle, by key: on the site's centre and by e-mail, a loss of
     * high importance.
     *
     * @return array<string, array{channels: list<string>, importance: string}>
     */
    public static function types(): array
    {
        return [
            self::RAISED => ['channels' => ['site', 'email'], 'importance' => 'medium'],
            self::LOWERED => ['channels' => ['site', 'email'], 'importance' => 'high'],
        ];
    }

    /**
     * The privileges joined by `:` as long as they fit in one identifier, and how many more did not fit.
     *
     * @param list<string> $privileges
     *
     * @return array{string, int}
     */
    private function privileges(array $privileges): array
    {
        $joined = '';

        foreach ($privileges as $index => $privilege) {
            $next = '' === $joined ? $privilege : $joined.':'.$privilege;

            if (\strlen($next) > self::MAX_PRIVILEGES_LENGTH) {
                return [$joined, \count($privileges) - $index];
            }

            $joined = $next;
        }

        return [$joined, 0];
    }
}
