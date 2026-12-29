# Expenses

## A claim

A claim belongs to its requester, the identifier the application gives the person. It is a reimbursement, paid back to
them, or an invoice, paid to the supplier it names as its payee. Its title is public once it is approved; its lines'
descriptions are not.

Only its requester changes it, and only as a draft:

| Step | Method |
|---|---|
| Write it | `Expenses::draft()`, then `describe()` to change its title or payee |
| Add an amount spent | `addLine()`: a category, a date, a description and an amount in the policy's currency |
| Add a distance driven | `addMileage()`: a `Distance` read as typed, such as `12.5`; an invoice holds none |
| Remove a line | `removeLine()`, with its receipts; the positions of the others never change |
| Attach a receipt | `attachReceipt()` on a line, or on the whole claim when the line is `null`, as an invoice is |
| Check it | `check()`: every `PolicyViolation`, none when it may be submitted |
| Submit it | `submit()`, refused with every violation when it breaks the policy |

### Two requests at once

A claim has a version, which each change of the claim, its lines or its receipts moves. Of two requests that read the
same claim — one submits it while the other adds a line —, the first to flush wins; the flush of the second throws
Doctrine's `OptimisticLockException` and writes nothing. Catch it around the flush, and show the claim again as it now
is: what the policy checked is always what the reviewers read. The events of the refused request have already left, so
send emails after the flush.

The daily command flushes all its drafts together: when someone changes one of these claims at that moment, it fails and
drafts none. Run it again: the claims are still due.

## The policy

`Expenses::policy()` gives the text to show the requester before they submit, its categories and its thresholds. At
submission the bundle checks that the claim has lines, that each line's category is still in the policy, that each
amount above `receipt_required_above` has a receipt, that no line is above its category's limit, and that an invoice
is attached. The claim keeps the SHA-256 of the text it was submitted under, and how many approvals its total needs.

## Taxes and mileage

An amount spent includes its taxes, as a receipt shows them. When its category names recoverable taxes, they are taken
out of it with phil/tax at the policy's rates: 10.00 $ with GST and QST holds 0.44 $ and 0.87 $. The approval books
the amount net of them to the category's account, and the taxes to recover apart.

A distance is kept in tenths of the unit and priced at the published rate, rounded half up to the cent: 12.5 km at
0.70 $ is 8.75 $. Mileage needs no receipt.

## Reviews

| Step | Method | Who |
|---|---|---|
| Approve | `approve()` | Anyone but the requester; the second approval, when the total needs it, anyone but the requester and the first approver |
| Reject | `reject()`, with a reason | Anyone but the requester |
| Return for a change | `returnToRequester()`, with what to change | Anyone but the requester; the approvals it had are dropped |
| Withdraw | `withdraw()` | The requester, before a decision |
| Pay | `pay()`, with the reference of the payment | Anyone but the requester |

The application decides who may review and pay, with its roles and voters; the bundle refuses only what no role
allows, with `ExpenseRefused`.

## Repetitions

`repeat()` makes a new draft of a claim every 1 to 12 months, the first one that many months after; `stopRepeating()`
ends it, and a withdrawal too. Occurrences are counted from the first day: a claim repeated monthly from the 31st of
January is due on the 28th of February, then on the 31st of March. The daily command drafts each claim due, its lines
dated on the occurrence and without receipts; `RepeatDrafted` tells its requester.

## The journal and the events

Every step is a line of the claim's journal, written once: what happened, when, who did it, and its reason or
reference. Each step dispatches its event before the application flushes: `ExpenseSubmitted`, `ApprovalRecorded` for
the first of two approvals, `ExpenseApproved`, `ExpenseRejected`, `ExpenseReturned`, `ExpenseWithdrawn`, `ExpensePaid`
and `RepeatDrafted`.

## The public ledger

`publicLedger($from, $until)` gives the claims approved in that period as `PublicExpense`: their kind, title, total,
the share of each category, and when they were approved and paid. Who asked, who was paid, the lines' descriptions and
the receipts stay out: a transparent budget publishes it as it is.
