<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Infrastructure\Privacy;

use DateTimeImmutable;
use DateTimeInterface;
use Override;
use Phil\ExpensesBundle\Domain\Claim\ExpenseRepository;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Domain\Model\ExpenseLine;
use Phil\ExpensesBundle\Domain\Model\Receipt;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The expenses' part of an access request, the data subject being the application's identifier of the person: the
 * claims they made, with their lines and the names of their receipts. The files stay in the application's storage,
 * which answers for them; the reviewers' identifiers are left out, being about other people.
 */
final readonly class ExpensePrivacy implements PersonalDataExporter
{
    public const string MODULE = 'expenses';

    public function __construct(
        private ExpenseRepository $claims,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $claims = array_map(fn (ExpenseClaim $claim): array => [
            'claim' => $claim->id,
            'kind' => $claim->kind->value,
            'title' => $claim->title(),
            'payee' => $claim->payee(),
            'status' => $claim->status()->value,
            'total' => $claim->total()->toDecimal(),
            'currency' => $claim->currency,
            'created_at' => self::date($claim->createdAt),
            'submitted_at' => self::date($claim->submittedAt()),
            'paid_at' => self::date($claim->paidAt()),
            'lines' => array_map(static fn (ExpenseLine $line): array => [
                'category' => $line->category,
                'incurred_on' => $line->incurredOn->format('Y-m-d'),
                'description' => $line->description,
                'amount' => $line->amount()->toDecimal(),
                'distance' => $line->distance()?->toDecimal(),
            ], $this->claims->linesOf($claim->id)),
            'receipts' => array_map(static fn (Receipt $receipt): array => [
                'name' => $receipt->name,
                'media_type' => $receipt->mediaType,
                'attached_at' => self::date($receipt->attachedAt),
            ], $this->claims->receiptsOf($claim->id)),
        ], $this->claims->ofRequester($subject->value));

        return [] === $claims ? [] : ['claims' => $claims];
    }

    private static function date(?DateTimeImmutable $date): ?string
    {
        return $date?->format(DateTimeInterface::ATOM);
    }
}
