<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Integration;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Domain\Model\ExpenseLine;
use Phil\ExpensesBundle\Domain\Model\Receipt;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Two requests of one requester that both read the draft before either writes: one submits it, the other changes it.
 * The first to write wins, whole; the other writes nothing.
 */
abstract class ClaimRaceTestCase extends TestCase
{
    /**
     * An entity manager of its own at each call, on tables the first call creates.
     */
    abstract protected function entityManager(): EntityManagerInterface;

    /**
     * @return iterable<string, array{Closure(Expenses, ExpenseClaim): mixed}>
     */
    public static function changes(): iterable
    {
        yield 'a line above the second approval' => [static fn (Expenses $expenses, ExpenseClaim $claim): ExpenseLine => $expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-02'), 'Desk', Policies::money('5000'))];
        yield 'a distance' => [static fn (Expenses $expenses, ExpenseClaim $claim): ExpenseLine => $expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-02'), 'Site', Distance::read('12.5'))];
        yield 'a line removed' => [static fn (Expenses $expenses, ExpenseClaim $claim): ExpenseClaim => $expenses->removeLine($claim->id, 'ada', 1)];
        yield 'a receipt detached' => [static fn (Expenses $expenses, ExpenseClaim $claim): ExpenseClaim => $expenses->detachReceipt($claim->id, 'ada', $expenses->receipts($claim->id)[0]->id)];
        yield 'a receipt attached' => [static fn (Expenses $expenses, ExpenseClaim $claim): Receipt => $expenses->attachReceipt($claim->id, 'ada', 1, Policies::receipt('other.pdf'), Policies::at('2026-03-02'))];
        yield 'another title' => [static fn (Expenses $expenses, ExpenseClaim $claim): ExpenseClaim => $expenses->describe($claim->id, 'ada', 'Other', null)];
    }

    /**
     * @param Closure(Expenses, ExpenseClaim): mixed $change
     */
    #[DataProvider('changes')]
    public function testAChangeWrittenAfterTheSubmissionIsRefused(Closure $change): void
    {
        [$submitting, $changing, $id] = $this->twoReadersOfOneDraft();
        $before = $this->contentOf($id);

        $this->expenses($submitting)->submit($id, 'ada', Policies::at('2026-03-03'));
        $change($this->expenses($changing), $this->expenses($changing)->get($id));
        $submitting->flush();

        self::assertTrue($this->isRefused($changing));
        self::assertSame($before, $this->contentOf($id));
        self::assertSame(ClaimStatus::Submitted, $this->expenses($this->entityManager())->get($id)->status());
    }

    /**
     * @param Closure(Expenses, ExpenseClaim): mixed $change
     */
    #[DataProvider('changes')]
    public function testASubmissionWrittenAfterAChangeIsRefused(Closure $change): void
    {
        [$submitting, $changing, $id] = $this->twoReadersOfOneDraft();

        $this->expenses($submitting)->submit($id, 'ada', Policies::at('2026-03-03'));
        $change($this->expenses($changing), $this->expenses($changing)->get($id));
        $changing->flush();
        $changed = $this->contentOf($id);

        self::assertTrue($this->isRefused($submitting));
        self::assertSame($changed, $this->contentOf($id));
        self::assertSame(ClaimStatus::Draft, $this->expenses($this->entityManager())->get($id)->status());
    }

    /**
     * @return array{EntityManagerInterface, EntityManagerInterface, string}
     */
    private function twoReadersOfOneDraft(): array
    {
        $writing = $this->entityManager();
        $expenses = $this->expenses($writing);
        $id = $expenses->draft(ClaimKind::Reimbursement, 'ada', 'Supplies', null, Policies::at('2026-03-01'))->id;
        $expenses->addLine($id, 'ada', 'office', Policies::at('2026-03-01'), 'Paper', Policies::money('50'));
        $expenses->attachReceipt($id, 'ada', 1, Policies::receipt(), Policies::at('2026-03-01'));

        $writing->flush();

        $readers = [$this->entityManager(), $this->entityManager()];

        foreach ($readers as $reader) {
            self::assertSame(ClaimStatus::Draft, $this->expenses($reader)->get($id)->status());
        }

        return [...$readers, $id];
    }

    /**
     * @return array{string, int, list<int>, list<string>}
     */
    private function contentOf(string $id): array
    {
        $expenses = $this->expenses($this->entityManager());
        $claim = $expenses->get($id);

        return [
            $claim->title(),
            $claim->total()->minorUnits,
            array_map(static fn (ExpenseLine $line): int => $line->position, $expenses->lines($id)),
            array_map(static fn (Receipt $receipt): string => $receipt->id, $expenses->receipts($id)),
        ];
    }

    private function isRefused(EntityManagerInterface $entityManager): bool
    {
        try {
            $entityManager->flush();
        } catch (OptimisticLockException) {
            return true;
        }

        return false;
    }

    private function expenses(EntityManagerInterface $entityManager): Expenses
    {
        return new Expenses(new DoctrineExpenseRepository($entityManager), Policies::policy());
    }
}
