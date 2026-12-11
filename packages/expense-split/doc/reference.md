# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Group` | A valid group: members, expenses and settlements in one currency; its changes, statements, disputed expenses, the expenses a member sees and the settlement plan. |
| `Member` | A person who shares the expenses: an id and a name. |
| `Expense` | An expense one member paid for some of the group: its amount as paid, cost to the group, shares, day, rate, receipt and dispute. |
| `Split` | Who shares an expense, and by which weights; allocates an amount to the unit. |
| `SplitMethod` | Equally, by shares, by percentages or by amounts. |
| `Share` | What one participant owes of an expense, in the currency of the group. |
| `ExchangeRate` | The rate of the day an expense in another currency was converted at. |
| `Dispute` | A member's objection to an expense, which holds it out of the balances. |
| `Settlement` | A reimbursement one member recorded to another. |
| `Statement` | Where a member stands: paid, owed, sent, received, disputed and the balance. |
| `SettlementPlan` | Proposes the reimbursements that bring every balance to zero. |
| `Transfer` | A reimbursement the plan proposes. |
| `SecretLink` | The secret of a link that opens a group, and its digest. |
| `Format\GroupJson` | The stored form of a group, as JSON or as an array. |
| `Exception\ExpenseSplitException` | Every exception the library throws. |
| `Exception\InvalidGroup` | A group, a part of it or a stored form that breaks a rule, with the place and the reason. |
| `Exception\UnknownEntry` | A change or a lookup that names a member, an expense or a settlement the group lacks. |
