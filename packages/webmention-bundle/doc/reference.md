# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\WebmentionBundle\PhilWebmentionBundle` | The bundle: its configuration `phil_webmention` and its services. |
| `Domain\Mention` | A mention received: source, target, status, whether it is due, kind, author, excerpt, dates, the parent it answers, the comment it became; its transitions, `answers()`, `settledAt()`, `toArray()` and `fromArray()`. |
| `Domain\MentionStatus` | Pending, held, approved, refused, rejected, gone; `isShown()`, `isDecided()`, `isDiscarded()`. |
| `Domain\MentionKind` | Mention, reply, like, repost, bookmark; `ofClass()` reads a microformats2 class. |
| `Domain\ValueObject\Author` | The author of a mention: a name of 100 characters at most and a public address. |
| `Domain\ValueObject\CommentLink` | The thread and the comment of `phil/comments-bundle` a shown reply became. |
| `Domain\ValueObject\Text` | Text of another site made safe to keep, cut to a number of characters. |
| `Domain\Contract\MentionStore` | Where the mentions are kept. |
| `Domain\Exception\WebmentionException` | Every exception of the bundle. |
| `Domain\Exception\MentionRefused` | A mention the receiver does not accept, with the reason; `tooMany` for a full queue. |
| `Domain\Exception\InvalidStoredMention` | A stored mention that cannot be read back. |
| `Domain\Exception\UnreadablePage` | A page of another site too costly to read. |
| `Application\Receiver` | The first step of the reception: the request checked, the mention kept due. |
| `Application\Verifier` | The second step: the source read, its link checked, its h-entry read, the mention updated. |
| `Application\Mentions` | The mentions shown beside a page, alone or as threads, those held, a moderator's decision, the erasure of a mention. |
| `Application\MentionThread` | A shown mention and the threads of the replies that answer it. |
| `Application\MentionEvents` | Tells the changes of status that cross a line, through the event dispatcher. |
| `Application\Event\MentionHeld` | A mention starts waiting for a moderator. |
| `Application\Event\MentionShown` | A mention becomes shown. |
| `Application\Event\MentionWithdrawn` | A shown mention stops being shown. |
| `Application\AuthorMentions` | The mentions of a person, by the addresses of their pages: `of()` and `forget()`. |
| `Application\Retention` | Erases the rejected and gone mentions past `retention_days`. |
| `Application\Contract\TargetPolicy` | Which pages accept mentions. |
| `Application\Contract\MentionSubjects` | The addresses of the person a request is about. |
| `Application\AddressSubjects` | Reads the subject of a request as their address. |
| `Application\Contract\ApprovalPolicy` | Whether a verified mention is shown or held. |
| `Application\HostTargetPolicy` | Accepts every page of the hosts given. |
| `Application\TrustedSources` | Shows the mentions of the domains given, or all of them. |
| `Application\Source\SourcePage` | The page of a source: whether it links to the target, and the facts of its h-entry. |
| `Application\Source\EntryFacts` | Kind, author, excerpt, date and parent of an h-entry. |
| `Application\Source\Addresses` | An address of a page resolved by the WHATWG URL Standard and read by `phil/url`. |
| `Application\Sending\EndpointDiscovery` | Finds the endpoint of a target. |
| `Application\Sending\Endpoint` | An endpoint and where it was found. |
| `Application\Sending\DiscoveredBy` | `LinkHeader`, `LinkElement`, `AnchorElement`. |
| `Application\Sending\LinkHeader` | Reads the `rel="webmention"` targets of a `Link` header. |
| `Application\Sending\Sender` | Sends a mention to a target, or to every target of a content. |
| `Application\Sending\SendResult` | What came of a sending to one target. |
| `Application\Sending\SendOutcome` | `Accepted`, `NoEndpoint`, `Refused`, `Failed`. |
| `Infrastructure\Http\ReceiveController` | The endpoint, route `phil_webmention_receive`. |
| `Infrastructure\Http\AdvertiseListener` | Names the endpoint by a `Link` header on the HTML pages of the hosts. |
| `Infrastructure\Console\VerifyCommand` | `phil:webmention:verify`. |
| `Infrastructure\Console\PurgeCommand` | `phil:webmention:purge`. |
| `Infrastructure\Moderation\MentionTarget` | The mentions as the target `webmention` of `phil/moderation-bundle`. |
| `Infrastructure\Moderation\QueueHeldMention` | Files each held mention in the queue of `phil/moderation-bundle`. |
| `Infrastructure\Comments\CommentSubjects` | The application's resource of a page, for `phil/comments-bundle`. |
| `Infrastructure\Comments\RepliesAsComments` | Copies each shown reply into `phil/comments-bundle`, moves it under its parent, deletes it when withdrawn. |
| `Infrastructure\Comments\MentionAuthors` | The names of the `webmention:<id>` authors of those comments. |
| `Infrastructure\Privacy\WebmentionPrivacy` | The export and the erasure of a person's mentions, for `phil/privacy-bundle`. |
| `Infrastructure\Doctrine\DbalMentionStore` | The mentions in one table, through Doctrine DBAL. |
| `Infrastructure\Doctrine\MentionTables` | The table `phil_webmention_mentions`. |
| `Infrastructure\Doctrine\MentionSchemaListener` | Adds the table to the schema the ORM generates. |
| `Infrastructure\Memory\InMemoryMentionStore` | The mentions in memory, for tests. |

| Service | Role |
|---|---|
| `phil_webmention.http_client` | The `SafeHttpClient` of the reads and the posts, with the limits of the configuration. |
| `phil_webmention.limits` | Its `Limits`. |
