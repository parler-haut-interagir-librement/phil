<!-- phil-dev source-sha256=a85cb2681dc81b406f6d7a0fbd610b95538315b295e1abc81094dc3f24bba06b -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\WebmentionBundle\PhilWebmentionBundle` | Le bundle : sa configuration `phil_webmention` et ses services. |
| `Domain\Mention` | Une mention reçue : source, cible, statut, si elle est due, genre, auteur, extrait, dates, le parent auquel elle répond, le commentaire qu'elle est devenue ; ses transitions, `answers()`, `settledAt()`, `toArray()` et `fromArray()`. |
| `Domain\MentionStatus` | En attente, retenue, approuvée, refusée, rejetée, disparue ; `isShown()`, `isDecided()`, `isDiscarded()`. |
| `Domain\MentionKind` | Mention, réponse, mention j'aime, partage, signet ; `ofClass()` lit une classe microformats2. |
| `Domain\ValueObject\Author` | L'auteur d'une mention : un nom de 100 caractères au plus et une adresse publique. |
| `Domain\ValueObject\CommentLink` | Le fil et le commentaire de `phil/comments-bundle` qu'une réponse montrée est devenue. |
| `Domain\ValueObject\Text` | Du texte d'un autre site rendu sûr à garder, coupé à un nombre de caractères. |
| `Domain\Contract\MentionStore` | Où les mentions sont gardées. |
| `Domain\Exception\WebmentionException` | Toute exception du bundle. |
| `Domain\Exception\MentionRefused` | Une mention que le récepteur n'accepte pas, avec la raison ; `tooMany` pour une file pleine. |
| `Domain\Exception\InvalidStoredMention` | Une mention gardée qui ne peut pas être relue. |
| `Domain\Exception\UnreadablePage` | Une page d'un autre site trop coûteuse à lire. |
| `Application\Receiver` | Le premier temps de la réception : la requête vérifiée, la mention gardée due. |
| `Application\Verifier` | Le second temps : la source lue, son lien vérifié, son h-entry lu, la mention mise à jour. |
| `Application\Mentions` | Les mentions montrées à côté d'une page, seules ou en fils, celles retenues, la décision d'un modérateur, l'effacement d'une mention. |
| `Application\MentionThread` | Une mention montrée et les fils des réponses qui lui répondent. |
| `Application\MentionEvents` | Annonce les changements de statut qui franchissent une ligne, par le répartiteur d'événements. |
| `Application\Event\MentionHeld` | Une mention commence à attendre un modérateur. |
| `Application\Event\MentionShown` | Une mention devient montrée. |
| `Application\Event\MentionWithdrawn` | Une mention montrée cesse de l'être. |
| `Application\AuthorMentions` | Les mentions d'une personne, par les adresses de ses pages : `of()` et `forget()`. |
| `Application\Retention` | Efface les mentions rejetées et disparues au-delà de `retention_days`. |
| `Application\Contract\TargetPolicy` | Quelles pages acceptent des mentions. |
| `Application\Contract\MentionSubjects` | Les adresses de la personne qu'une demande concerne. |
| `Application\AddressSubjects` | Lit le sujet d'une demande comme son adresse. |
| `Application\Contract\ApprovalPolicy` | Si une mention vérifiée est montrée ou retenue. |
| `Application\HostTargetPolicy` | Accepte toute page des hôtes donnés. |
| `Application\TrustedSources` | Montre les mentions des domaines donnés, ou toutes. |
| `Application\Source\SourcePage` | La page d'une source : si elle lie la cible, et les faits de son h-entry. |
| `Application\Source\EntryFacts` | Genre, auteur, extrait, date et parent d'un h-entry. |
| `Application\Source\Addresses` | Une adresse d'une page résolue selon le WHATWG URL Standard et lue par `phil/url`. |
| `Application\Sending\EndpointDiscovery` | Trouve le point de réception d'une cible. |
| `Application\Sending\Endpoint` | Un point de réception et l'endroit où il a été trouvé. |
| `Application\Sending\DiscoveredBy` | `LinkHeader`, `LinkElement`, `AnchorElement`. |
| `Application\Sending\LinkHeader` | Lit les cibles `rel="webmention"` d'un en-tête `Link`. |
| `Application\Sending\Sender` | Envoie une mention à une cible, ou à chaque cible d'un contenu. |
| `Application\Sending\SendResult` | Ce qu'a donné un envoi à une cible. |
| `Application\Sending\SendOutcome` | `Accepted`, `NoEndpoint`, `Refused`, `Failed`. |
| `Infrastructure\Http\ReceiveController` | Le point de réception, route `phil_webmention_receive`. |
| `Infrastructure\Http\AdvertiseListener` | Nomme le point de réception par un en-tête `Link` sur les pages HTML des hôtes. |
| `Infrastructure\Console\VerifyCommand` | `phil:webmention:verify`. |
| `Infrastructure\Console\PurgeCommand` | `phil:webmention:purge`. |
| `Infrastructure\Moderation\MentionTarget` | Les mentions comme cible `webmention` de `phil/moderation-bundle`. |
| `Infrastructure\Moderation\QueueHeldMention` | Dépose chaque mention retenue dans la file de `phil/moderation-bundle`. |
| `Infrastructure\Comments\CommentSubjects` | La ressource d'une page selon l'application, pour `phil/comments-bundle`. |
| `Infrastructure\Comments\RepliesAsComments` | Copie chaque réponse montrée dans `phil/comments-bundle`, la déplace sous son parent, la supprime quand elle est retirée. |
| `Infrastructure\Comments\MentionAuthors` | Les noms des auteurs `webmention:<id>` de ces commentaires. |
| `Infrastructure\Privacy\WebmentionPrivacy` | L'export et l'effacement des mentions d'une personne, pour `phil/privacy-bundle`. |
| `Infrastructure\Doctrine\DbalMentionStore` | Les mentions dans une table, par Doctrine DBAL. |
| `Infrastructure\Doctrine\MentionTables` | La table `phil_webmention_mentions`. |
| `Infrastructure\Doctrine\MentionSchemaListener` | Ajoute la table au schéma que génère l'ORM. |
| `Infrastructure\Memory\InMemoryMentionStore` | Les mentions en mémoire, pour les tests. |

| Service | Rôle |
|---|---|
| `phil_webmention.http_client` | Le `SafeHttpClient` des lectures et des envois, avec les limites de la configuration. |
| `phil_webmention.limits` | Ses `Limits`. |
