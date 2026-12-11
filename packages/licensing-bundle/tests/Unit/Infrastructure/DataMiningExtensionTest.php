<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Tests\Unit\Infrastructure;

use Phil\LicensingBundle\Application\DataMiningReservations;
use Phil\LicensingBundle\Domain\Catalog\DataMining;
use Phil\LicensingBundle\Domain\Catalog\LicenseCatalog;
use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;
use Phil\LicensingBundle\Domain\ValueObject\SubjectReference;
use Phil\LicensingBundle\Infrastructure\Twig\DataMiningExtension;
use Phil\LicensingBundle\Tests\Unit\Support\Declarations;
use Phil\LicensingBundle\Tests\Unit\Support\InMemoryDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(DataMiningExtension::class)]
final class DataMiningExtensionTest extends TestCase
{
    public function testTheMetaElementsOfAWorkAndOfTheSite(): void
    {
        $declarations = new InMemoryDeclarations();
        $allowed = Declarations::of(LicenseCatalog::ORC, '1');
        $allowed->reserveDataMining(DataMiningReservation::of(DataMining::Allowed), Declarations::at());

        $declarations->add($allowed);
        $extension = new DataMiningExtension(new DataMiningReservations(DataMiningReservation::of(DataMining::Prohibited, 'https://example.com/p.json?a=1&b="2"&c=\'3\''), $declarations));
        $twig = new Environment(new ArrayLoader(['page' => '{{ phil_licensing_tdm_meta(subject) }}|{{ phil_licensing_tdm_meta() }}']), ['strict_variables' => true]);
        $twig->addExtension(new AttributeExtension(DataMiningExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([DataMiningExtension::class => static fn (): DataMiningExtension => $extension]));

        $site = '<meta name="tdm-reservation" content="1"><meta name="tdm-policy" content="https://example.com/p.json?a=1&amp;b=&quot;2&quot;&amp;c=&#039;3&#039;">';
        self::assertSame('<meta name="tdm-reservation" content="0">|'.$site, $twig->render('page', ['subject' => SubjectReference::of('book', '1')]));
        self::assertSame($site.'|'.$site, $twig->render('page', ['subject' => SubjectReference::of('book', '2')]));
        self::assertSame($site.'|'.$site, $twig->render('page', ['subject' => null]));
        self::assertSame('', new DataMiningExtension(new DataMiningReservations(DataMiningReservation::unspecified()))->tdmMeta());
    }
}
