<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Tests\Unit\Domain;

use Phil\LicensingBundle\Domain\Catalog\DataMining;
use Phil\LicensingBundle\Domain\Exception\InvalidLicensing;
use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DataMining::class)]
#[CoversClass(DataMiningReservation::class)]
final class DataMiningTest extends TestCase
{
    public function testTheTermsAreThoseOfThePlusVocabulary(): void
    {
        self::assertSame([
            'DMI-UNSPECIFIED',
            'DMI-ALLOWED',
            'DMI-PROHIBITED-AIMLTRAINING',
            'DMI-PROHIBITED-GENAIMLTRAINING',
            'DMI-PROHIBITED-EXCEPTSEARCHENGINEINDEXING',
            'DMI-PROHIBITED',
            'DMI-PROHIBITED-SEECONSTRAINT',
            'DMI-PROHIBITED-SEEEMBEDDEDRIGHTSEXPR',
            'DMI-PROHIBITED-SEELINKEDRIGHTSEXPR',
        ], array_map(static fn (DataMining $term): string => $term->value, DataMining::cases()));
        self::assertSame('http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-AIMLTRAINING', DataMining::ProhibitedAiMlTraining->uri());

        foreach (DataMining::cases() as $term) {
            self::assertSame($term, DataMining::fromUri($term->uri()));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badUris(): iterable
    {
        yield 'a code alone' => ['DMI-ALLOWED'];
        yield 'another vocabulary' => ['http://example.com/vocab/DMI-ALLOWED'];
        yield 'over https' => ['https://ns.useplus.org/ldf/vocab/DMI-ALLOWED'];
        yield 'an unknown term' => ['http://ns.useplus.org/ldf/vocab/DMI-MAYBE'];
        yield 'a term in lowercase' => ['http://ns.useplus.org/ldf/vocab/dmi-allowed'];
        yield 'the vocabulary alone' => ['http://ns.useplus.org/ldf/vocab/'];
    }

    #[DataProvider('badUris')]
    public function testAnAddressOutsideTheVocabularyIsRefused(string $uri): void
    {
        $this->expectExceptionObject(InvalidLicensing::because(\sprintf('"%s" is not a data mining term of the PLUS vocabulary.', $uri)));

        DataMining::fromUri($uri);
    }

    public function testEveryProhibitionReservesTheMining(): void
    {
        self::assertNull(DataMining::Unspecified->reserves());
        self::assertFalse(DataMining::Allowed->reserves());

        foreach (\array_slice(DataMining::cases(), 2) as $term) {
            self::assertTrue($term->reserves(), $term->value);
        }
    }

    public function testTheTdmRepHeaders(): void
    {
        self::assertSame([], DataMiningReservation::unspecified()->tdmHeaders());
        self::assertSame([], DataMiningReservation::of(DataMining::Unspecified, constraints: 'Ask first.')->tdmHeaders());
        self::assertSame(['tdm-reservation' => '0'], DataMiningReservation::of(DataMining::Allowed)->tdmHeaders());
        self::assertSame(['tdm-reservation' => '1'], DataMiningReservation::of(DataMining::ProhibitedGenAiMlTraining)->tdmHeaders());
        self::assertSame(
            ['tdm-reservation' => '1', 'tdm-policy' => 'https://example.com/tdm-policy.json'],
            DataMiningReservation::of(DataMining::Prohibited, ' https://example.com/tdm-policy.json ')->tdmHeaders(),
        );
    }

    public function testAReservation(): void
    {
        $reservation = DataMiningReservation::of(DataMining::ProhibitedSeeConstraint, 'https://example.com/p.json', " Search indexing only.\nAsk for training. ");

        self::assertSame(DataMining::ProhibitedSeeConstraint, $reservation->dataMining);
        self::assertSame('https://example.com/p.json', $reservation->policy);
        self::assertSame("Search indexing only.\nAsk for training.", $reservation->constraints);

        $unspecified = DataMiningReservation::unspecified();
        self::assertSame([DataMining::Unspecified, null, null], [$unspecified->dataMining, $unspecified->policy, $unspecified->constraints]);
        self::assertNull(DataMiningReservation::of(DataMining::Prohibited, ' ', ' ')->policy);
        self::assertSame(str_repeat('a', 4000), DataMiningReservation::of(DataMining::Prohibited, constraints: str_repeat('a', 4000))->constraints);
    }

    /**
     * @return iterable<string, array{DataMining}>
     */
    public static function termsReservingNothing(): iterable
    {
        yield 'unspecified' => [DataMining::Unspecified];
        yield 'allowed' => [DataMining::Allowed];
    }

    #[DataProvider('termsReservingNothing')]
    public function testAPolicyGoesWithAProhibition(DataMining $term): void
    {
        $this->expectExceptionObject(InvalidLicensing::because(\sprintf('A TDM policy goes with a data mining prohibition, not with %s.', $term->value)));

        DataMiningReservation::of($term, 'https://example.com/p.json');
    }

    public function testAPolicyIsAnAddressOfTheWeb(): void
    {
        $this->expectExceptionObject(InvalidLicensing::because('The TDM policy is an absolute http or https address.'));

        DataMiningReservation::of(DataMining::Prohibited, 'ftp://example.com/p.json');
    }

    public function testTheConstraintsTheTermRefersToAreNamed(): void
    {
        $this->expectExceptionObject(InvalidLicensing::because('DMI-PROHIBITED-SEECONSTRAINT names its data mining constraints.'));

        DataMiningReservation::of(DataMining::ProhibitedSeeConstraint, constraints: ' ');
    }

    public function testTheConstraintsAreBounded(): void
    {
        $this->expectExceptionObject(InvalidLicensing::because('The data mining constraint text holds 4000 characters at most.'));

        DataMiningReservation::of(DataMining::Prohibited, constraints: str_repeat('a', 4001));
    }
}
