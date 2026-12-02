# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Reputation` | The service: `standingOf()`, `pointsOf()`, `recognize()`, `retract()`, `correct()`, `markNotHelpful()`, `withdrawNotHelpful()`, `notHelpfulOf()`, `historyOf()`, `forgetVoter()`, `forgetMember()`. |
| `ReputationRules` | The kinds of recognition, the starting points, the floor, the daily cap, the serial voting threshold, the time zone; `default()`, `fromArray()`, `kind()`. |
| `RecognitionKind` | A way peers recognize a contribution, its points and whether they count toward the cap. |
| `Entry`, `EntryType` | A line of the ledger: a recognition, a correction or a "not helpful", annulled or not. |
| `Standing` | A member's points, the capped points counted today and those left. |
| `HistoryLine` | A line of the readable history: points asked and counted, without the peer. |
| `ReputationChange` | A change of points and its cause; `delta()`. |
| `ReputationMetric` | The reputation as a metric of a `phil/trust-levels` activity. |
| `Identifier` | The checks of members, kinds, subjects and reasons. |
| `Contract\ReputationStoreInterface`, `InMemoryReputationStore` | Where the ledger is kept. |
| `Event\ReputationChanged` | Dispatched after a member's points changed. |
| `Event\SerialVotingDetected` | Dispatched when a day's recognitions between two members are annulled. |
| `Exception\ReputationExceptionInterface` | Every exception of the package. |
| `Exception\InvalidReputation`, `InvalidReputationRules` | A value or a configuration refused. |
| `Exception\SelfRecognitionRefused` | A member recognized, corrected or marked their own contribution. |
