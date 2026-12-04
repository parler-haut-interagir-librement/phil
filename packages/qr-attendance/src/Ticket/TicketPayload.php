<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Ticket;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\Exception\InvalidCheckin;
use Phil\QrAttendance\Exception\InvalidQrAttendance;

/**
 * The bytes a ticket code signs: what the check-in needs of a credential, and nothing that names its holder.
 *
 * Version 1, in order: the version byte; the identifier, one length byte then its bytes; the number of checkpoints,
 * one byte, then each, one length byte then its bytes; the opening and the closing instants, each an unsigned 64-bit
 * big-endian count of seconds since 1970, 0 for none; the entries allowed, an unsigned 32-bit big-endian number, 0 for
 * any number. Nothing follows.
 *
 * @internal
 */
final readonly class TicketPayload
{
    public const int VERSION = 1;

    public const int MAX_CHECKPOINTS = 16;

    /**
     * 9999-12-31T23:59:59Z, the last instant a ticket opens or closes at.
     */
    public const int MAX_TIMESTAMP = 253_402_300_799;

    /**
     * @throws InvalidQrAttendance when the credential cannot be written
     */
    public static function encode(Credential $credential): string
    {
        if (\count($credential->checkpoints) > self::MAX_CHECKPOINTS) {
            throw InvalidQrAttendance::because(\sprintf('A signed ticket opens at most %d checkpoints.', self::MAX_CHECKPOINTS));
        }

        $bytes = pack('CC', self::VERSION, \strlen($credential->id)).$credential->id.pack('C', \count($credential->checkpoints));
        foreach ($credential->checkpoints as $checkpoint) {
            $bytes .= pack('C', \strlen($checkpoint->value)).$checkpoint->value;
        }

        return $bytes.pack('JJN', self::timestamp($credential->validFrom), self::timestamp($credential->validUntil), $credential->maxEntries ?? 0);
    }

    /**
     * The credential the bytes describe, or null when they are not a version 1 payload of a valid credential.
     */
    public static function decode(string $bytes): ?Credential
    {
        if ('' === $bytes || self::VERSION !== \ord($bytes[0])) {
            return null;
        }

        $length = \strlen($bytes);
        $offset = 1;
        $id = self::string($bytes, $offset);
        if ($offset >= $length) {
            return null;
        }

        $count = \ord($bytes[$offset++]);
        if ($count > self::MAX_CHECKPOINTS) {
            return null;
        }

        $checkpoints = [];
        for ($index = 0; $index < $count; ++$index) {
            $checkpoints[] = self::string($bytes, $offset);
        }

        if (20 !== $length - $offset) {
            return null;
        }

        /** @var array{from: int, until: int, entries: int} $numbers */
        $numbers = unpack('Jfrom/Juntil/Nentries', $bytes, $offset);

        try {
            return Credential::of(
                $id,
                checkpoints: array_map(CheckpointId::of(...), $checkpoints),
                validFrom: self::instant($numbers['from']),
                validUntil: self::instant($numbers['until']),
                maxEntries: 0 === $numbers['entries'] ? null : $numbers['entries'],
            );
        } catch (InvalidCheckin|InvalidQrAttendance) {
            return null;
        }
    }

    /**
     * A string of one length byte then its bytes, read from the offset, which moves past it; empty when the bytes end
     * before it does, which the identifiers it feeds refuse and the check of the bytes left after it catches.
     */
    private static function string(string $bytes, int &$offset): string
    {
        $length = \ord(($bytes[$offset] ?? "\0")[0]);
        $value = substr($bytes, $offset + 1, $length);
        $offset += 1 + $length;

        return \strlen($value) === $length ? $value : '';
    }

    /**
     * @throws InvalidQrAttendance
     */
    private static function timestamp(?DateTimeImmutable $instant): int
    {
        if (!$instant instanceof DateTimeImmutable) {
            return 0;
        }

        $timestamp = $instant->getTimestamp();
        if ($timestamp < 1 || $timestamp > self::MAX_TIMESTAMP) {
            throw InvalidQrAttendance::because('A signed ticket opens and closes after 1970-01-01T00:00:00Z and by 9999-12-31T23:59:59Z.');
        }

        return $timestamp;
    }

    /**
     * @throws InvalidQrAttendance
     */
    private static function instant(int $timestamp): ?DateTimeImmutable
    {
        if ($timestamp < 0 || $timestamp > self::MAX_TIMESTAMP) {
            throw InvalidQrAttendance::because('A signed ticket opens and closes by 9999-12-31T23:59:59Z.');
        }

        return 0 === $timestamp ? null : new DateTimeImmutable('@'.$timestamp)->setTimezone(new DateTimeZone('UTC'));
    }
}
