<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\TranslationBundle\Application\Exception\NotFound;
use Phil\TranslationBundle\Application\Exception\SegmentChanged;
use Phil\TranslationBundle\Application\ShownSegment;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationBundle\Infrastructure\Doctrine\DoctrineSegmentRepository;
use Phil\TranslationBundle\Tests\Unit\Fixture\TwoPeople;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What a person decides is compared with the row as it is in the database at that moment, not with the one their entity
 * manager read before.
 */
#[CoversClass(DoctrineSegmentRepository::class)]
#[CoversClass(Translations::class)]
final class DoctrineSegmentLockTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'phil-segments-');
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testAnApprovalComparesTheRowAsItIsNow(): void
    {
        $people = new TwoPeople($this->connect(...));
        $fr = LanguageTag::of('fr');
        $shown = ShownSegment::of($people->rose->segment('page:1', $fr, 'p1/text'));
        $people->alix->suggest('page:1', $fr, 'p1/text', 'Salut.');

        foreach ([
            'review' => static fn (): Segment => $people->rose->review('page:1', $fr, 'p1/text', $shown),
            'translate' => static fn (): Segment => $people->rose->translate('page:1', $fr, 'p1/text', 'Allô.', $shown),
            'suggest' => static fn (): Segment => $people->rose->suggest('page:1', $fr, 'p1/text', 'Allô.', $shown),
            'clear' => static fn (): Segment => $people->rose->clear('page:1', $fr, 'p1/text', $shown),
        ] as $change => $decide) {
            try {
                $decide();
                self::fail($change.' was accepted.');
            } catch (SegmentChanged) {
                $stored = $people->alix->segment('page:1', $fr, 'p1/text');
                self::assertSame(['Salut.', SegmentState::Suggested], [$stored->target, $stored->state], $change);
            }
        }

        // Her entity manager still works, and approves what she has read since.
        $read = ShownSegment::of($people->rose->segment('page:1', $fr, 'p1/text'));
        self::assertSame('Salut.', $people->rose->review('page:1', $fr, 'p1/text', $read)->target);
        self::assertSame(['reviewed', 'alix', 'rose'], $this->connect()->fetchNumeric('SELECT state, translated_by, reviewed_by FROM phil_translation_segment'));
    }

    public function testASegmentThatIsGoneIsNotFound(): void
    {
        $people = new TwoPeople($this->connect(...));
        $fr = LanguageTag::of('fr');
        $people->rose->segment('page:1', $fr, 'p1/text');
        $this->connect()->executeStatement('DELETE FROM phil_translation_segment');

        $this->expectException(NotFound::class);
        $people->rose->translate('page:1', $fr, 'p1/text', 'Allô.');
    }

    private function connect(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->file]);
    }
}
