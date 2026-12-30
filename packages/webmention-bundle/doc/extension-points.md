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
| Show and moderate | Call `Mentions::shownFor()`, `threadsFor()`, `held()`, `decide()` and `forget()` |
| React when a mention waits, is shown or is withdrawn | Listen to `Application\Event\MentionHeld`, `MentionShown` or `MentionWithdrawn` |
| Turn the replies of a page into comments | Implement `Infrastructure\Comments\CommentSubjects` and name it in `comments.subjects` |
| Name the authors of those comments | Call `MentionAuthors::name()` from the `AuthorDirectory` of `phil/comments-bundle` |
| Erase the discarded mentions from a queue | Call `Retention::purge()` |
| Find the mentions of a member in the requests of `phil/privacy-bundle` | Implement `Application\Contract\MentionSubjects` and name it in `privacy.subjects` |
| Send | Call `Sender::send()`, `sendFor()` or `targets()` |

A store keeps one mention by pair of source and target, gives them all by identifier a page at a time, gives those of a
target or a status the oldest received first, and those due by their last attempt or their reception, writes each
attempt before its source is read, counts those due, and purges the rejected and gone ones settled before a moment,
never one due again. An approval policy is asked only while no moderator has decided. A `CommentSubjects` answers `null`
for a page whose replies stay mentions.
