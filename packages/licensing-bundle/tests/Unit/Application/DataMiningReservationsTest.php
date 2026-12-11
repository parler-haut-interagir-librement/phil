<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Tests\Unit\Application;

use Phil\LicensingBundle\Application\DataMiningReservations;
use Phil\LicensingBundle\Domain\Catalog\DataMining;
use Phil\LicensingBundle\Domain\Catalog\LicenseCatalog;
use Phil\LicensingBundle\Domain\Contract\Licensable;
use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;
use Phil\LicensingBundle\Domain\ValueObject\SubjectReference;
use Phil\LicensingBundle\Tests\Unit\Support\Declarations;
use Phil\LicensingBundle\Tests\Unit\Support\InMemoryDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DataMiningReservations::class)]
final class DataMiningReservationsTest extends TestCase
{
    public function testAWorkFollowsTheSiteUnlessItsDeclarationSaysOtherwise(): void
    {
        $site = DataMiningReservation::of(DataMining::ProhibitedAiMlTraining);
        $own = DataMiningReservation::of(DataMining::Allowed);
        $declarations = new InMemoryDeclarations();
        $reserved = Declarations::of(LicenseCatalog::ORC, '1');
        $reserved->reserveDataMining($own, Declarations::at());

        $declarations->add($reserved);
        $declarations->add(Declarations::of(LicenseCatalog::ORC, '2'));

        $reservations = new DataMiningReservations($site, $declarations);
        $licensable = new class implements Licensable {
            public function licenseSubject(): SubjectReference
            {
                return SubjectReference::of('book', '1');
            }
        };

        self::assertSame($site, $reservations->site());
        self::assertEquals($own, $reservations->of(SubjectReference::of('book', '1')));
        self::assertEquals($own, $reservations->of($licensable));
        self::assertEquals($own, $reservations->of($reserved));
        self::assertSame($site, $reservations->of(SubjectReference::of('book', '2')));
        self::assertSame($site, $reservations->of(SubjectReference::of('book', '3')));
        self::assertSame($site, $reservations->of(Declarations::of(LicenseCatalog::ORC, '4')));
    }

    public function testWithoutDeclarationsEveryWorkFollowsTheSite(): void
    {
        $site = DataMiningReservation::unspecified();
        $reservations = new DataMiningReservations($site);
        $reserved = Declarations::of(LicenseCatalog::ORC);
        $reserved->reserveDataMining(DataMiningReservation::of(DataMining::Prohibited), Declarations::at());

        self::assertSame($site, $reservations->of(SubjectReference::of('book', '42')));
        self::assertSame(DataMining::Prohibited, $reservations->of($reserved)->dataMining);
    }
}
