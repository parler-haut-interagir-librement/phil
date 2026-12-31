<!-- phil-dev source-sha256=ecf8ac7f0a8c59c450ba9c3e8c8457b60154d8fcb1a88cb6d36c4c84c64310b3 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ActivitypubBundle\PhilActivitypubBundle` | Le bundle : sa configuration `phil_activitypub` et ses services. |
| `Domain\ActorType` | `Person`, `Group`, `Service`, `Application`, `Organization`. |
| `Domain\ActivityType` | Les activités lues et écrites ; un autre type est refusé. |
| `Domain\ValueObject\Address` | Une adresse https : sa valeur normalisée, son hôte, son chemin et sa requête, le document où elle se trouve. |
| `Domain\ValueObject\Handle` | `nom@hôte`, lu depuis `acct:`, `@` ou `!`. |
| `Domain\ValueObject\Actor` | Un acteur du site et son document ; `at()` place ses points d'accès sous son adresse. |
| `Domain\ValueObject\PublicKey` | La clé publique d'un acteur, vérifiée en PEM. |
| `Domain\ValueObject\RemoteActor` | Un acteur d'un autre serveur, lu dans son document ; `deliveryInbox()`. |
| `Domain\ValueObject\Activity` | Une activité envoyée ou reçue ; `fromArray()`, `toJsonLd()`, `objectId()`, `isPublic()`. |
| `Domain\ValueObject\Document` | La lecture d'un document JSON-LD sous sa forme compactée. |
| `Domain\ValueObject\Follower` | Un abonné et ses boîtes de réception. |
| `Domain\Contract\FollowerStore` | Où les abonnés sont gardés. |
| `Domain\Exception\ActivitypubException` | Toutes les exceptions du bundle. |
| `Domain\Exception\InvalidDocument` | Un acteur ou une activité mal formé, ou pas celui qui a été lu. |
| `Domain\Exception\InvalidHandle` | Un texte qui n'est pas `nom@hôte`. |
| `Domain\Exception\SignatureRefused` | Une signature absente, périmée, trop étroite ou fausse. |
| `Domain\Exception\InstanceRefused` | Un serveur avec lequel le site ne fédère pas. |
| `Domain\Exception\RemoteUnreachable` | Un serveur qui n'a pas répondu par un document. |
| `Application\LocalActor` | Un acteur du site et sa clé privée. |
| `Application\Contract\LocalActors` | Les acteurs du site, écrits par l'application. |
| `Application\Contract\RemoteActors` | La lecture des acteurs des autres serveurs. |
| `Application\Contract\DeliveryQueue` | Où les livraisons attendent. |
| `Application\Contract\Transport` | Le POST d'une livraison. |
| `Application\WebFinger` | La réponse WebFinger d'un acteur du site. |
| `Application\InstancePolicy` | Les serveurs bloqués, ou les seuls permis. |
| `Application\InboundRequest` | Une requête à une boîte de réception, telle que la signature la lit. |
| `Application\Inbox` | Reçoit une activité : abonnements traités, le reste diffusé. |
| `Application\InboxOutcome` | `Followed`, `Held`, `Unfollowed`, `Received`, `Ignored`. |
| `Application\Outbox` | Livre aux abonnés, à un seul acteur, et accepte un abonnement. |
| `Application\Event\ActivityReceived` | Une activité remise aux écouteurs de l'application. |
| `Application\Signature\DoubleKnock` | Envoie une requête signée selon la RFC 9421, puis selon l'ancien brouillon quand le serveur la refuse. |
| `Application\Signature\MessageSigner` | Signe une requête selon la RFC 9421. |
| `Application\Signature\MessageSignature` | Les en-têtes `Signature-Input` et `Signature` de la RFC 9421, lus et écrits, et le texte qu'ils couvrent. |
| `Application\Signature\ContentDigest` | Le `Content-Digest` d'un corps (RFC 9530). |
| `Application\Signature\HttpSigner` | Signe une requête selon draft-cavage. |
| `Application\Signature\HttpSignatureVerifier` | Vérifie la signature d'une requête, dans les deux versions, et renvoie son acteur. |
| `Application\Signature\SignatureHeader` | L'en-tête `Signature` de draft-cavage, lu et écrit. |
| `Application\Signature\SigningString` | Le texte que couvre une signature draft-cavage. |
| `Application\Signature\Digest` | Le `Digest` SHA-256 d'un corps. |
| `Application\Delivery\Delivery` | Une activité à livrer à une boîte de réception. |
| `Application\Delivery\Deliverer` | Signe et poste une livraison. |
| `Application\Delivery\CurrentTexts` | Empêche une livraison qui a attendu d'envoyer un texte supprimé ou corrigé depuis, ou dont l'auteur est parti. |
| `Application\Delivery\DeliveryOutcome` | `Delivered`, `Retry`, `Abandoned`, `SignerGone`. |
| `Infrastructure\Http\WebFingerController` | `GET /.well-known/webfinger`. |
| `Infrastructure\Http\ActorController` | `GET /actors/{username}`. |
| `Infrastructure\Http\InboxController` | `POST /actors/{username}/inbox` et `POST /inbox`. |
| `Infrastructure\Http\SafeHttpRemoteActors` | Lit les acteurs par `phil/safe-http`. |
| `Infrastructure\Http\SafeHttpTransport` | Poste les livraisons par `phil/safe-http`. |
| `Infrastructure\Memory\InMemoryFollowerStore` | Les abonnés en mémoire. |
| `Infrastructure\Memory\InMemoryDeliveryQueue` | Les livraisons gardées, pour les tests. |
| `Infrastructure\Delivery\ImmediateDeliveryQueue` | Livre tout de suite, pendant la requête. |
| `Domain\NoteType` | `Note`, `Article`, `Page`. |
| `Domain\ValueObject\Note` | Un texte du site ou d'un autre serveur ; `fromActivity()`, `toJsonLd()`. |
| `Domain\ValueObject\FollowRequest` | Un abonnement qui attend son acteur. |
| `Domain\ValueObject\Following` | Un acteur d'un autre serveur suivi, ou à qui c'est demandé. |
| `Domain\ValueObject\PublishedObject` | Un texte publié, ou son Tombstone. |
| `Domain\ValueObject\ActorKey` | Une paire de clés d'un acteur du site. |
| `Domain\ValueObject\ServerFailure` | Depuis quand un serveur est muet. |
| `Domain\Contract\FollowRequestStore` | Où les abonnements à approuver sont gardés. |
| `Domain\Contract\FollowingStore` | Où les abonnements du site sont gardés. |
| `Domain\Contract\ObjectStore` | Où les textes publiés sont gardés. |
| `Domain\Contract\ActorKeyStore` | Où les clés sont gardées. |
| `Domain\Contract\ServerFailureStore` | Où les serveurs muets sont gardés. |
| `Domain\SignatureVersion` | `Rfc9421` ou `Cavage`. |
| `Domain\Contract\SignatureVersionStore` | Quelle signature chaque serveur a acceptée en dernier. |
| `Domain\Contract\SeenSignatureStore` | Les signatures reçues, pour qu'aucune ne le soit deux fois. |
| `Domain\Exception\ActorNotFound` | Un identifiant qu'aucun serveur ne connaît, ou un acteur que le site n'a pas. |
| `Domain\Exception\UnknownObject` | Un texte pas publié, ou supprimé. |
| `Domain\Exception\UnreadableKey` | Une clé privée que `key_secret` n'ouvre pas. |
| `Application\Contract\PageNotes` | Écrit l'annonce d'une page. |
| `Application\Contract\RemoteWebFinger` | Les réponses WebFinger des autres serveurs. |
| `Application\ActorFinder` | Trouve un acteur d'un autre serveur par son identifiant. |
| `Application\Followers` | Reçoit, accepte et refuse les abonnements. |
| `Application\Follows` | Suit les acteurs des autres serveurs. |
| `Application\Publisher` | Publie, met à jour et supprime les textes des acteurs. |
| `Application\Replies` | Lit les réponses parmi les activités reçues. |
| `Application\GroupRelay` | Annonce ce qui est écrit à un groupe. |
| `Application\Votes` | Envoie les votes, au choix du site. |
| `Application\Departure` | Annonce la fin d'un acteur et efface ses données. |
| `Application\ShareLink` | L'adresse qui partage une page depuis un serveur. |
| `Application\Event\FollowRequested` | Un abonnement attend sa réponse. |
| `Application\Event\RemoteActorGone` | Un acteur d'un autre serveur a disparu. |
| `Application\Event\ReplyReceived` | Une réponse à une adresse du site. |
| `Application\Keys\KeyRing` | Fait, garde et remplace les clés. |
| `Application\Keys\KeyRotation` | Remplace une clé et le dit aux autres serveurs. |
| `Application\Signature\FetchSigner` | Signe la lecture des autres serveurs. |
| `Application\Delivery\ServerWatch` | Laisse les serveurs morts en paix. |
| `Infrastructure\Http\OutboxController` | `GET /actors/{username}/outbox`. |
| `Infrastructure\Http\FollowersController` | `GET /actors/{username}/followers`. |
| `Infrastructure\Http\ObjectController` | `GET /actors/{username}/objects/{key}`. |
| `Infrastructure\Http\ShareController` | `GET` et `POST /share-to-fediverse`. |
| `Infrastructure\DependencyInjection\SharePagePass` | Arrête la construction quand la page de partage est demandée sans ce qui la dessine. |
| `Infrastructure\Http\ActivityResponse` | Un document servi en `application/activity+json`. |
| `Infrastructure\Http\SafeHttpDocuments` | Lit le JSON des autres serveurs, en signant ou non. |
| `Infrastructure\Http\SafeHttpWebFinger` | Demande un acteur aux autres serveurs. |
| `Infrastructure\Http\LocalhostHttp` | Les requêtes vers `localhost`, en débogage seulement. |
| `Infrastructure\Messenger\MessengerDeliveryQueue` | Remet les livraisons à un transport. |
| `Infrastructure\Messenger\DeliverActivity` | Le message d'une livraison. |
| `Infrastructure\Messenger\DeliverActivityHandler` | Le livre, et réessaie plus tard. |
| `Infrastructure\Doctrine\FederationTables` | Les tables du bundle. |
| `Infrastructure\Doctrine\FederationSchemaListener` | Les ajoute au schéma de l'ORM. |
| `Infrastructure\Doctrine\Rows` | L'écriture et la lecture des lignes que les dépôts partagent. |
| `Infrastructure\Doctrine\KeySeal` | Scelle les clés privées. |
| `Infrastructure\Doctrine\DbalFollowerStore` | Les abonnés dans Doctrine DBAL. |
| `Infrastructure\Doctrine\DbalFollowRequestStore` | Les abonnements à approuver dans Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryFollowRequestStore` | Les abonnements à approuver en mémoire. |
| `Infrastructure\Doctrine\DbalFollowingStore` | Les abonnements du site dans Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryFollowingStore` | Les abonnements du site en mémoire. |
| `Infrastructure\Doctrine\DbalObjectStore` | Les textes publiés dans Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryObjectStore` | Les textes publiés en mémoire. |
| `Infrastructure\Doctrine\DbalActorKeyStore` | Les clés dans Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryActorKeyStore` | Les clés en mémoire. |
| `Infrastructure\Doctrine\DbalServerFailureStore` | Les serveurs muets dans Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryServerFailureStore` | Les serveurs muets en mémoire. |
| `Infrastructure\Doctrine\DbalSignatureVersionStore` | La signature qu'accepte chaque serveur dans Doctrine DBAL. |
| `Infrastructure\Memory\InMemorySignatureVersionStore` | La signature qu'accepte chaque serveur en mémoire. |
| `Infrastructure\Doctrine\DbalSeenSignatureStore` | Les signatures déjà vues dans Doctrine DBAL. |
| `Infrastructure\Memory\InMemorySeenSignatureStore` | Les signatures déjà vues en mémoire. |
| `Infrastructure\Publishing\AnnouncePages` | Annonce les pages de `phil/publishing`. |
| `Infrastructure\Publishing\LinkPageNotes` | Annonce une page par sa seule adresse. |
| `Infrastructure\Console\RotateKeyCommand` | `phil:activitypub:rotate-key`. |
