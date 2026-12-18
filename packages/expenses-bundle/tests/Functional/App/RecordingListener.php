<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Functional\App;

use Phil\ExpensesBundle\Domain\Event\ExpenseApproved;
use Phil\ExpensesBundle\Domain\Event\ExpenseSubmitted;

/**
 * What the application's listeners would do: tell the reviewers of a claim submitted, and book a claim approved.
 */
final class RecordingListener
{
    /** @var list<string> */
    public array $submitted = [];

    /** @var list<ExpenseApproved> */
    public array $approved = [];

    public function onSubmitted(ExpenseSubmitted $submitted): void
    {
        $this->submitted[] = $submitted->claimId;
    }

    public function onApproved(ExpenseApproved $approved): void
    {
        $this->approved[] = $approved;
    }
}
