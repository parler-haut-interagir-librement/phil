<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Domain\AnonymizationRegister;

use DateTimeImmutable;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationEntry;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationStatus;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AnonymizationEntry::class)]
#[CoversClass(AnonymizationStatus::class)]
final class AnonymizationEntryTest extends TestCase
{
    private const string ID = '0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    public function testALineWithoutAnAnalysisIsNotAnonymised(): void
    {
        $entry = self::entry();

        self::assertSame(AnonymizationStatus::NotAnonymised, $entry->status(new DateTimeImmutable('2030-01-01')));
        self::assertNull($entry->assessedAt());
    }

    public function testAnAnalysedLineIsAnonymisedUntilItsReassessmentComes(): void
    {
        $entry = self::entry(techniques: 'Generalisation', analysedAt: new DateTimeImmutable('2026-11-20'), next: new DateTimeImmutable('2027-11-20'));

        self::assertSame(AnonymizationStatus::Anonymised, $entry->status(new DateTimeImmutable('2027-11-19 23:59:59')));
        self::assertSame(AnonymizationStatus::ReassessmentDue, $entry->status(new DateTimeImmutable('2027-11-20')));
        self::assertSame(AnonymizationStatus::ReassessmentDue, $entry->status(new DateTimeImmutable('2028-01-01')));
        self::assertEquals(new DateTimeImmutable('2026-11-20'), $entry->assessedAt());
    }

    public function testTheLastAssessmentIsTheLatestReassessment(): void
    {
        $entry = self::entry(techniques: 'Generalisation', analysedAt: new DateTimeImmutable('2026-01-01'), reassessedAt: new DateTimeImmutable('2026-11-01'), next: new DateTimeImmutable('2027-11-01'));

        self::assertEquals(new DateTimeImmutable('2026-11-01'), $entry->assessedAt());
    }

    public function testTheLimitsAreAccepted(): void
    {
        $long = str_repeat('é', 4000);
        $entry = new AnonymizationEntry(str_repeat('a', 32), $long, $long, str_repeat('é', 255), $long, new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-01 00:00:01'), new DateTimeImmutable('2026-12-01'));

        self::assertSame(AnonymizationStatus::Anonymised, $entry->status(new DateTimeImmutable('2026-12-01')));
    }

    /**
     * @return iterable<string, array{callable(): AnonymizationEntry, string}>
     */
    public static function refusals(): iterable
    {
        yield 'identifier' => [static fn (): AnonymizationEntry => new AnonymizationEntry('ABC', 'Orders', 'Study', 'Jane', '', null, null, null, new DateTimeImmutable('2026-12-01')), 'An identifier of the register of anonymizations is a lowercase UUID, or 32 lowercase hexadecimal characters.'];
        yield 'no information' => [static fn (): AnonymizationEntry => self::entry(information: ' '), 'A line of the register of anonymizations gives its description of the information, in at most 4000 characters.'];
        yield 'long information' => [static fn (): AnonymizationEntry => self::entry(information: str_repeat('a', 4001)), 'A line of the register of anonymizations gives its description of the information, in at most 4000 characters.'];
        yield 'no purposes' => [static fn (): AnonymizationEntry => self::entry(purposes: ''), 'A line of the register of anonymizations gives its purposes, in at most 4000 characters.'];
        yield 'long purposes' => [static fn (): AnonymizationEntry => self::entry(purposes: str_repeat('a', 4001)), 'A line of the register of anonymizations gives its purposes, in at most 4000 characters.'];
        yield 'no supervisor' => [static fn (): AnonymizationEntry => self::entry(supervisor: ' '), 'A line of the register of anonymizations names the qualified person who supervises the process (section 4), in at most 255 characters.'];
        yield 'long supervisor' => [static fn (): AnonymizationEntry => self::entry(supervisor: str_repeat('a', 256)), 'A line of the register of anonymizations names the qualified person who supervises the process (section 4), in at most 255 characters.'];
        yield 'long techniques' => [static fn (): AnonymizationEntry => self::entry(techniques: str_repeat('a', 4001)), 'The techniques and measures of a line of the register of anonymizations are at most 4000 characters.'];
        yield 'analysed without techniques' => [static fn (): AnonymizationEntry => self::entry(techniques: ' ', analysedAt: new DateTimeImmutable('2026-11-20'), next: new DateTimeImmutable('2027-11-20')), 'An analysed line of the register of anonymizations gives the techniques used and the protection and security measures (section 6).'];
        yield 'analysed without a reassessment' => [static fn (): AnonymizationEntry => self::entry(techniques: 'Generalisation', analysedAt: new DateTimeImmutable('2026-11-20')), 'An analysed line of the register of anonymizations sets when its risks are to be reassessed (section 8).'];
        yield 'reassessed before analysed' => [static fn (): AnonymizationEntry => self::entry(techniques: 'Generalisation', analysedAt: new DateTimeImmutable('2026-11-20'), reassessedAt: new DateTimeImmutable('2026-11-19 23:59:59'), next: new DateTimeImmutable('2027-11-20')), 'A reassessment of the risks cannot come before their first analysis.'];
        yield 'analysis ahead of time' => [static fn (): AnonymizationEntry => self::entry(techniques: 'Generalisation', analysedAt: new DateTimeImmutable('2026-12-01 00:00:01'), next: new DateTimeImmutable('2027-12-01')), 'The register of anonymizations records an analysis once it is completed, never ahead of time.'];
        yield 'reassessment ahead of time' => [static fn (): AnonymizationEntry => self::entry(techniques: 'Generalisation', analysedAt: new DateTimeImmutable('2026-11-01'), reassessedAt: new DateTimeImmutable('2026-12-01 00:00:01'), next: new DateTimeImmutable('2027-12-01')), 'The register of anonymizations records an analysis once it is completed, never ahead of time.'];
        yield 'next on the analysis' => [static fn (): AnonymizationEntry => self::entry(techniques: 'Generalisation', analysedAt: new DateTimeImmutable('2026-11-20'), next: new DateTimeImmutable('2026-11-20')), 'The next reassessment of the risks comes after the last analysis.'];
        yield 'next before the reassessment' => [static fn (): AnonymizationEntry => self::entry(techniques: 'Generalisation', analysedAt: new DateTimeImmutable('2026-01-01'), reassessedAt: new DateTimeImmutable('2026-11-20'), next: new DateTimeImmutable('2026-11-01')), 'The next reassessment of the risks comes after the last analysis.'];
        yield 'reassessed without an analysis' => [static fn (): AnonymizationEntry => self::entry(reassessedAt: new DateTimeImmutable('2026-11-20')), 'Only a line whose risks were analysed (section 7) is reassessed (section 8).'];
        yield 'next without an analysis' => [static fn (): AnonymizationEntry => self::entry(next: new DateTimeImmutable('2027-11-20')), 'Only a line whose risks were analysed (section 7) is reassessed (section 8).'];
    }

    /**
     * @param callable(): AnonymizationEntry $build
     */
    #[DataProvider('refusals')]
    public function testAnIncompleteOrIncoherentLineIsRefused(callable $build, string $message): void
    {
        $this->expectException(InvalidPrivacyValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        $build();
    }

    private static function entry(
        string $information = 'Orders of 2025, by postal area',
        string $purposes = 'Yearly sales study',
        string $supervisor = 'Jane Roe, statistician',
        string $techniques = '',
        ?DateTimeImmutable $analysedAt = null,
        ?DateTimeImmutable $reassessedAt = null,
        ?DateTimeImmutable $next = null,
    ): AnonymizationEntry {
        return new AnonymizationEntry(self::ID, $information, $purposes, $supervisor, $techniques, $analysedAt, $reassessedAt, $next, new DateTimeImmutable('2026-12-01'));
    }
}
