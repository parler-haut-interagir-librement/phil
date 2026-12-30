# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ActivitypubBundle\PhilActivitypubBundle` | The bundle: its configuration `phil_activitypub` and its services. |
| `Domain\ActorType` | `Person`, `Group`, `Service`, `Application`, `Organization`. |
| `Domain\ActivityType` | The activities read and written; another type is refused. |
| `Domain\ValueObject\Address` | An https address: its normalised value, its host, its path and query, the document it is in. |
| `Domain\ValueObject\Handle` | `name@host`, read from `acct:`, `@` or `!`. |
| `Domain\ValueObject\Actor` | An actor of the site and its document; `at()` lays its endpoints under its address. |
| `Domain\ValueObject\PublicKey` | The public key of an actor, checked as PEM. |
| `Domain\ValueObject\RemoteActor` | An actor of another server, read from its document; `deliveryInbox()`. |
| `Domain\ValueObject\Activity` | An activity sent or received; `fromArray()`, `toJsonLd()`, `objectId()`, `isPublic()`. |
| `Domain\ValueObject\Document` | The reading of a JSON-LD document in its compacted form. |
| `Domain\ValueObject\Follower` | A follower and its inboxes. |
| `Domain\Contract\FollowerStore` | Where the followers are kept. |
| `Domain\Exception\ActivitypubException` | Every exception of the bundle. |
| `Domain\Exception\InvalidDocument` | An actor or an activity malformed, or not the one read. |
| `Domain\Exception\InvalidHandle` | A text that is not `name@host`. |
| `Domain\Exception\SignatureRefused` | A signature missing, stale, too narrow or false. |
| `Domain\Exception\InstanceRefused` | A server the site does not federate with. |
| `Domain\Exception\RemoteUnreachable` | A server that did not answer with a document. |
| `Application\LocalActor` | An actor of the site and its private key. |
| `Application\Contract\LocalActors` | The actors of the site, written by the application. |
| `Application\Contract\RemoteActors` | The reading of the actors of other servers. |
| `Application\Contract\DeliveryQueue` | Where the deliveries wait. |
| `Application\Contract\Transport` | The POST of a delivery. |
| `Application\WebFinger` | The WebFinger answer of an actor of the site. |
| `Application\InstancePolicy` | The servers blocked, or the only ones allowed. |
| `Application\InboundRequest` | A request to an inbox, as the signature reads it. |
| `Application\Inbox` | Receives an activity: follows handled, the rest dispatched. |
| `Application\InboxOutcome` | `Followed`, `Held`, `Unfollowed`, `Received`, `Ignored`. |
| `Application\Outbox` | Delivers to the followers, to one actor, and accepts a follow. |
| `Application\Event\ActivityReceived` | An activity handed to the application's listeners. |
| `Application\Signature\DoubleKnock` | Sends a request signed by RFC 9421, then by the older draft when the server refuses it. |
| `Application\Signature\MessageSigner` | Signs a request by RFC 9421. |
| `Application\Signature\MessageSignature` | The `Signature-Input` and `Signature` headers of RFC 9421, read and written, and the text they cover. |
| `Application\Signature\ContentDigest` | The `Content-Digest` of a body (RFC 9530). |
| `Application\Signature\HttpSigner` | Signs a request by draft-cavage. |
| `Application\Signature\HttpSignatureVerifier` | Checks the signature of a request, in either version, and returns its actor. |
| `Application\Signature\SignatureHeader` | The `Signature` header of draft-cavage, read and written. |
| `Application\Signature\SigningString` | The text a draft-cavage signature covers. |
| `Application\Signature\Digest` | The SHA-256 `Digest` of a body. |
| `Application\Delivery\Delivery` | An activity to deliver to one inbox. |
| `Application\Delivery\Deliverer` | Signs and posts a delivery. |
| `Application\Delivery\CurrentTexts` | Keeps a delivery that waited from sending a text deleted or corrected since, or whose author left. |
| `Application\Delivery\DeliveryOutcome` | `Delivered`, `Retry`, `Abandoned`, `SignerGone`. |
| `Infrastructure\Http\WebFingerController` | `GET /.well-known/webfinger`. |
| `Infrastructure\Http\ActorController` | `GET /actors/{username}`. |
| `Infrastructure\Http\InboxController` | `POST /actors/{username}/inbox` and `POST /inbox`. |
| `Infrastructure\Http\SafeHttpRemoteActors` | Reads the actors through `phil/safe-http`. |
| `Infrastructure\Http\SafeHttpTransport` | Posts the deliveries through `phil/safe-http`. |
| `Infrastructure\Memory\InMemoryFollowerStore` | The followers in memory. |
| `Infrastructure\Memory\InMemoryDeliveryQueue` | The deliveries kept, for tests. |
| `Infrastructure\Delivery\ImmediateDeliveryQueue` | Delivers at once, within the request. |
| `Domain\NoteType` | `Note`, `Article`, `Page`. |
| `Domain\ValueObject\Note` | A text of the site or of another server; `fromActivity()`, `toJsonLd()`. |
| `Domain\ValueObject\FollowRequest` | A follow that waits for its actor. |
| `Domain\ValueObject\Following` | An actor of another server followed, or asked. |
| `Domain\ValueObject\PublishedObject` | A text published, or its Tombstone. |
| `Domain\ValueObject\ActorKey` | A pair of keys of an actor of the site. |
| `Domain\ValueObject\ServerFailure` | Since when a server is silent. |
| `Domain\Contract\FollowRequestStore` | Where the follows to approve are kept. |
| `Domain\Contract\FollowingStore` | Where the follows of the site are kept. |
| `Domain\Contract\ObjectStore` | Where the texts published are kept. |
| `Domain\Contract\ActorKeyStore` | Where the keys are kept. |
| `Domain\Contract\ServerFailureStore` | Where the silent servers are kept. |
| `Domain\SignatureVersion` | `Rfc9421` or `Cavage`. |
| `Domain\Contract\SignatureVersionStore` | Which signature each server accepted last. |
| `Domain\Contract\SeenSignatureStore` | The signatures received, so that none is received twice. |
| `Domain\Exception\ActorNotFound` | A handle no server knows, or an actor the site does not have. |
| `Domain\Exception\UnknownObject` | A text not published, or deleted. |
| `Domain\Exception\UnreadableKey` | A private key that `key_secret` does not open. |
| `Application\Contract\PageNotes` | Writes the announcement of a page. |
| `Application\Contract\RemoteWebFinger` | The WebFinger answers of other servers. |
| `Application\ActorFinder` | Finds an actor of another server by its handle. |
| `Application\Followers` | Receives, accepts and rejects the follows. |
| `Application\Follows` | Follows the actors of other servers. |
| `Application\Publisher` | Publishes, updates and deletes the texts of the actors. |
| `Application\Replies` | Reads the replies among the activities received. |
| `Application\GroupRelay` | Announces what is written to a group. |
| `Application\Votes` | Sends the votes, at the site's choice. |
| `Application\Departure` | Announces the end of an actor and erases its data. |
| `Application\ShareLink` | The address that shares a page from a server. |
| `Application\Event\FollowRequested` | A follow waits for its answer. |
| `Application\Event\RemoteActorGone` | An actor of another server is gone. |
| `Application\Event\ReplyReceived` | A reply to an address of the site. |
| `Application\Keys\KeyRing` | Makes, keeps and replaces the keys. |
| `Application\Keys\KeyRotation` | Replaces a key and tells the other servers. |
| `Application\Signature\FetchSigner` | Signs the reading of other servers. |
| `Application\Delivery\ServerWatch` | Leaves the dead servers alone. |
| `Infrastructure\Http\OutboxController` | `GET /actors/{username}/outbox`. |
| `Infrastructure\Http\FollowersController` | `GET /actors/{username}/followers`. |
| `Infrastructure\Http\ObjectController` | `GET /actors/{username}/objects/{key}`. |
| `Infrastructure\Http\ShareController` | `GET` and `POST /share-to-fediverse`. |
| `Infrastructure\DependencyInjection\SharePagePass` | Stops the build when the share page is asked for without what draws it. |
| `Infrastructure\Http\ActivityResponse` | A document served as `application/activity+json`. |
| `Infrastructure\Http\SafeHttpDocuments` | Reads the JSON of other servers, signed or not. |
| `Infrastructure\Http\SafeHttpWebFinger` | Asks other servers for an actor. |
| `Infrastructure\Http\LocalhostHttp` | The requests to `localhost`, in debug only. |
| `Infrastructure\Messenger\MessengerDeliveryQueue` | Hands the deliveries to a transport. |
| `Infrastructure\Messenger\DeliverActivity` | The message of one delivery. |
| `Infrastructure\Messenger\DeliverActivityHandler` | Delivers it, and tries again later. |
| `Infrastructure\Doctrine\FederationTables` | The tables of the bundle. |
| `Infrastructure\Doctrine\FederationSchemaListener` | Adds them to the schema of the ORM. |
| `Infrastructure\Doctrine\Rows` | The writing and reading of rows the stores share. |
| `Infrastructure\Doctrine\KeySeal` | Seals the private keys. |
| `Infrastructure\Doctrine\DbalFollowerStore` | The followers in Doctrine DBAL. |
| `Infrastructure\Doctrine\DbalFollowRequestStore` | The follows to approve in Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryFollowRequestStore` | The follows to approve in memory. |
| `Infrastructure\Doctrine\DbalFollowingStore` | The follows of the site in Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryFollowingStore` | The follows of the site in memory. |
| `Infrastructure\Doctrine\DbalObjectStore` | The texts published in Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryObjectStore` | The texts published in memory. |
| `Infrastructure\Doctrine\DbalActorKeyStore` | The keys in Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryActorKeyStore` | The keys in memory. |
| `Infrastructure\Doctrine\DbalServerFailureStore` | The silent servers in Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryServerFailureStore` | The silent servers in memory. |
| `Infrastructure\Doctrine\DbalSignatureVersionStore` | The signature each server accepts in Doctrine DBAL. |
| `Infrastructure\Memory\InMemorySignatureVersionStore` | The signature each server accepts in memory. |
| `Infrastructure\Doctrine\DbalSeenSignatureStore` | The signatures seen in Doctrine DBAL. |
| `Infrastructure\Memory\InMemorySeenSignatureStore` | The signatures seen in memory. |
| `Infrastructure\Publishing\AnnouncePages` | Announces the pages of `phil/publishing`. |
| `Infrastructure\Publishing\LinkPageNotes` | Announces a page by its address alone. |
| `Infrastructure\Console\RotateKeyCommand` | `phil:activitypub:rotate-key`. |
