<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Domain\GuestRequest;

use DateTimeImmutable;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GuestRectification::class)]
final class GuestRectificationTest extends TestCase
{
    public function testTheCorrectionIsKeptAsWrittenWithoutTheSpacesAround(): void
    {
        $at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $rectification = new GuestRectification('id', 'a@example.org', "  My name is Éloïse, not Eloise.\n", $at, $at->modify('+5 minutes'));

        self::assertSame('My name is Éloïse, not Eloise.', $rectification->correction);
        self::assertSame('id', $rectification->requestId);
        self::assertSame('a@example.org', $rectification->email);
        self::assertSame($at, $rectification->requestedAt);
        self::assertEquals($at->modify('+5 minutes'), $rectification->confirmedAt);
    }

    public function testTheLongestCorrectionIsCountedInCharacters(): void
    {
        $at = new DateTimeImmutable('2026-12-09T12:00:00Z');

        self::assertSame(2000, mb_strlen(new GuestRectification('id', 'a@example.org', str_repeat('é', 2000), $at, $at)->correction));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badCorrections(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [" \n\t "];
        yield 'too long' => [str_repeat('é', 2001)];
        yield 'not UTF-8' => ["\xC3\x28"];
    }

    #[DataProvider('badCorrections')]
    public function testACorrectionSaysSomethingInTwoThousandCharactersAtMost(string $correction): void
    {
        $this->expectException(InvalidPrivacyValue::class);
        $this->expectExceptionMessageIsOrContains('A rectification says what is wrong and what it should say, in 1 to 2,000 characters.');

        $at = new DateTimeImmutable('2026-12-09T12:00:00Z');
        new GuestRectification('id', 'a@example.org', $correction, $at, $at);
    }
}
