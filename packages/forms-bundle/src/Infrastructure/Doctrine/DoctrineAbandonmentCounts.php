<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\FormsBundle\Domain\Contract\AbandonmentCounts;
use Phil\FormsBundle\Domain\Model\AbandonmentCount;
use Phil\FormsBundle\Domain\Model\Form;

/**
 * The abandonments in the table of `AbandonmentCount`, each counted in one statement.
 */
final readonly class DoctrineAbandonmentCounts implements AbandonmentCounts
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function add(Form $form, string $field): void
    {
        if ($this->increment($form, $field)) {
            return;
        }

        try {
            $this->entityManager->getConnection()->insert($this->table(), ['form' => $form->id, 'field_name' => $field, 'abandoned' => 1]);
        } catch (UniqueConstraintViolationException) {
            // Another visit counted the first one meanwhile: the row is there now.
            $this->increment($form, $field);
        }
    }

    #[Override]
    public function of(Form $form): array
    {
        /** @var array<string, int|numeric-string> $kept */
        $kept = $this->entityManager->getConnection()->fetchAllKeyValue('SELECT field_name, abandoned FROM '.$this->table().' WHERE form = ?', [$form->id]);
        $counts = [];

        foreach ($form->fields() as $field) {
            $counts[$field->name] = (int) ($kept[$field->name] ?? 0);
        }

        return $counts;
    }

    #[Override]
    public function reset(Form $form): void
    {
        $this->entityManager->getConnection()->delete($this->table(), ['form' => $form->id]);
    }

    private function increment(Form $form, string $field): bool
    {
        return 1 === $this->entityManager->getConnection()->executeStatement('UPDATE '.$this->table().' SET abandoned = abandoned + 1 WHERE form = ? AND field_name = ?', [$form->id, $field]);
    }

    private function table(): string
    {
        return $this->entityManager->getClassMetadata(AbandonmentCount::class)->getTableName();
    }
}
