<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Application;

use Phil\Phone\PhoneFormat;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;
use Phil\SmsBundle\Domain\Event\RecipientOptedIn;
use Phil\SmsBundle\Domain\Event\RecipientOptedOut;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The consent of each number to receive texts. A number nobody withdrew is opted in: the application asks for the
 * consent before it sends the first text. Every change is recorded with its evidence, an unchanged one too, so that
 * the proof of a withdrawal survives a second STOP; the event leaves only when the consent changes.
 */
final readonly class Consents
{
    public function __construct(
        private ConsentStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @return bool whether the consent changed
     */
    public function optOut(PhoneNumber $phone, ConsentSource $source, string $evidence): bool
    {
        return $this->change($phone, ConsentStatus::OptedOut, $source, $evidence);
    }

    /**
     * @return bool whether the consent changed
     */
    public function optIn(PhoneNumber $phone, ConsentSource $source, string $evidence): bool
    {
        return $this->change($phone, ConsentStatus::OptedIn, $source, $evidence);
    }

    public function isOptedOut(PhoneNumber $phone): bool
    {
        return ConsentStatus::OptedOut === $this->store->latest(self::key($phone))?->status;
    }

    /**
     * Every change of a number's consent, the oldest first: the proof to show.
     *
     * @return list<ConsentRecord>
     */
    public function history(PhoneNumber $phone): array
    {
        return $this->store->history(self::key($phone));
    }

    /**
     * The number in E.164, its extension left out: the key of its consent.
     */
    public static function key(PhoneNumber $phone): string
    {
        return $phone->format(PhoneFormat::E164);
    }

    private function change(PhoneNumber $phone, ConsentStatus $status, ConsentSource $source, string $evidence): bool
    {
        $key = self::key($phone);
        $before = $this->store->latest($key)->status ?? ConsentStatus::OptedIn;
        $record = new ConsentRecord($key, $status, $this->clock->now(), $source, $evidence);
        $this->store->add($record);

        if ($before === $status) {
            return false;
        }

        $this->events?->dispatch(ConsentStatus::OptedOut === $status
            ? new RecipientOptedOut($key, $source, $record->at)
            : new RecipientOptedIn($key, $source, $record->at));

        return true;
    }
}
