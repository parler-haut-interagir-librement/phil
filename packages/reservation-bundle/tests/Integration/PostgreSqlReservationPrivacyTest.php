<?php

declare(strict_types=1);

namespace Phil\ReservationBundle\Tests\Integration;

use Override;
use Phil\ReservationBundle\Domain\Event\HolderErasing;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Infrastructure\Doctrine\DoctrineReservationRepository;
use Phil\ReservationBundle\Infrastructure\Privacy\ReservationPrivacy;
use Phil\ReservationBundle\Tests\Unit\Infrastructure\Privacy\ReservationPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DoctrineReservationRepository::class)]
#[CoversClass(HolderErasing::class)]
#[CoversClass(Reservation::class)]
#[CoversClass(ReservationPrivacy::class)]
#[Group('postgresql')]
final class PostgreSqlReservationPrivacyTest extends ReservationPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
