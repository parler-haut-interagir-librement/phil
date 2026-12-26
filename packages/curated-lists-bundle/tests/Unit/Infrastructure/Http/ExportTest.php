<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure\Http;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\Export\OpmlExport;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Http\ExportController;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Items;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

#[CoversClass(ExportController::class)]
#[CoversClass(Pages::class)]
final class ExportTest extends TestCase
{
    #[TestWith(['md', 'text/markdown; charset=UTF-8'])]
    #[TestWith(['opml', 'text/x-opml; charset=UTF-8'])]
    public function testAnAttachmentOfWhatTheLibraryWrites(string $format, string $type): void
    {
        $items = new Items(['hidden']);
        $stage = new Stage(null, items: $items, indexed: true);
        $list = $stage->list('ada', new ListDefinition('Games', 'To play', Access::Closed, true), 'chess', 'hidden', 'go');
        $response = $stage->get('/lists/'.$list->id.'/export.'.$format);
        $entries = $stage->lists->entries(null, $list->id);

        self::assertSame('md' === $format ? new MarkdownExport($items)->render($list, $entries) : new OpmlExport($items)->render($list, $entries), $response->getContent());
        self::assertStringContainsString('CHESS', $response->getContent());
        self::assertStringNotContainsStringIgnoringCase('hidden', $response->getContent());
        self::assertSame(
            [200, $type, 'attachment; filename=list-'.$list->id.'.'.$format, 'nosniff', 'no-store, private', 'noindex'],
            [$response->getStatusCode(), $response->headers->get('Content-Type'), $response->headers->get('Content-Disposition'), $response->headers->get('X-Content-Type-Options'), $response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')],
        );
    }

    public function testNoOtherFormat(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        $this->expectException(ResourceNotFoundException::class);

        $stage->get('/lists/'.$list->id.'/export.html');
    }

    public function testAFormatTheRouteOfTheApplicationLetsIn(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such export.');

        $stage->controller(ExportController::class)($list->id, 'html');
    }

    #[TestWith([null])]
    #[TestWith(['bob'])]
    public function testAPrivateListIsNoList(?string $viewer): void
    {
        $stage = new Stage($viewer);
        $list = $stage->list();

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->get('/lists/'.$list->id.'/export.md');
    }

    public function testAListDeletedMeanwhile(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $stage->store->before('find', static fn (InMemoryCuratedListsStore $store) => $store->delete($list->id), 1);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->get('/lists/'.$list->id.'/export.md');
    }
}
