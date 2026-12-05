<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use Phil\IdentityProviderAppleBundle\Application\NotificationReader;
use Phil\IdentityProviderAppleBundle\Application\NotificationSettings;
use Phil\IdentityProviderAppleBundle\Domain\Exception\InvalidNotification;
use Phil\IdentityProviderAppleBundle\Domain\Notification\AppleNotification;
use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\NotificationHarness;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NotificationReader::class)]
#[CoversClass(AppleNotification::class)]
#[CoversClass(InvalidNotification::class)]
final class NotificationReaderTest extends TestCase
{
    public function testANotificationIsRead(): void
    {
        $notification = new NotificationHarness()->reader->read(NotificationHarness::body('consent-revoked', claims: ['jti' => 'notification-1']));

        self::assertSame('notification-1', $notification->id);
        self::assertSame(NotificationType::ConsentRevoked, $notification->type);
        self::assertSame(FakeApple::SUBJECT, $notification->subject);
        self::assertSame(FakeApple::NOW - 5, $notification->eventTime);
    }

    public function testEventsGivenAsAnObjectAreReadToo(): void
    {
        $token = FakeApple::sign(['iss' => 'https://appleid.apple.com', 'aud' => FakeApple::SERVICES_ID, 'iat' => FakeApple::NOW, 'jti' => 'j', 'events' => ['type' => 'email-disabled', 'sub' => 'subject', 'email' => 'x@privaterelay.appleid.com', 'is_private_email' => 'true', 'event_time' => FakeApple::NOW]]);
        $notification = new NotificationHarness()->reader->read((string) json_encode(['payload' => $token]));

        self::assertSame(NotificationType::EmailDisabled, $notification->type);
        self::assertSame('subject', $notification->subject);
        self::assertSame(FakeApple::NOW, $notification->eventTime);
    }

    public function testAnUnknownTypeIsReadWithoutType(): void
    {
        self::assertNull(new NotificationHarness()->reader->read(NotificationHarness::body('transfer'))->type);
    }

    public function testANotificationWithoutIdentifierIsKnownByTheHashOfItsToken(): void
    {
        $token = NotificationHarness::token('account-deleted', claims: ['jti' => null]);

        self::assertSame(hash('sha256', $token), new NotificationHarness()->reader->read((string) json_encode(['payload' => $token]))->id);

        foreach ([7, '', 'a b', "a\n", str_repeat('a', 256)] as $id) {
            $token = NotificationHarness::token('account-deleted', claims: ['jti' => $id]);
            self::assertSame(hash('sha256', $token), new NotificationHarness()->reader->read((string) json_encode(['payload' => $token]))->id);
        }

        self::assertSame(str_repeat('a', 255), new NotificationHarness()->reader->read(NotificationHarness::body('account-deleted', claims: ['jti' => str_repeat('a', 255)]))->id);
    }

    #[DataProvider('eventTimes')]
    public function testTheTimeOfTheEventIsReadInSeconds(mixed $time, ?int $seconds): void
    {
        self::assertSame($seconds, new NotificationHarness()->reader->read(NotificationHarness::body('email-enabled', ['event_time' => $time]))->eventTime);
    }

    /**
     * @return iterable<string, array{mixed, ?int}>
     */
    public static function eventTimes(): iterable
    {
        yield 'milliseconds' => [1_508_184_845_000, 1_508_184_845];
        yield 'milliseconds as Apple sent them in 2021' => [1_611_765_847_700, 1_611_765_847];
        yield 'seconds' => [1_508_184_845, 1_508_184_845];
        yield 'the last second' => [99_999_999_999, 99_999_999_999];
        yield 'the first millisecond' => [100_000_000_000, 100_000_000];
        yield 'milliseconds as a string' => ['1508184845999', 1_508_184_845];
        yield 'zero' => [0, 0];
        yield 'none' => [null, null];
        yield 'negative' => [-1, null];
        yield 'a float' => [1.5, null];
        yield 'a string of other characters' => ['12a', null];
        yield 'a string too long' => [str_repeat('1', 16), null];
        yield 'a string of 15 digits' => [str_repeat('1', 15), 111_111_111_111];
        yield 'a string with a line break after it' => ["1508184845\n", null];
    }

    public function testTheAudienceMayBeAList(): void
    {
        $reader = new NotificationHarness(new NotificationSettings(['com.example.app', FakeApple::SERVICES_ID]))->reader;

        self::assertSame(FakeApple::SUBJECT, $reader->read(NotificationHarness::body('account-deleted', claims: ['aud' => ['other', FakeApple::SERVICES_ID]]))->subject);
        self::assertSame(FakeApple::SUBJECT, $reader->read(NotificationHarness::body('account-deleted', claims: ['aud' => 'com.example.app']))->subject);
    }

    public function testAnAudienceThatIsNotAStringIsNotOurs(): void
    {
        $this->expectExceptionObject(InvalidNotification::because('The notification is meant for another application.'));

        new NotificationHarness(new NotificationSettings(['7']))->reader->read(NotificationHarness::body('account-deleted', claims: ['aud' => [7]]));
    }

    public function testANotificationMayBeAsOldAsAcceptedAndComeFromWithinTheSkew(): void
    {
        $reader = new NotificationHarness()->reader;

        self::assertSame(FakeApple::SUBJECT, $reader->read(NotificationHarness::body('account-deleted', claims: ['iat' => FakeApple::NOW - 86_400]))->subject);
        self::assertSame(FakeApple::SUBJECT, $reader->read(NotificationHarness::body('account-deleted', claims: ['iat' => FakeApple::NOW + 60]))->subject);
    }

    #[DataProvider('refused')]
    public function testWhatIsNotANotificationOfAppleIsRefused(string $body, string $message): void
    {
        $this->expectExceptionObject(InvalidNotification::because($message));

        new NotificationHarness()->reader->read($body);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $type = 'account-deleted';

        yield 'not JSON' => ['payload', 'The body is not a JSON object.'];
        yield 'a list' => ['["a"]', 'The body is not a JSON object.'];
        yield 'too deep' => [str_repeat('{"a":', 16).'1'.str_repeat('}', 16), 'The body is not a JSON object.'];
        yield 'no payload' => ['{"signedPayload":"a"}', 'The body carries no payload.'];
        yield 'a payload that is not a string' => ['{"payload":7}', 'The body carries no payload.'];
        yield 'a payload that is not a token' => ['{"payload":"a.b"}', 'The token is not a signed JWT in the compact form.'];
        yield 'a payload of another key' => [(string) json_encode(['payload' => FakeApple::sign(['iss' => 'https://appleid.apple.com'], otherKey: true)]), 'The signature of the token does not hold.'];
        yield 'another issuer' => [NotificationHarness::body($type, claims: ['iss' => 'https://appleid.apple.com/']), 'The notification is not issued by Apple.'];
        yield 'no issuer' => [NotificationHarness::body($type, claims: ['iss' => null]), 'The notification is not issued by Apple.'];
        yield 'another audience' => [NotificationHarness::body($type, claims: ['aud' => 'com.example.other']), 'The notification is meant for another application.'];
        yield 'audiences without ours' => [NotificationHarness::body($type, claims: ['aud' => ['a', 7]]), 'The notification is meant for another application.'];
        yield 'no audience' => [NotificationHarness::body($type, claims: ['aud' => null]), 'The notification is meant for another application.'];
        yield 'an audience that is a number' => [NotificationHarness::body($type, claims: ['aud' => 7]), 'The notification is meant for another application.'];
        yield 'no time' => [NotificationHarness::body($type, claims: ['iat' => null]), 'The notification says not when it was issued.'];
        yield 'a time that is a string' => [NotificationHarness::body($type, claims: ['iat' => (string) FakeApple::NOW]), 'The notification says not when it was issued.'];
        yield 'issued in the future' => [NotificationHarness::body($type, claims: ['iat' => FakeApple::NOW + 61]), 'The notification is issued in the future.'];
        yield 'too old' => [NotificationHarness::body($type, claims: ['iat' => FakeApple::NOW - 86_401]), 'The notification is too old.'];
        yield 'no events' => [NotificationHarness::body($type, claims: ['events' => null]), 'The notification carries no event.'];
        yield 'events that are a number' => [NotificationHarness::body($type, claims: ['events' => 7]), 'The notification carries no event.'];
        yield 'events that are not JSON' => [NotificationHarness::body($type, claims: ['events' => '{type']), 'The events are not a JSON object.'];
        yield 'events that are a list' => [NotificationHarness::body($type, claims: ['events' => '[1]']), 'The events are not a JSON object.'];
        yield 'no type' => [NotificationHarness::body($type, ['type' => null]), 'The event names no type or no subject.'];
        yield 'a type that is a number' => [NotificationHarness::body($type, ['type' => 7]), 'The event names no type or no subject.'];
        yield 'no subject' => [NotificationHarness::body($type, ['sub' => null]), 'The event names no type or no subject.'];
        yield 'an empty subject' => [NotificationHarness::body($type, subject: ''), 'The event names no type or no subject.'];
        yield 'a subject with a space' => [NotificationHarness::body($type, subject: 'a b'), 'The event names no type or no subject.'];
        yield 'a subject too long' => [NotificationHarness::body($type, subject: str_repeat('a', 256)), 'The event names no type or no subject.'];
        yield 'a subject with a line break after it' => [NotificationHarness::body($type, subject: FakeApple::SUBJECT."\n"), 'The event names no type or no subject.'];
    }

    public function testAJsonOf16LevelsIsRead(): void
    {
        $body = (string) json_encode(['payload' => NotificationHarness::token('account-deleted'), 'deep' => json_decode(str_repeat('{"a":', 14).'1'.str_repeat('}', 14))]);

        self::assertSame(FakeApple::SUBJECT, new NotificationHarness()->reader->read($body)->subject);
    }

    public function testKeysThatCannotBeReadAreThrown(): void
    {
        $harness = new NotificationHarness();
        $harness->apple->answers[FakeApple::KEYS] = FakeApple::json('{}', 503);

        $this->expectException(KeysUnavailable::class);
        $harness->reader->read(NotificationHarness::body('account-deleted'));
    }
}
