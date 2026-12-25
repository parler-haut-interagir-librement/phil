# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PhilInboundMailBundle` | The bundle: its configuration `phil_inbound_mail` and its services |
| `Application\InboundMailReceiver` | The port of every input: keeps, reads, routes, screens and hands a message to its handler |
| `Application\ScreeningPolicy` | The trusted servers, what becomes of an unauthenticated message and of an unknown author, the scan policy |
| `Application\Action` | Accept, hold or reject: what a failed check does |
| `Application\Delivery` | A message handed to its handler: the message, its route, whether it is held and why |
| `Application\Contract\InboundMailHandlerInterface` | What a route does with its messages |
| `Application\Contract\RawMessageSealerInterface` | Seals the files of the filesystem store |
| `Application\Contract\MailboxInterface` | A mailbox read for its unread messages |
| `Domain\InboundMessage` | A received message, read |
| `Domain\Attachment` | An attachment with its scan, the decision of the scan policy and the forwarded messages it came through |
| `Domain\ForwardedMessage` | A message held in another: its author, subject, identifier and date, as written |
| `Domain\ThreadSubject` | A subject without its reply and forward prefixes, to find a thread probably |
| `Domain\RawMessage` | A message as received: its key, octets, envelope recipients and arrival |
| `Domain\Kept` | A message handed to the store: its key, whether it is new, and whether it was processed already |
| `Domain\Receipt` | What became of a message, under which key, by which route, and why |
| `Domain\Outcome` | Delivered, held, rejected, ignored, unrouted or duplicate |
| `Domain\Reason` | Why a message was held, rejected or ignored |
| `Domain\Address` | An address reduced to the lowercase form routes compare |
| `Domain\ReplyAddresses` | Signed reply addresses that carry a thread |
| `Domain\ReplyExtractor` | The reply without the quoted message or the signature |
| `Domain\Routing\Route`, `Router`, `RouteMatch` | The declared routes, tried in order, and the route a message took |
| `Domain\Authentication\AuthenticationResults` | Reads the `Authentication-Results` of the trusted servers |
| `Domain\Authentication\Authentication`, `MethodResult`, `Verdict` | The results read and their verdict for the author's domain |
| `Domain\Authentication\PublicSuffixList` | The public suffixes, read from the list's text, and the organizational domain |
| `Domain\Contract\RawMessageStoreInterface` | Where raw messages are kept until they are incinerated |
| `Domain\Contract\SenderDirectoryInterface` | The authors the application knows |
| `Domain\Event\InboundMailScreened` | A message was screened |
| `Domain\Exception\InboundMailExceptionInterface` | Every exception the package throws |
| `Domain\Exception\InvalidRoute`, `InvalidReplyAddress`, `InvalidStoredMessage`, `InvalidPublicSuffixList` | A route, a reply address, a stored message or a public suffix list that cannot be used |
| `Infrastructure\Filesystem\FilesystemRawMessageStore` | Raw messages in files, sealed, linked into place |
| `Infrastructure\Memory\InMemoryRawMessageStore` | Raw messages in memory, for tests |
| `Infrastructure\KeyManagement\KeyManagementSealer` | Seals by the envelope encryption of Symfony's KeyManagement component |
| `Infrastructure\Console\ReceiveCommand` | `phil:inbound-mail:receive`, the mail server's pipe |
| `Infrastructure\Console\IncinerateCommand` | `phil:inbound-mail:incinerate`, the daily removal |
| `Infrastructure\Console\ReplayCommand` | `phil:inbound-mail:replay`, by key or the messages never processed |
| `Infrastructure\Console\FetchCommand` | `phil:inbound-mail:fetch`, the reading of the mailbox |
| `Infrastructure\Imap\ImapMailbox`, `ImapClient` | A folder of an IMAP server over TLS, without PHP's IMAP extension |
| `Infrastructure\Imap\Exception\ImapFailed` | The IMAP server could not be reached or answered outside the protocol |
| `Infrastructure\Webhook\RawMimeRequestParser` | The relay's signed posts, on Symfony's Webhook component |
| `Infrastructure\Webhook\PostmarkRequestParser` | Postmark's inbound webhook, its raw email |
| `Infrastructure\Webhook\MailgunRequestParser` | Mailgun's forward of the whole message, signed |
| `Infrastructure\Webhook\SesRequestParser` | Amazon SES through SNS, its signatures checked and its subscriptions confirmed |
| `Infrastructure\Webhook\KeptEvent` | The remote event of a kept message: its key alone |
| `Infrastructure\Webhook\InboundMailConsumer` | Processes the messages the parsers kept, by their key |
| `Infrastructure\Helpdesk\HelpdeskReplies` | Files the mail of a help desk address into the requests of phil/helpdesk-bundle, once by `Message-ID` |
| `Infrastructure\Helpdesk\RequesterDirectoryInterface` | The participant of an author's address |
| `Infrastructure\Helpdesk\RequestFoundBySubject` | A reply was filed by its subject alone |

The namespaces are under `Phil\InboundMailBundle\`. `Application\Screening` is the receiver's own and may change in any
version.

## Services

| Service | Class |
|---|---|
| `Phil\InboundMailBundle\Application\InboundMailReceiver` (public) | `InboundMailReceiver` |
| `Phil\InboundMailBundle\Domain\ReplyAddresses` (public, with `reply_secret`) | `ReplyAddresses` |
| `Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface` | the store of `store.type` |
| `Phil\InboundMailBundle\Infrastructure\Webhook\RawMimeRequestParser`, `PostmarkRequestParser`, `MailgunRequestParser` (with symfony/webhook) | the parsers |
| `Phil\InboundMailBundle\Infrastructure\Webhook\SesRequestParser` (with `webhook.ses`) | `SesRequestParser` |
| `Phil\InboundMailBundle\Infrastructure\Imap\ImapMailbox` (with `imap`) | `ImapMailbox`, over TLS |
| `Phil\InboundMailBundle\Infrastructure\Helpdesk\HelpdeskReplies` (with `helpdesk`) | `HelpdeskReplies` |
| `phil_inbound_mail.reader` | `Phil\MimeReader\MimeReader`, at `max_bytes` and `max_depth` |
| `phil_inbound_mail.clock` | `Symfony\Component\Clock\NativeClock` |
