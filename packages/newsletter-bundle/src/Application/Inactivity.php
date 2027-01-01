<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Asks the subscribers who have done nothing for a long time whether they want to stay, once, then ends the
 * subscriptions of those who do not answer.
 *
 * What counts is what the person did, as `Subscriptions::recordAction()` keeps it. A click does not: most people read
 * without leaving a trace, and the clicks would measure the tracking of a campaign rather than the person. That is also
 * why someone is asked before anything ends, and why the delay to answer runs from the message that left, not from the
 * moment it was queued.
 */
final readonly class Inactivity
{
    /** The template of the message, and what marks its deliveries. */
    public const string TEMPLATE = 'stay_subscribed';

    /** How long a message queued has to leave before another is: the daily ceiling of a profile may hold it for days. */
    private const string QUEUED_FOR = 'P30D';

    public function __construct(
        private Subscriptions $subscriptions,
        private SubscriberRepository $subscribers,
        private DeliveryRepository $deliveries,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private string $askAfter = '12 months',
        private string $stopAfter = '30 days',
    ) {
    }

    /**
     * The delivery that asks a subscriber to stay, the same one all day long.
     */
    public static function delivery(string $subscriberId, DateTimeImmutable $now): Delivery
    {
        return new Delivery(self::idOf($subscriberId, $now), $subscriberId, null, self::TEMPLATE, $now);
    }

    /**
     * Whether a delivery asks its subscriber to stay, rather than sends a template of the same name for an automation.
     */
    public static function asks(Delivery $delivery): bool
    {
        return $delivery->id === self::idOf($delivery->subscriberId, $delivery->createdAt);
    }

    /**
     * @param int $limit how many are asked, and how many end, at most, one at least
     *
     * @return array{ended: int, asked: int} how many subscribers were unsubscribed, and how many were asked
     */
    public function review(int $limit): array
    {
        return ['ended' => $this->end($limit), 'asked' => $this->ask($limit)];
    }

    private function ask(int $limit): int
    {
        $now = $this->clock->now();
        $asked = 0;

        foreach ($this->subscribers->inactive($now->sub(DateInterval::createFromDateString($this->askAfter)), $now, $now->sub(new DateInterval(self::QUEUED_FOR)), $limit) as $subscriberId) {
            $delivery = self::delivery($subscriberId, $now);

            if ($this->deliveries->create($delivery)) {
                $this->bus->dispatch(new SendDelivery($delivery->id));
                ++$asked;
            }
        }

        return $asked;
    }

    private function end(int $limit): int
    {
        $before = $this->clock->now()->sub(DateInterval::createFromDateString($this->stopAfter));
        $ended = 0;

        foreach ($this->subscribers->unanswered($before, $limit) as $subscriberId) {
            // Of an answer and this, only the first one counts.
            if (!$this->subscribers->claimUnanswered($subscriberId, $before)) {
                continue;
            }

            ++$ended;

            // List by list: one they asked for meanwhile still waits for its confirmation.
            foreach ($this->subscribers->memberships($subscriberId) as $membership) {
                if ($membership->isActive()) {
                    $this->subscriptions->leave($subscriberId, $membership->listId, source: ConsentSource::Inactivity);
                }
            }
        }

        return $ended;
    }

    private static function idOf(string $subscriberId, DateTimeImmutable $now): string
    {
        return Delivery::idForKey(self::TEMPLATE.'|'.$subscriberId.'|'.intdiv($now->getTimestamp(), 86_400));
    }
}
