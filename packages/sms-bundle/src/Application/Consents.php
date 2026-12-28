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
        return $this->change($phone, ConsentStatus::OptedOut, $source, $evidence);
    }

    /**
     * @return bool whether the consent changed
     */
    public function optIn(PhoneNumber $phone, ConsentSource $source, string $evidence): bool
    {
        return $this->change($phone, ConsentStatus::OptedIn, $source, $evidence);
    }

    /**
     * Records what a person texted, STOP or START. A text already read, by its identifier, changes nothing, though a
     * STOP still in force is told again. Neither does
     * a START sent before a withdrawal, or in the same second: it was delivered late, or again under another
     * identifier. A STOP always withdraws the consent, however late.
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

        if (ConsentStatus::OptedIn === $status && $this->isWithdrawnSince($key, $sms->receivedAt)) {
            return false;
        }

        $this->change($sms->from, $status, ConsentSource::Keyword, $sms->body, $digest, $sms->receivedAt);

        return true;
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
        return $this->store->latest($key)->status ?? ConsentStatus::OptedIn;
    }

    /**
     * Whether the number is withdrawn, by a text sent at that second or after, or by a report or the application then.
     */
    private function isWithdrawnSince(string $key, DateTimeImmutable $at): bool
    {
        return ConsentStatus::OptedOut === $this->current($key) && array_any(
            $this->store->history($key),
            static fn (ConsentRecord $record): bool => ConsentStatus::OptedOut === $record->status && ($record->messageAt ?? $record->at)->getTimestamp() >= $at->getTimestamp(),
        );
    }

    private function change(PhoneNumber $phone, ConsentStatus $status, ConsentSource $source, string $evidence, ?string $messageDigest = null, ?DateTimeImmutable $messageAt = null): bool
    {
        $key = self::key($phone);
        $repeated = $this->current($key) === $status;
        $record = new ConsentRecord($key, $status, $this->clock->now(), $source, $evidence, $messageDigest, $messageAt);
        $this->store->add($record);

        if (ConsentStatus::OptedOut === $status) {
            $this->events?->dispatch(new RecipientOptedOut($key, $source, $record->at, $repeated));
        } elseif (!$repeated) {
            $this->events?->dispatch(new RecipientOptedIn($key, $source, $record->at));
        }

        return !$repeated;
    }
}
