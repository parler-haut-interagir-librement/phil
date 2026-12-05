<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use JsonException;
use Phil\IdentityProviderAppleBundle\Application\Exception\InvalidAppleToken;
use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use Phil\IdentityProviderAppleBundle\Domain\Exception\InvalidNotification;
use Phil\IdentityProviderAppleBundle\Domain\Notification\AppleNotification;
use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;
use Psr\Clock\ClockInterface;

/**
 * A server-to-server notification of Apple's read from the body Apple posts — `{"payload": "<JWT>"}` —: the token's
 * signature checked against Apple's keys, its issuer Apple, its audience one of those accepted, its `iat` neither in
 * the future nor older than accepted, and its `events` — a JSON object, given as a string — holding a type, a subject
 * and the time of the event. `event_time` is read as seconds, as Apple's documentation shows it; a value too large for
 * seconds — past the year 5138 — as milliseconds, as Apple sent it in 2021.
 */
final readonly class NotificationReader
{
    /** The longest body read, in bytes: the token and its envelope. */
    public const int MAX_LENGTH = 20_480;

    /** An `event_time` past this many seconds — the year 5138 — is in milliseconds. */
    private const int MILLISECONDS = 100_000_000_000;

    public function __construct(
        private AppleTokenVerifier $verifier,
        private NotificationSettings $settings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidNotification when the notification is refused
     * @throws KeysUnavailable     when Apple's keys cannot be read
     */
    public function read(string $body): AppleNotification
    {
        $payload = $this->object($body, 'The body is not a JSON object.')['payload'] ?? null;

        if (!\is_string($payload)) {
            throw InvalidNotification::because('The body carries no payload.');
        }

        try {
            $claims = $this->verifier->verify($payload);
        } catch (InvalidAppleToken $invalidAppleToken) {
            throw InvalidNotification::because($invalidAppleToken->getMessage());
        }

        if (AppleSettings::ISSUER !== ($claims['iss'] ?? null)) {
            throw InvalidNotification::because('The notification is not issued by Apple.');
        }

        $this->checkAudience($claims['aud'] ?? null);
        $this->checkIssuedAt($claims['iat'] ?? null);

        $events = $claims['events'] ?? null;
        $event = \is_string($events) ? $this->object($events, 'The events are not a JSON object.') : $events;

        if (!\is_array($event)) {
            throw InvalidNotification::because('The notification carries no event.');
        }

        $type = $event['type'] ?? null;
        $subject = $event['sub'] ?? null;

        if (!\is_string($type) || !\is_string($subject) || 1 !== preg_match('/^[\x21-\x7e]{1,255}$/D', $subject)) {
            throw InvalidNotification::because('The event names no type or no subject.');
        }

        $id = $claims['jti'] ?? null;

        return new AppleNotification(
            \is_string($id) && 1 === preg_match('/^[\x21-\x7e]{1,255}$/D', $id) ? $id : hash('sha256', $payload),
            NotificationType::fromApple($type),
            $subject,
            $this->eventTime($event['event_time'] ?? null),
        );
    }

    private function checkAudience(mixed $audience): void
    {
        $audiences = \is_string($audience) ? [$audience] : (\is_array($audience) ? $audience : []);

        if ([] === array_intersect(array_filter($audiences, \is_string(...)), $this->settings->audiences)) {
            throw InvalidNotification::because('The notification is meant for another application.');
        }
    }

    private function checkIssuedAt(mixed $issuedAt): void
    {
        if (!\is_int($issuedAt)) {
            throw InvalidNotification::because('The notification says not when it was issued.');
        }

        $now = $this->clock->now()->getTimestamp();

        if ($issuedAt > $now + $this->settings->clockSkew) {
            throw InvalidNotification::because('The notification is issued in the future.');
        }

        if ($now - $issuedAt > $this->settings->maxAge) {
            throw InvalidNotification::because('The notification is too old.');
        }
    }

    private function eventTime(mixed $time): ?int
    {
        if (\is_string($time) && 1 === preg_match('/^[0-9]{1,15}$/D', $time)) {
            $time = (int) $time;
        }

        if (!\is_int($time) || $time < 0) {
            return null;
        }

        return $time >= self::MILLISECONDS ? intdiv($time, 1000) : $time;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function object(string $json, string $refusal): array
    {
        try {
            $decoded = json_decode($json, true, AppleTokenVerifier::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $decoded = null;
        }

        if (!\is_array($decoded) || array_is_list($decoded)) {
            throw InvalidNotification::because($refusal);
        }

        return $decoded;
    }
}
