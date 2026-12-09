# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\WebmentionBundle\PhilWebmentionBundle` | The bundle: its configuration `phil_webmention` and its services. |
| `Domain\Mention` | A mention received: source, target, status, whether it is due, kind, author, excerpt, dates; its transitions, `toArray()` and `fromArray()`. |
| `Domain\MentionStatus` | Pending, held, approved, refused, rejected, gone; `isShown()`, `isDecided()`. |
| `Domain\MentionKind` | Mention, reply, like, repost, bookmark; `ofClass()` reads a microformats2 class. |
| `Domain\ValueObject\Author` | The author of a mention: a name of 100 characters at most and a public address. |
| `Domain\ValueObject\Text` | Text of another site made safe to keep, cut to a number of characters. |
| `Domain\Contract\MentionStore` | Where the mentions are kept. |
| `Domain\Exception\WebmentionException` | Every exception of the bundle. |
| `Domain\Exception\MentionRefused` | A mention the receiver does not accept, with the reason; `tooMany` for a full queue. |
| `Domain\Exception\InvalidStoredMention` | A stored mention that cannot be read back. |
| `Application\Receiver` | The first step of the reception: the request checked, the mention kept due. |
| `Application\Verifier` | The second step: the source read, its link checked, its h-entry read, the mention updated. |
| `Application\Mentions` | The mentions shown beside a page, those held, a moderator's decision, the erasure of a mention. |
| `Application\Contract\TargetPolicy` | Which pages accept mentions. |
| `Application\Contract\ApprovalPolicy` | Whether a verified mention is shown or held. |
| `Application\HostTargetPolicy` | Accepts every page of the hosts given. |
| `Application\TrustedSources` | Shows the mentions of the domains given, or all of them. |
| `Application\Source\SourcePage` | The page of a source: whether it links to the target, and the facts of its h-entry. |
| `Application\Source\EntryFacts` | Kind, author, excerpt and date of an h-entry. |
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
| `Infrastructure\Doctrine\DbalMentionStore` | The mentions in one table, through Doctrine DBAL. |
| `Infrastructure\Doctrine\MentionTables` | The table `phil_webmention_mentions`. |
| `Infrastructure\Doctrine\MentionSchemaListener` | Adds the table to the schema the ORM generates. |
| `Infrastructure\Memory\InMemoryMentionStore` | The mentions in memory, for tests. |

| Service | Role |
|---|---|
| `phil_webmention.http_client` | The `SafeHttpClient` of the reads and the posts, with the limits of the configuration. |
| `phil_webmention.limits` | Its `Limits`. |
