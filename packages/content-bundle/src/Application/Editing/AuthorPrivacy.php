<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Application\Editing;

use DateTimeInterface;
use Phil\ContentBundle\Application\Persistence\ContentTransaction;
use Phil\ContentBundle\Domain\Contract\WorkingCopyRepository;

/**
 * An author's working copies, for the export and the erasure of their data. Their autosaves, which nobody else reads,
 * are deleted; a named draft belongs to the content and stays for its other editors, without its author.
 */
final readonly class AuthorPrivacy
{
    public function __construct(
        private WorkingCopyRepository $copies,
        private ContentTransaction $transaction,
    ) {
    }

    /**
     * @param string $author the author as the working copies name them, Symfony's user identifier
     *
     * @return array{autosaves: list<array<string, mixed>>, named_drafts: list<array<string, mixed>>}
     */
    public function export(string $author): array
    {
        $export = ['autosaves' => [], 'named_drafts' => []];

        foreach ($this->copies->findAllBy($author) as $copy) {
            $kept = ['content' => $copy->content()->toString(), 'locale' => $copy->locale()->value, 'saved_at' => $copy->savedAt()->format(DateTimeInterface::ATOM), 'data' => $copy->data()];

            if ($copy->isAutosave()) {
                $export['autosaves'][] = $kept;
            } else {
                $export['named_drafts'][] = ['name' => $copy->name(), ...$kept];
            }
        }

        return $export;
    }

    public function forget(string $author): void
    {
        $this->transaction->run(function () use ($author): void {
            foreach ($this->copies->findAllBy($author) as $copy) {
                if ($copy->isAutosave()) {
                    $this->copies->remove($copy);
                } else {
                    $copy->forgetAuthor();
                }
            }
        });
    }
}
