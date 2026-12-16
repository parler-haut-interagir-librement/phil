<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit\Signal;

use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Signal\CardAttempts;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CardAttempts::class)]
#[CoversClass(Finding::class)]
#[CoversClass(Weight::class)]
final class CardAttemptsTest extends TestCase
{
    public function testFromTheThreshold(): void
    {
        $signal = new CardAttempts(3, 40);

        self::assertSame('card.attempts', $signal->name());
        self::assertNull($signal->inspect(Submission::order(cardAttempts: 2)));
        self::assertNull($signal->inspect(Submission::signUp()));

        $finding = $signal->inspect(Submission::order(cardAttempts: 3));

        self::assertNotNull($finding);
        self::assertSame('card.attempts', $finding->signal);
        self::assertSame('card.attempts', $finding->reason);
        self::assertSame('3 card attempts on this order, 3 or more being suspicious.', $finding->message);
        self::assertSame(['attempts' => 3, 'threshold' => 3], $finding->parameters);
        self::assertSame(40, $finding->weight);
    }

    public function testTheBounds(): void
    {
        new CardAttempts(2, 1);
        new CardAttempts(1000, 100);

        foreach ([[1, 10, 'The threshold of card attempts is 2 to 1000.'], [1001, 10, 'The threshold of card attempts is 2 to 1000.'], [3, 0, 'The weight of a signal is 1 to 100.'], [3, 101, 'The weight of a signal is 1 to 100.']] as [$threshold, $weight, $message]) {
            try {
                new CardAttempts($threshold, $weight);
                self::fail('The signal was built.');
            } catch (InvalidConfiguration $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }
}
