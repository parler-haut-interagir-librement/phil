<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Application;

use DateTimeImmutable;
use Phil\Phone\PhoneFormat;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;
use Phil\SmsBundle\Domain\Event\RecipientOptedIn;
use Phil\SmsBundle\Domain\Event\RecipientOptedOut;
use Phil\SmsBundle\Domain\InboundSms;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The consent of each number to receive texts. A number nobody withdrew is opted in: the application asks for the
 * consent before it sends the first text. Every change is recorded with its evidence, an unchanged one too, so that
 * the proof of a withdrawal survives a second STOP. The event of a consent given leaves only when the consent changes;
 * that of a withdrawal leaves each time, `repeated` when nothing changed, for a listener that failed the first time.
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
        return $this->change(new ConsentRecord(self::key($phone), ConsentStatus::OptedOut, $this->clock->now(), $source, $evidence));
    }

    /**
     * @return bool whether the consent changed
     */
    public function optIn(PhoneNumber $phone, ConsentSource $source, string $evidence): bool
    {
        return $this->change(new ConsentRecord(self::key($phone), ConsentStatus::OptedIn, $this->clock->now(), $source, $evidence));
    }

    /**
     * Records what a person texted, STOP or START. A text already read, by its identifier, changes nothing, though a
     * STOP still in force is told again. Neither does a START sent before a withdrawal, or in the same second: it was
     * delivered late, or again under another identifier. A STOP always withdraws the consent, however late, even when
     * another process reads it at the same time as a START.
     *
     * @return bool whether the consent is now what the text asked
     */
    public function text(InboundSms $sms, ConsentStatus $status): bool
    {
        $key = self::key($sms->from);
        $digest = $sms->digest();

        if (null !== $digest && $this->store->holds($key, $digest)) {
            if ($this->current($key) !== $status) {
                return false;
            }

            if (ConsentStatus::OptedOut === $status) {
                $this->events?->dispatch(new RecipientOptedOut($key, ConsentSource::Keyword, $this->clock->now(), repeated: true));
            }

            return true;
        }

        $record = new ConsentRecord($key, $status, $this->clock->now(), ConsentSource::Keyword, $sms->body, $digest, $sms->receivedAt);

        if (self::statusAfter([...$this->store->history($key), $record]) !== $status) {
            return false;
        }

        $this->change($record);

        return ConsentStatus::OptedOut === $status || $this->current($key) === $status;
    }

    public function isOptedOut(PhoneNumber $phone): bool
    {
        return ConsentStatus::OptedOut === $this->current(self::key($phone));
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

    private function current(string $key): ConsentStatus
    {
        $last = $this->store->latest($key);

        // Only a texted START may be the last record without giving the consent back.
        return ConsentStatus::OptedIn === $last?->status && $last->messageAt instanceof DateTimeImmutable
            ? self::statusAfter($this->store->history($key))
            : $last->status ?? ConsentStatus::OptedIn;
    }

    /**
     * The consent after these records, the oldest first. A START sent before a withdrawal already recorded, or in the
     * same second, counts for nothing. Two processes may each check before the other writes: since reading applies the
     * rule again, a STOP prevails in whatever order the two were recorded, without a lock.
     *
     * @param list<ConsentRecord> $records
     */
    private static function statusAfter(array $records): ConsentStatus
    {
        $status = ConsentStatus::OptedIn;
        $lastWithdrawal = \PHP_INT_MIN;

        foreach ($records as $record) {
            if (ConsentStatus::OptedOut === $record->status) {
                $status = ConsentStatus::OptedOut;
                $lastWithdrawal = max($lastWithdrawal, ($record->messageAt ?? $record->at)->getTimestamp());
            } elseif (!$record->messageAt instanceof DateTimeImmutable || $record->messageAt->getTimestamp() > $lastWithdrawal) {
                $status = ConsentStatus::OptedIn;
            }
        }

        return $status;
    }

    /**
     * @return bool whether the consent changed
     */
    private function change(ConsentRecord $record): bool
    {
        $before = $this->store->history($record->phone);
        $this->store->add($record);
        $after = $this->store->history($record->phone);

        // Another process wrote meanwhile, and its listeners may have been told the opposite: this one tells its own.
        $repeated = self::statusAfter($before) === $record->status && \count($after) === \count($before) + 1;

        if (ConsentStatus::OptedOut === $record->status) {
            $this->events?->dispatch(new RecipientOptedOut($record->phone, $record->source, $record->at, $repeated));

            return !$repeated;
        }

        if ($repeated || ConsentStatus::OptedIn !== self::statusAfter($after)) {
            return false;
        }

        $this->events?->dispatch(new RecipientOptedIn($record->phone, $record->source, $record->at));

        return true;
    }
}
