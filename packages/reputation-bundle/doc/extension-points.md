# Extension points

These contracts may change until 1.0.0.

| Contract | What it is for | By default |
|---|---|---|
| `SubjectDirectoryInterface` | Which contributions a reader may see, with their title and page. | `NoSubjects`: every one is hidden. |
| `CurrentMemberInterface` | Who is signed in. | The user identifier of the security token. |
| `MemberLocksInterface` | One change of a member at a time. | `symfony/lock`. |
| `LedgerTransactionInterface` | The writes of one change together. | A transaction of the connection. |
| `ReputationStoreInterface` | Where the ledger is kept, from phil/reputation. | `DbalReputationStore`. |
| `SerialVotesInterface` | The serial votes the moderators' page lists. | The ledger. |

## Events

Both come from phil/reputation, and `Recognitions` dispatches them after the commit.

| Event | When |
|---|---|
| `ReputationChanged` | The points of a member moved. |
| `SerialVotingDetected` | The day's recognitions from one peer to one member were annulled. |

The change is recorded when they leave. A listener that fails changes nothing: its error goes to the log, the
other events are still dispatched, and the page goes on.

## Templates

Override a page in `templates/bundles/PhilReputationBundle/`, or give your layout in `pages.layout`.
