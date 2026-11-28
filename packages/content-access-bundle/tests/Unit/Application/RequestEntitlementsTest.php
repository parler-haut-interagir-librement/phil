<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccessBundle\Application\RequestEntitlements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequestEntitlements::class)]
final class RequestEntitlementsTest extends TestCase
{
    /** @var list<string> */
    private array $reads = [];

    public function testAPersonsGrantsAreReadOncePerRequest(): void
    {
        $grants = new RequestEntitlements($this->source());

        self::assertSame('ada', $grants->grantsOf('ada')[0]->source);
        self::assertSame('ada', $grants->grantsOf('ada')[0]->source);
        self::assertSame('bob', $grants->grantsOf('bob')[0]->source);
        self::assertSame(['ada', 'bob'], $this->reads);
    }

    public function testANumericIdentifierKeepsItsGrants(): void
    {
        $grants = new RequestEntitlements($this->source(), 2);

        $grants->grantsOf('42');
        $grants->grantsOf('7');
        $grants->grantsOf('8');
        $grants->grantsOf('7');

        self::assertSame(['42', '7', '8'], $this->reads);
        self::assertSame('n7', $grants->grantsOf('7')[0]->source);
    }

    public function testTheOldestReadIsForgottenPastTheCapacity(): void
    {
        $grants = new RequestEntitlements($this->source(), 2);

        $grants->grantsOf('ada');
        $grants->grantsOf('bob');
        $grants->grantsOf('bob');
        $grants->grantsOf('cyd');
        $grants->grantsOf('bob');
        $grants->grantsOf('ada');

        self::assertSame(['ada', 'bob', 'cyd', 'ada'], $this->reads);
    }

    public function testACapacityOfOneKeepsTheLastPerson(): void
    {
        $grants = new RequestEntitlements($this->source(), 1);

        $grants->grantsOf('ada');
        $grants->grantsOf('ada');
        $grants->grantsOf('bob');
        $grants->grantsOf('ada');

        self::assertSame(['ada', 'bob', 'ada'], $this->reads);
    }

    public function testForgettingAPersonReadsThemAgain(): void
    {
        $grants = new RequestEntitlements($this->source());

        $grants->grantsOf('ada');
        $grants->grantsOf('bob');
        $grants->forget('ada');
        $grants->grantsOf('ada');
        $grants->grantsOf('bob');

        self::assertSame(['ada', 'bob', 'ada'], $this->reads);
    }

    public function testAResetForgetsEveryone(): void
    {
        $grants = new RequestEntitlements($this->source());

        $grants->grantsOf('ada');
        $grants->grantsOf('bob');
        $grants->reset();
        $grants->grantsOf('ada');
        $grants->grantsOf('bob');

        self::assertSame(['ada', 'bob', 'ada', 'bob'], $this->reads);
    }

    public function testTheDefaultCapacityIsTwoHundredAndFiftySixPeople(): void
    {
        $grants = new RequestEntitlements($this->source());

        for ($n = 1; $n <= 256; ++$n) {
            $grants->grantsOf('p'.$n);
        }

        // Everyone of the 256 is still known: nobody is read again.
        for ($n = 1; $n <= 256; ++$n) {
            $grants->grantsOf('p'.$n);
        }

        self::assertCount(256, $this->reads);

        // The 257th person makes the oldest forgotten, and only the oldest.
        $grants->grantsOf('p257');
        $grants->grantsOf('p257');
        $grants->grantsOf('p257');
        self::assertCount(257, $this->reads);

        $grants->grantsOf('p256');
        self::assertCount(257, $this->reads);

        $grants->grantsOf('p1');
        self::assertCount(258, $this->reads);
        self::assertSame('p1', $this->reads[257]);
    }

    public function testAtLeastOnePersonIsKept(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The grants of at least one person are kept.');

        new RequestEntitlements($this->source(), 0);
    }

    private function source(): Entitlements
    {
        $record = function (string $subject): void {
            $this->reads[] = $subject;
        };

        return new readonly class($record) implements Entitlements {
            /**
             * @param Closure(string): void $record
             */
            public function __construct(private Closure $record)
            {
            }

            public function grantsOf(string $subject): array
            {
                ($this->record)($subject);

                return [new Grant('tier:gold', new DateTimeImmutable('2026-01-01 UTC'), null, 1 === preg_match('/^\d+$/D', $subject) ? 'n'.$subject : $subject)];
            }
        };
    }
}
