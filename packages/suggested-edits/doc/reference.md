# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `SuggestedEdits` | The service: suggest, review, accept, reject, withdraw, the queue, erase a member. |
| `Suggestion` | One suggestion: target, author, base, proposed text, tokenizer, summary, status, reviewer, reason. |
| `SuggestionStatus` | `Pending`, `Accepted`, `PartlyAccepted`, `Rejected` or `Withdrawn`. |
| `Target` | A subject of the application and, optionally, a UJO block. |
| `Review` | A suggestion read against the current text: its changes, and the text merged with those kept. |
| `SuggestedChange` | One change, whether it still applies, and where in the current text. |
| `Acceptance` | The text the content becomes, the changes made, and the co-author to credit. |
| `Merger` | The three-way merge, token by token, on `phil/text-diff`. |
| `Limits` | The bounds on texts, waiting suggestions and edits searched for. |
| `Identifier` | The checks of a member, a summary and a reason. |
| `InMemorySuggestionStore` | The store in memory, for tests and scripts. |
| `Contract\SuggestionPolicyInterface` | Who may suggest and who may review. |
| `Contract\SuggestionStoreInterface` | Where the suggestions live. |
| `Event\SuggestionSubmitted` | A member suggested an edit. |
| `Event\SuggestionAccepted` | A reviewer accepted a suggestion, whole or in part. |
| `Event\SuggestionRejected` | A reviewer refused a suggestion. |
| `Event\SuggestionWithdrawn` | Its author withdrew a suggestion. |
| `Exception\SuggestedEditsExceptionInterface` | Every exception of the package. |
| `Exception\InvalidSuggestion` | A value out of its bounds. |
| `Exception\SuggestionRefused` | The member may not make this gesture, named by `$reason`. |
| `Exception\LimitReached` | Too many suggestions wait for the target, or from the member. |
| `Exception\ChangeNotApplicable` | A change asked for no longer applies, named in `$changes`. |
| `Exception\UnknownSuggestion` | No suggestion has this identifier. |
