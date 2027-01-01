<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Support;

use Closure;
use Override;
use RuntimeException;
use Symfony\Component\Notifier\AdminRecipientsProviderInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Component\Notifier\Recipient\RecipientInterface;

/**
 * A notifier that refuses the channels and the addresses named in `$down`, and records every try as
 * "channel>email,email", the channels of one notification joined by "+".
 */
final class FlakyNotifier implements NotifierInterface, AdminRecipientsProviderInterface
{
    /**
     * @var list<string>
     */
    public array $tries = [];

    /**
     * @param list<Recipient>              $admins
     * @param list<string>                 $down
     * @param (Closure(string): void)|null $during run during each try, given the try
     */
    public function __construct(
        private readonly array $admins = [],
        public array $down = [],
        private readonly ?Closure $during = null,
    ) {
    }

    #[Override]
    public function send(Notification $notification, RecipientInterface ...$recipients): void
    {
        $channels = $notification->getChannels(new Recipient('any@example.com'));
        $addresses = array_map(static fn (RecipientInterface $recipient): string => $recipient instanceof Recipient ? $recipient->getEmail().$recipient->getPhone() : '', array_values($recipients));
        $try = implode('+', $channels).'>'.implode(',', $addresses);
        $this->tries[] = $try;

        if ($this->during instanceof Closure) {
            ($this->during)($try);
        }

        if ([] !== array_intersect([...$channels, ...$addresses], $this->down)) {
            throw new RuntimeException('Refused.');
        }
    }

    #[Override]
    public function getAdminRecipients(): array
    {
        return $this->admins;
    }
}
