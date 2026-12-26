<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\PageTypes;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\BookingBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PageTypes::class)]
final class PageTypesTest extends TestCase
{
    private const array PAGE = ['label' => null, 'description' => null, 'deposit' => null, 'currency' => 'CAD', 'form' => null, 'private' => false, 'cancellable' => true, 'continue_url' => null];

    public function testTheTypesOfTheConfiguration(): void
    {
        $first = new AppointmentType('1', 'anne', [30]);
        $second = new AppointmentType('premier-essai', 'anne', [30]);
        $types = PageTypes::fromConfiguration(new AppointmentTypes($first, $second), [
            1 => self::PAGE,
            'premier-essai' => ['label' => 'L', 'description' => 'D', 'deposit' => '25.00', 'form' => 'intake', 'private' => true, 'cancellable' => false, 'continue_url' => '/next'] + self::PAGE,
        ]);

        self::assertEquals([new PageType($first), new PageType($second, 'L', 'D', World::dollars('25.00'), 'intake', true, false, '/next')], $types->all());
        self::assertSame($first, $types->get('1')->type);
        self::assertTrue($types->has('premier-essai'));
        self::assertFalse($types->has('other'));

        $this->expectExceptionObject(AppointmentRefused::unknownType('other'));
        $types->get('other');
    }

    public function testADepositThatIsNoAmountIsRefused(): void
    {
        $types = new AppointmentTypes(new AppointmentType('a', 'anne', [30]));

        try {
            PageTypes::fromConfiguration($types, ['a' => ['deposit' => 'ten'] + self::PAGE]);
            self::fail('The deposit is no amount.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertStringStartsWith('The page of the appointment type "a" has a deposit that is not one: ', $invalidDefinition->getMessage());
        }

        $this->expectException(InvalidDefinition::class);
        PageTypes::fromConfiguration($types, ['a' => ['deposit' => '10.00', 'currency' => 'dollars'] + self::PAGE]);
    }

    public function testAPageIsOfATypeOfTheApplication(): void
    {
        $this->expectExceptionObject(AppointmentRefused::unknownType('a'));

        PageTypes::fromConfiguration(new AppointmentTypes(), ['a' => self::PAGE]);
    }
}
