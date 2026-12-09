# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Accept mentions for some pages only | Implement `Application\Contract\TargetPolicy` and alias it to your service; the bundle's `HostTargetPolicy` accepts every page of `hosts` |
| Show or hold mentions otherwise | Implement `Application\Contract\ApprovalPolicy` and alias it to your service; the bundle's `TrustedSources` shows those of `trusted_sources` |
| Keep the mentions elsewhere | Implement `Domain\Contract\MentionStore` and alias it to your service |
| Receive otherwise than by the route | Call `Receiver::receive()` |
| Verify from a queue | Call `Verifier::verify()` for one mention, or `verifyDue()` |
| Show and moderate | Call `Mentions::shownFor()`, `held()`, `decide()` and `forget()` |
| Send | Call `Sender::send()`, `sendFor()` or `targets()` |

A store keeps one mention by pair of source and target, gives those due and those of a target or a status the oldest
received first, and counts those due. An approval policy is asked only while no moderator has decided.
