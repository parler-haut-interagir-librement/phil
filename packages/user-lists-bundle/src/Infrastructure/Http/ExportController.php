<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Http;

use Generator;
use Phil\DataTableExport\Csv\CsvWriter;
use Phil\DataTableExport\Sheet;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Application\Contract\MemberDirectoryInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What an owner takes away: every list they keep as JSON, or the members of one list as CSV, through
 * phil/data-table-export, which keeps a name typed by someone else from running as a formula.
 */
final readonly class ExportController
{
    public const string ROUTE_ALL = 'phil_user_lists_export';

    public const string ROUTE_MEMBERS = 'phil_user_lists_members_csv';

    public function __construct(
        private UserLists $lists,
        private Pages $pages,
        private ?CsvWriter $csv = null,
    ) {
    }

    public function all(): JsonResponse
    {
        return new JsonResponse(['lists' => $this->lists->exportOf($this->pages->member())], Response::HTTP_OK, $this->headers('lists.json'));
    }

    public function members(string $list): StreamedResponse
    {
        $csv = $this->csv ?? throw new NotFoundHttpException('The lists have no CSV export here.');
        $owner = $this->pages->member();
        $found = $this->pages->own($owner, $list);

        try {
            $members = $this->lists->members($owner, $found->id);
        } catch (ListNotFound) {
            throw new NotFoundHttpException('No such list.');
        }

        $sheet = new Sheet($found->definition->title, ['member', 'name', 'profile'], $this->rows($members, $owner));

        return new StreamedResponse(static function () use ($csv, $sheet): void {
            $output = fopen('php://output', 'w');

            if (false === $output) {
                throw new RuntimeException('The response cannot be written.');
            }

            $csv->write($sheet, $output);
            fclose($output);
        }, Response::HTTP_OK, $this->headers(\sprintf('list-%s.csv', $found->id)) + ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param list<string> $members
     *
     * @return Generator<int, list<string|null>>
     */
    private function rows(array $members, string $owner): Generator
    {
        foreach (array_chunk($members, MemberDirectoryInterface::MAX_MEMBERS) as $some) {
            foreach ($this->pages->describe($some, $owner) as $member) {
                yield [$member['id'], $member['name'], $member['url']];
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $filename): array
    {
        return Pages::HEADERS + [
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
