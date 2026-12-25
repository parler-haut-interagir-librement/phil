<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Mailer;

use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\MailAttempt;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Mailer\Exception\InvalidArgumentException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Throwable;

#[CoversClass(MailAttempt::class)]
final class MailAttemptTest extends TestCase
{
    public function testAnEmailAcceptedLogsNothing(): void
    {
        $logger = new RecordingLogger();

        self::assertTrue(new MailAttempt($logger)->send(static fn (): true => true, 'The page'));
        self::assertSame([], $logger->records);
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function refusals(): iterable
    {
        yield 'the server' => [new TransportException('zoe@example.org is unknown', 550)];
        yield 'an address the transport cannot carry' => [new InvalidArgumentException('é@example.org', 550)];
        yield 'an address no message can hold' => [new RfcComplianceException('a,b@example.org', 550)];
    }

    #[DataProvider('refusals')]
    public function testARefusalIsLoggedWithoutItsMessage(Throwable $refusal): void
    {
        $logger = new RecordingLogger();

        self::assertFalse(new MailAttempt($logger)->send(static fn (): never => throw $refusal, 'The page', ['order' => 'A-1']));
        self::assertSame([['error', '{what} was not sent: {error}, code {code}.', ['order' => 'A-1', 'what' => 'The page', 'error' => $refusal::class, 'code' => 550]]], $logger->records);
    }

    public function testARefusalWithoutALoggerIsStillTold(): void
    {
        self::assertFalse(new MailAttempt()->send(static fn (): never => throw new TransportException('refused'), 'The page'));
    }

    public function testAnErrorThatIsNotOfTheEmailIsThrown(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('The database is gone.');

        new MailAttempt()->send(static fn (): never => throw new RuntimeException('The database is gone.'), 'The page');
    }
}
