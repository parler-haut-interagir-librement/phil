# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store a group | Keep `GroupJson::encode()` in a JSON column, beside the group id and the columns the application searches |
| Give the members their data | Hand them `GroupJson::encode()` |
| Convert an expense in another currency | Give `ExchangeRate::of()` the rate of the day from the source the application trusts |
| Keep receipts | Store the file where the application keeps files, and give its key as the expense's receipt |
| Limit who sees an expense | Show it through `expensesInvolving()` and `receiptFor()`, for the member the user is |
| Open a group without an account | Store `SecretLink::digest()`, put the token in the address, and check it with `matches()` |
| Pay a reimbursement | Leave it to the members, and record what they paid as a `Settlement` |
| Show a balance in a language | Format the `Money` of a `Statement` with the application's formatter |
