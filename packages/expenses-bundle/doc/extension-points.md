# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store the claims elsewhere than with Doctrine | Implement `Phil\ExpensesBundle\Domain\Claim\ExpenseRepository`, and declare `Expenses` with it |
| Tell the reviewers and the requester | Listen to `ExpenseSubmitted`, `ApprovalRecorded`, `ExpenseRejected`, `ExpenseReturned` and `RepeatDrafted` |
| Book and pay a claim | Listen to `ExpenseApproved`, whose `byAccount` and `recoverableTax` make the entry, and `ExpensePaid` |
| Publish the budget | Read `Expenses::publicLedger()` |
| Answer access requests | Install phil/privacy-bundle; the bundle tags its exporter `phil_privacy.exporter` |
