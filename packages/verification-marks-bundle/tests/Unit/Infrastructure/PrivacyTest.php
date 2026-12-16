<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Infrastructure;

use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarksBundle\Infrastructure\Privacy\VerificationMarksPrivacy;
use Phil\VerificationMarksBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(VerificationMarksPrivacy::class)]
final class PrivacyTest extends TestCase
{
    private const array EFFECTS = [
        'phil_verification_marks' => ErasureEffect::Deleted,
        'phil_verification_challenges' => ErasureEffect::Deleted,
        'phil_verification_marks.issuer' => ErasureEffect::Anonymised,
    ];

    public function testTheModule(): void
    {
        self::assertSame('verification_marks', $this->privacy(new Site())->module()->value);
    }

    public function testTheExportGivesTheMarksHeldAndThoseIssued(): void
    {
        $site = $this->world();
        $privacy = $this->privacy($site);

        $held = $privacy->export(DataSubject::fromString('ada'));
        $issued = $privacy->export(DataSubject::fromString('verifier-1'));

        self::assertSame(['marks'], array_keys($held));
        self::assertSame(array_map(static fn (Mark $mark): array => $mark->toArray(), $site->marks->historyOf(Site::member('ada'))), $held['marks']);
        self::assertCount(2, $held['marks']);
        self::assertSame(['issued_or_revoked'], array_keys($issued));
        self::assertSame(array_map(static fn (Mark $mark): array => $mark->toArray(), $site->marks->exportOf('verifier-1')), $issued['issued_or_revoked']);
        self::assertSame([], $privacy->export(DataSubject::fromString('cy')));
    }

    public function testASubjectNoMemberCanBeIsLeftAlone(): void
    {
        $privacy = $this->privacy($this->world());

        self::assertSame([], $privacy->export(DataSubject::fromString('ada@example.com')));
        self::assertEquals(self::EFFECTS, $privacy->erase(DataSubject::fromString('ada@example.com'))->effects);
    }

    public function testTheErasureDeletesTheMarksHeldAndTakesTheNameOffThoseIssued(): void
    {
        $site = $this->world();
        $privacy = $this->privacy($site);
        $site->marks->startDomainProof(Site::member('ada'), 'example.org');

        $report = $privacy->erase(DataSubject::fromString('ada'));
        $privacy->erase(DataSubject::fromString('verifier-1'));

        self::assertSame('verification_marks', $report->module->value);
        self::assertEquals(self::EFFECTS, $report->effects);
        self::assertSame([], $site->marks->historyOf(Site::member('ada')));
        self::assertNull($site->store->findChallenge(Site::member('ada'), 'example.org'));
        self::assertSame([], $site->marks->exportOf('verifier-1'));
        self::assertNull($site->marks->marksOf(Site::member('bob'))[0]->issuer);
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('ada')));
    }

    public function testTheTypeOfTheSubjectIsTheConfiguredOne(): void
    {
        $site = $this->world();

        self::assertSame([], new VerificationMarksPrivacy($site->marks, 'author')->export(DataSubject::fromString('ada')));
    }

    private function world(): Site
    {
        $site = new Site();
        $site->marks->grant('verifier-1', Site::member('ada'), 'Author of the book');
        $site->marks->declareAutomated(Site::member('ada'));
        $site->marks->grant('verifier-1', Site::member('bob'), 'Press officer');

        return $site;
    }

    private function privacy(Site $site): VerificationMarksPrivacy
    {
        return new VerificationMarksPrivacy($site->marks, 'member');
    }
}
