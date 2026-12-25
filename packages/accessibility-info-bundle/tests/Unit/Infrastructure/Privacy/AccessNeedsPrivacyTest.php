<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Infrastructure\Privacy;

use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryAccessNeedsStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Privacy\AccessNeedsPrivacy;
use Phil\AccessibilityInfoBundle\Tests\Unit\Fixture\ContextSealer;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessNeedsPrivacy::class)]
#[CoversClass(AccessNeedsVault::class)]
final class AccessNeedsPrivacyTest extends TestCase
{
    public function testTheNeedsOfEveryEventAreExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $store = new InMemoryAccessNeedsStore();
        $vault = new AccessNeedsVault($store, new ContextSealer());
        $vault->declare(InfoKey::of('salon'), 'ada@example.org', AccessNeeds::of([Feature::QuebecSignLanguage], true, 'Front row'));
        $vault->declare(InfoKey::of('2027'), 'ada@example.org', AccessNeeds::of([Feature::Braille]));
        $vault->declare(InfoKey::of('salon'), 'grace', AccessNeeds::of([Feature::Braille]));

        $store->put(InfoKey::of('gala'), 'ada@example.org', 'sealed under a key that is gone');

        $privacy = new AccessNeedsPrivacy($vault);
        $ada = DataSubject::fromString('ada@example.org');

        self::assertSame('accessibility_info', $privacy->module()->value);
        self::assertSame(['access_needs' => [
            ['key' => '2027', 'readable' => true, 'features' => ['braille'], 'support_person' => false, 'note' => null],
            ['key' => 'gala', 'readable' => false],
            ['key' => 'salon', 'readable' => true, 'features' => ['lsq'], 'support_person' => true, 'note' => 'Front row'],
        ]], $privacy->export($ada));

        $report = $privacy->erase($ada);

        self::assertSame(['phil_accessibility_info_access_need' => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $store->ofParticipant('ada@example.org'));
        self::assertSame([], $privacy->export($ada));
        self::assertNotNull($vault->of(InfoKey::of('salon'), 'grace'));
        self::assertEquals($report, $privacy->erase($ada));
    }

    public function testForgettingSaysHowManyDeclarationsWent(): void
    {
        $vault = new AccessNeedsVault(new InMemoryAccessNeedsStore(), new ContextSealer());
        $vault->declare(InfoKey::of('salon'), 'ada', AccessNeeds::of([Feature::Braille]));
        $vault->declare(InfoKey::of('gala'), 'ada', AccessNeeds::of([Feature::Braille]));

        self::assertSame(2, $vault->forget('ada'));
        self::assertSame(0, $vault->forget('ada'));
    }

    public function testASubjectThatCannotBeAParticipantHasNothingHere(): void
    {
        $privacy = new AccessNeedsPrivacy(new AccessNeedsVault(new InMemoryAccessNeedsStore(), new ContextSealer()));
        $long = DataSubject::fromString(str_repeat('a', 192));

        self::assertSame([], $privacy->export($long));
        self::assertSame('accessibility_info', $privacy->erase($long)->module->value);
    }
}
