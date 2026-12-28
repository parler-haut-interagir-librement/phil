# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ExpensesBundle\PhilExpensesBundle` | The bundle: its configuration `phil_expenses`, the Doctrine mapping and its services. |
| `Phil\ExpensesBundle\Application\Expenses` | What happens to a claim: draft, lines, receipts, check, submit, approve, reject, return, withdraw, pay, repeat, public ledger. |
| `Phil\ExpensesBundle\Application\ConfiguredPolicy` | Reads the configured policy. |
| `Phil\ExpensesBundle\Domain\Policy\ExpensePolicy` | The text, its hash, the categories, the thresholds, the taxes and the mileage rate. |
| `Phil\ExpensesBundle\Domain\Policy\Category` | A kind of expense: label, account, recoverable taxes, limit. |
| `Phil\ExpensesBundle\Domain\Policy\MileageRate` | The published rate by unit of distance. |
| `Phil\ExpensesBundle\Domain\Policy\Distance` | A distance in tenths of the unit. |
| `Phil\ExpensesBundle\Domain\Policy\PolicyViolation`, `ViolationKind` | What a claim breaks of the policy. |
| `Phil\ExpensesBundle\Domain\Model\ExpenseClaim` | A claim, mapped on `phil_expense_claim`. |
| `Phil\ExpensesBundle\Domain\Model\ExpenseLine` | A line of a claim, mapped on `phil_expense_line`. |
| `Phil\ExpensesBundle\Domain\Model\Receipt` | A receipt or an invoice referred to, mapped on `phil_expense_receipt`. |
| `Phil\ExpensesBundle\Domain\Model\JournalEntry` | A line of a claim's journal, mapped on `phil_expense_journal`. |
| `Phil\ExpensesBundle\Domain\Claim\ClaimKind`, `ClaimStatus`, `JournalKind` | Reimbursement or invoice, where a claim stands, what a journal line records. |
| `Phil\ExpensesBundle\Domain\Claim\ReceiptFile` | A file of the application's storage, as a claim refers to it. |
| `Phil\ExpensesBundle\Domain\Claim\PublicExpense`, `Subtotal` | What the public reads of an approved claim, and its share by category or account. |
| `Phil\ExpensesBundle\Domain\Claim\ExpenseRepository` | The port of the storage. |
| `Phil\ExpensesBundle\Domain\Event\ExpenseSubmitted`, `ApprovalRecorded`, `ExpenseApproved`, `ExpenseRejected`, `ExpenseReturned`, `ExpenseWithdrawn`, `ExpensePaid`, `RepeatDrafted` | The events of a claim's life, on `ExpenseEvent`. |
| `Phil\ExpensesBundle\Domain\Exception\ExpenseRefused` | What the domain throws, with the violations of a claim the policy refused. |
| `Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository` | The storage on the Doctrine ORM. |
| `Phil\ExpensesBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\ExpensesBundle\Infrastructure\Console\RepeatCommand` | `phil:expenses:repeat`. |
| `Phil\ExpensesBundle\Infrastructure\Privacy\ExpensePrivacy` | The claims of a person in an access request. |
