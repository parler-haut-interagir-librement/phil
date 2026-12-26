<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Domain\ValueObject\CancellationPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AppointmentType::class)]
#[CoversClass(InvalidDefinition::class)]
final class AppointmentTypeTest extends TestCase
{
    public function testItOffersItsLengths(): void
    {
        $type = new AppointmentType('consultation', 'room-1', [30, 60]);

        self::assertTrue($type->offers(30));
        self::assertTrue($type->offers(60));
        self::assertFalse($type->offers(45));
        self::assertEquals(new CancellationPolicy(), $type->cancellation);
        self::assertNull($type->step);
    }

    /**
     * @return iterable<string, array{string, string, list<int>, string, 4?: int}>
     */
    public static function definitions(): iterable
    {
        yield 'no identifier' => ['', 'room-1', [30], 'An appointment type and its resource have an identifier.'];
        yield 'no resource' => ['consultation', '', [30], 'An appointment type and its resource have an identifier.'];
        yield 'no length' => ['consultation', 'room-1', [], 'The appointment type "consultation" offers at least one length.'];
        yield 'zero minutes' => ['consultation', 'room-1', [30, 0], 'A length is from 1 to 1440 minutes, not 0.'];
        yield 'longer than a day' => ['consultation', 'room-1', [1441], 'A length is from 1 to 1440 minutes, not 1441.'];
        yield 'a length twice' => ['consultation', 'room-1', [30, 60, 30], 'The appointment type "consultation" offers each length once.'];
        yield 'a step of zero' => ['consultation', 'room-1', [30], 'A step between starts is from 1 to 1440 minutes, not 0.', 0];
        yield 'a step longer than a day' => ['consultation', 'room-1', [30], 'A step between starts is from 1 to 1440 minutes, not 1441.', 1441];
    }

    /**
     * @param list<int> $durations
     */
    #[DataProvider('definitions')]
    public function testADefinitionItCannotTakeIsRefused(string $id, string $resource, array $durations, string $message, ?int $step = null): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageIs($message);

        new AppointmentType($id, $resource, $durations, step: $step);
    }

    public function testTheBoundsAreOffered(): void
    {
        self::assertSame([1, 1440], new AppointmentType('consultation', 'room-1', [1, 1440])->durations);
        self::assertSame(1, new AppointmentType('consultation', 'room-1', [30], step: 1)->step);
        self::assertSame(1440, new AppointmentType('consultation', 'room-1', [30], step: 1440)->step);
    }
}
