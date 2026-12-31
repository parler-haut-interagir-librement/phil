<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Apple;

use Phil\WalletPasses\Apple\NotifiedDevices;
use Phil\WalletPasses\Apple\PushOutcome;
use Phil\WalletPasses\Apple\PushSender;
use Phil\WalletPasses\Apple\UpdateNotifier;
use Phil\WalletPasses\Memory\InMemoryPassRegistry;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Phil\WalletPasses\Tests\Unit\Fixture\CollectingLogger;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use Phil\WalletPasses\Tests\Unit\Fixture\Recorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(PushSender::class)]
#[CoversClass(UpdateNotifier::class)]
#[CoversClass(NotifiedDevices::class)]
final class PushSenderTest extends TestCase
{
    public function testTheNotificationIsEmpty(): void
    {
        $recorder = new Recorder([[200, '']]);

        self::assertSame(PushOutcome::Accepted, new PushSender($recorder->client(), Authority::TYPE)->send('abcd'));
        self::assertCount(1, $recorder->requests);
        self::assertSame('POST', $recorder->requests[0]['method']);
        self::assertSame('https://api.push.apple.com/3/device/abcd', $recorder->requests[0]['url']);
        self::assertSame('{}', $recorder->requests[0]['body']);
        self::assertStringContainsStringIgnoringCase('apns-topic: '.Authority::TYPE, $recorder->requests[0]['headers']);
    }

    /**
     * @param array{int, string}|null $answer
     */
    #[DataProvider('answers')]
    public function testEachAnswerHasItsOutcome(?array $answer, PushOutcome $outcome): void
    {
        $logger = new CollectingLogger();

        self::assertSame($outcome, new PushSender(new Recorder([$answer])->client(), Authority::TYPE, $logger)->send('abcd'));
        self::assertStringNotContainsString('abcd', implode("\n", $logger->lines));
        self::assertCount(null === $answer || PushOutcome::Refused === $outcome ? 1 : 0, $logger->lines);
    }

    /**
     * @return iterable<string, array{array{int, string}|null, PushOutcome}>
     */
    public static function answers(): iterable
    {
        yield 'unregistered' => [[410, '{"reason":"Unregistered","timestamp":1}'], PushOutcome::Gone];
        yield 'expired token' => [[410, '{"reason":"ExpiredToken"}'], PushOutcome::Gone];
        yield 'bad device token' => [[400, '{"reason":"BadDeviceToken"}'], PushOutcome::Gone];
        yield 'another bad request' => [[400, '{"reason":"BadTopic"}'], PushOutcome::Refused];
        yield 'wrong certificate' => [[403, '{"reason":"BadCertificate"}'], PushOutcome::Refused];
        yield 'too many requests' => [[429, '{"reason":"TooManyRequests"}'], PushOutcome::Retry];
        yield 'server error' => [[500, 'oops'], PushOutcome::Retry];
        yield 'connection lost' => [null, PushOutcome::Retry];
    }

    public function testARefusalIsLoggedWithItsReason(): void
    {
        $logger = new CollectingLogger();
        $sender = new PushSender(new Recorder([[403, '{"reason":"BadCertificate"}'], [403, 'oops']])->client(), Authority::TYPE, $logger);
        $sender->send('abcd');
        $sender->send('abcd');

        self::assertStringContainsString('{"status":403,"reason":"BadCertificate"}', $logger->lines[0] ?? '');
        self::assertStringContainsString('{"status":403,"reason":"no reason"}', $logger->lines[1] ?? '');
    }

    public function testASenderIsMadeWithTheIdentity(): void
    {
        $authority = Authority::make();

        try {
            // A token that is refused before any connection is opened.
            self::assertSame(PushOutcome::Gone, PushSender::withIdentity($authority->identity(new MockClock('+1 minute')))->send('no token'));
        } finally {
            $authority->remove();
        }

        self::assertSame([0, 65_536], [PushSender::limits()->maxRedirects, PushSender::limits()->maxBytes]);
    }

    public function testAPushTokenIsHexadecimal(): void
    {
        self::assertTrue(PushSender::isPushToken('0aF9'));

        foreach (['', 'a', 'xabcd', 'abcdx', "abcd\n", str_repeat('a', 256)] as $token) {
            self::assertFalse(PushSender::isPushToken($token));
        }

        self::assertSame(PushOutcome::Gone, new PushSender(new Recorder([])->client(), Authority::TYPE)->send('../abcd'));
    }

    public function testOnlyTheDevicesAppleNoLongerKnowsAreForgotten(): void
    {
        $registry = new InMemoryPassRegistry();
        $registry->add(Authority::TYPE, Passes::SERIAL, 'k1');

        foreach (['a1', 'b2', 'c3', 'd4'] as $token) {
            $registry->register('device-'.$token, $token, Authority::TYPE, Passes::SERIAL);
        }

        $sender = new PushSender(new Recorder([[200, ''], [403, '{"reason":"BadCertificate"}'], [410, '{"reason":"Unregistered"}'], [503, '']])->client(), Authority::TYPE);

        self::assertEquals(new NotifiedDevices(1, 1, 1, ['d4']), new UpdateNotifier($registry, $sender)->notify(Authority::TYPE, Passes::SERIAL));
        self::assertSame(['a1', 'b2', 'd4'], $registry->pushTokens(Authority::TYPE, Passes::SERIAL));
    }
}
