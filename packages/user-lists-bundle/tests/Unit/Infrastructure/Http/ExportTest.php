<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure\Http;

use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserLists;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Infrastructure\Http\ExportController;
use Phil\UserListsBundle\Infrastructure\Http\Pages;
use Phil\UserListsBundle\Tests\Unit\Fixture\Members;
use Phil\UserListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * What an owner takes away: their lists as JSON, a list's members as CSV.
 */
#[CoversClass(ExportController::class)]
#[CoversClass(Pages::class)]
final class ExportTest extends TestCase
{
    public function testEveryListAsJson(): void
    {
        $stage = new Stage();
        $list = $stage->list('ada', 'Équipe', 'bob', '42');
        $stage->list('bob', 'Not hers', 'ada');
        $response = $stage->get('/lists/export.json');

        self::assertSame(['lists' => [[
            'id' => $list->id,
            'created_at' => $list->toArray()['created_at'],
            'updated_at' => $list->toArray()['updated_at'],
            'title' => 'Équipe',
            'description' => '',
            'visibility' => 'private',
            'exclusive' => false,
            'replies_policy' => 'list',
            'members' => ['bob', '42'],
        ]]], json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        $this->assertDownload('lists.json', $response);
    }

    #[DataProvider('downloads')]
    public function testAVisitorSignsInFirst(string $path): void
    {
        $stage = new Stage(null);
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared), 'bob');

        $this->expectException(AccessDeniedException::class);

        $stage->get(\sprintf($path, $list->id));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function downloads(): iterable
    {
        yield 'the lists' => ['/lists/export.json'];
        yield 'the members' => ['/lists/%s/members.csv'];
    }

    public function testTheMembersAsCsvWithoutAFormula(): void
    {
        $stage = new Stage(directory: new Members(['gone'], ['bob' => '=1+1', 'cleo' => '@SUM(A1)', 'dan' => '-2+3', 'eve' => '+3-2']));
        $list = $stage->list('ada', 'Players', 'bob', 'cleo', 'dan', 'eve', 'gone');
        $response = $stage->get('/lists/'.$list->id.'/members.csv');

        self::assertSame("\u{FEFF}member,name,profile\r\nbob,'=1+1,/members/bob\r\ncleo,'@SUM(A1),/members/cleo\r\ndan,'-2+3,/members/dan\r\neve,'+3-2,/members/eve\r\ngone,gone,\r\n", Stage::streamed($response));
        self::assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertDownload('list-'.$list->id.'.csv', $response);
    }

    public function testTheLargestListIsNamedTwoHundredMembersAtATime(): void
    {
        $directory = new Members();
        $stage = new Stage(directory: $directory);
        $list = $stage->list();
        $stage->store->addMembers($list->id, array_map(static fn (int $i): string => 'member-'.$i, range(1, UserLists::MAX_MEMBERS)), UserLists::MAX_MEMBERS);
        $csv = Stage::streamed($stage->get('/lists/'.$list->id.'/members.csv'));

        self::assertSame(1 + UserLists::MAX_MEMBERS, substr_count($csv, "\r\n"));
        self::assertStringEndsWith("member-5000,MEMBER-5000,/members/member-5000\r\n", $csv);
        self::assertSame(array_fill(0, 25, 200), array_map(static fn (array $asked): int => \count($asked[0]), $directory->asked));
    }

    public function testASharedListIsNotExportedByItsReaders(): void
    {
        $stage = new Stage('bob');
        $list = $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared), 'bob');

        $this->expectException(NotFoundHttpException::class);

        $stage->get('/lists/'.$list->id.'/members.csv');
    }

    public function testAListDeletedWhileItIsExported(): void
    {
        $stage = new Stage();
        $list = $stage->list();
        $stage->store->before('find', static function (InMemoryUserListsStore $store) use ($list): void {
            $store->delete($list->id);
        }, 1);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such list.');

        $stage->get('/lists/'.$list->id.'/members.csv');
    }

    public function testWithoutTheWriterThereIsNoCsv(): void
    {
        $stage = new Stage(csv: false);
        $list = $stage->list('ada', 'Players', 'bob');
        self::assertStringNotContainsString('CSV', Stage::text($stage->get('/lists/'.$list->id)));

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('The lists have no CSV export here.');

        $stage->get('/lists/'.$list->id.'/members.csv');
    }

    private function assertDownload(string $filename, Response $response): void
    {
        self::assertSame(
            ['attachment; filename='.$filename, 'nosniff', 'no-store, private', 'noindex'],
            array_map($response->headers->get(...), ['Content-Disposition', 'X-Content-Type-Options', 'Cache-Control', 'X-Robots-Tag']),
        );
    }
}
