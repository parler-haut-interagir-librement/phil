<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Editing\AuthorPrivacy;
use Phil\ContentBundle\Domain\Draft\WorkingCopy;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Privacy\ContentPrivacy;
use Phil\ContentBundle\Tests\Unit\Fixture\InMemoryContents;
use Phil\ContentBundle\Tests\Unit\Fixture\InMemoryWorkingCopies;
use Phil\LocaleDimensions\Locale;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContentPrivacy::class)]
#[CoversClass(AuthorPrivacy::class)]
#[CoversClass(WorkingCopy::class)]
final class ContentPrivacyTest extends TestCase
{
    public function testTheCopiesOfAnAuthorAreExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $copies = new InMemoryWorkingCopies();
        $transaction = new InMemoryContents()->transaction;
        $privacy = new ContentPrivacy(new AuthorPrivacy($copies, $transaction));
        $news = ContentReference::of('news', '42');
        $now = new DateTimeImmutable('2026-12-29 10:00 UTC');
        $named = WorkingCopy::named($news, Locale::fromString('en'), 'short', 'ada', ['excerptTitle' => 'Short'], $now);
        $bobs = WorkingCopy::autosave($news, Locale::fromString('fr'), 'bob', [], $now);

        foreach ([WorkingCopy::autosave($news, Locale::fromString('fr'), 'ada', ['excerptTitle' => 'Tapé'], $now), $named, $bobs] as $copy) {
            $copies->add($copy);
        }

        $ada = DataSubject::fromString('ada');

        self::assertSame('content', $privacy->module()->value);
        self::assertSame([
            'autosaves' => [['content' => 'news:42', 'locale' => 'fr', 'saved_at' => '2026-12-29T10:00:00+00:00', 'data' => ['excerptTitle' => 'Tapé']]],
            'named_drafts' => [['name' => 'short', 'content' => 'news:42', 'locale' => 'en', 'saved_at' => '2026-12-29T10:00:00+00:00', 'data' => ['excerptTitle' => 'Short']]],
        ], $privacy->export($ada));
        self::assertSame(['autosaves'], array_keys($privacy->export(DataSubject::fromString('bob'))), 'Only what there is.');

        $runs = $transaction->runs;
        $report = $privacy->erase($ada);

        self::assertSame($runs + 1, $transaction->runs);
        self::assertSame(['phil_content_working_copy' => ErasureEffect::Deleted, 'phil_content_working_copy.author' => ErasureEffect::Redacted], $report->effects);
        self::assertSame([$named, $bobs], $copies->findAllOf($news));
        self::assertNull($named->author());
        self::assertSame(['excerptTitle' => 'Short'], $named->data());
        self::assertSame([], $privacy->export($ada));
        self::assertEquals($report, $privacy->erase($ada));
    }

    public function testAnAutosaveKeepsItsAuthor(): void
    {
        $autosave = WorkingCopy::autosave(ContentReference::of('news', '42'), Locale::fromString('fr'), 'ada', [], new DateTimeImmutable('2026-12-29'));
        $autosave->forgetAuthor();

        self::assertSame('ada', $autosave->author(), 'Without one, nobody would find it again: it is deleted instead.');
    }
}
