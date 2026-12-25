<!-- phil-dev source-sha256=099fd62d1bac436de2daeda6eb4476e0561f1699b05a1e367c36b829162d9f7a -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PhilInboundMailBundle` | Le bundle : sa configuration `phil_inbound_mail` et ses services |
| `Application\InboundMailReceiver` | Le port de chaque entrée : garde, lit, achemine, trie et remet un message à son traitement |
| `Application\ScreeningPolicy` | Les serveurs de confiance, ce que deviennent un message non authentifié et un auteur inconnu, la politique d'analyse |
| `Application\Action` | Accepter, retenir ou rejeter : ce que fait une vérification échouée |
| `Application\Delivery` | Un message remis à son traitement : le message, sa route, s'il est retenu et pourquoi |
| `Application\Contract\InboundMailHandlerInterface` | Ce qu'une route fait de ses messages |
| `Application\Contract\RawMessageSealerInterface` | Scelle les fichiers du magasin de fichiers |
| `Application\Contract\MailboxInterface` | Une boîte lue pour ses messages non lus |
| `Domain\InboundMessage` | Un message reçu, lu |
| `Domain\Attachment` | Une pièce jointe avec son analyse, la décision de la politique d'analyse et les messages transférés par lesquels elle est passée |
| `Domain\ForwardedMessage` | Un message contenu dans un autre : son auteur, son objet, son identifiant et sa date, tels qu'écrits |
| `Domain\ThreadSubject` | Un objet sans ses préfixes de réponse et de transfert, pour trouver probablement un fil |
| `Domain\RawMessage` | Un message tel que reçu : sa clé, ses octets, ses destinataires d'enveloppe et son arrivée |
| `Domain\Kept` | Un message remis au magasin : sa clé, s'il est neuf, et s'il a déjà été traité |
| `Domain\Receipt` | Ce qu'est devenu un message, sous quelle clé, par quelle route, et pourquoi |
| `Domain\Outcome` | Livré, retenu, rejeté, ignoré, sans route ou en double |
| `Domain\Reason` | Pourquoi un message a été retenu, rejeté ou ignoré |
| `Domain\Address` | Une adresse ramenée à la forme minuscule que comparent les routes |
| `Domain\ReplyAddresses` | Des adresses de réponse signées qui portent un fil |
| `Domain\ReplyExtractor` | La réponse sans le message cité ni la signature |
| `Domain\Routing\Route`, `Router`, `RouteMatch` | Les routes déclarées, essayées dans l'ordre, et la route qu'a prise un message |
| `Domain\Authentication\AuthenticationResults` | Lit les `Authentication-Results` des serveurs de confiance |
| `Domain\Authentication\Authentication`, `MethodResult`, `Verdict` | Les résultats lus et leur verdict pour le domaine de l'auteur |
| `Domain\Authentication\PublicSuffixList` | Les suffixes publics, lus du texte de la liste, et le domaine organisationnel |
| `Domain\Contract\RawMessageStoreInterface` | Où les messages bruts sont gardés jusqu'à leur incinération |
| `Domain\Contract\SenderDirectoryInterface` | Les auteurs que connaît l'application |
| `Domain\Event\InboundMailScreened` | Un message a été trié |
| `Domain\Exception\InboundMailExceptionInterface` | Chaque exception que lève le paquet |
| `Domain\Exception\InvalidRoute`, `InvalidReplyAddress`, `InvalidStoredMessage`, `InvalidPublicSuffixList` | Une route, une adresse de réponse, un message gardé ou une liste des suffixes publics qu'on ne peut pas employer |
| `Infrastructure\Filesystem\FilesystemRawMessageStore` | Les messages bruts dans des fichiers, scellés, liés à leur place |
| `Infrastructure\Memory\InMemoryRawMessageStore` | Les messages bruts en mémoire, pour les tests |
| `Infrastructure\KeyManagement\KeyManagementSealer` | Scelle par le chiffrement d'enveloppe du composant KeyManagement de Symfony |
| `Infrastructure\Console\ReceiveCommand` | `phil:inbound-mail:receive`, le tube du serveur de courrier |
| `Infrastructure\Console\IncinerateCommand` | `phil:inbound-mail:incinerate`, le retrait quotidien |
| `Infrastructure\Console\ReplayCommand` | `phil:inbound-mail:replay`, par clé ou les messages jamais traités |
| `Infrastructure\Console\FetchCommand` | `phil:inbound-mail:fetch`, la lecture de la boîte |
| `Infrastructure\Imap\ImapMailbox`, `ImapClient` | Un dossier d'un serveur IMAP sur TLS, sans l'extension IMAP de PHP |
| `Infrastructure\Imap\Exception\ImapFailed` | Le serveur IMAP n'a pas pu être joint ou a répondu hors du protocole |
| `Infrastructure\Webhook\RawMimeRequestParser` | Les envois signés du relais, sur le composant Webhook de Symfony |
| `Infrastructure\Webhook\PostmarkRequestParser` | Le webhook entrant de Postmark, son courriel brut |
| `Infrastructure\Webhook\MailgunRequestParser` | Le transfert du message entier de Mailgun, signé |
| `Infrastructure\Webhook\SesRequestParser` | Amazon SES par SNS, ses signatures vérifiées et ses abonnements confirmés |
| `Infrastructure\Webhook\KeptEvent` | L'événement distant d'un message gardé : sa seule clé |
| `Infrastructure\Webhook\InboundMailConsumer` | Traite par leur clé les messages que les analyseurs ont gardés |
| `Infrastructure\Helpdesk\HelpdeskReplies` | Range le courrier de l'adresse d'un service d'assistance dans les demandes de phil/helpdesk-bundle, une seule fois par `Message-ID` |
| `Infrastructure\Helpdesk\RequesterDirectoryInterface` | Le participant de l'adresse d'un auteur |
| `Infrastructure\Helpdesk\RequestFoundBySubject` | Une réponse a été rangée par son seul objet |

Les espaces de noms sont sous `Phil\InboundMailBundle\`. `Application\Screening` appartient au récepteur et peut
changer dans n'importe quelle version.

## Services

| Service | Classe |
|---|---|
| `Phil\InboundMailBundle\Application\InboundMailReceiver` (public) | `InboundMailReceiver` |
| `Phil\InboundMailBundle\Domain\ReplyAddresses` (public, avec `reply_secret`) | `ReplyAddresses` |
| `Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface` | le magasin de `store.type` |
| `Phil\InboundMailBundle\Infrastructure\Webhook\RawMimeRequestParser`, `PostmarkRequestParser`, `MailgunRequestParser` (avec symfony/webhook) | les analyseurs |
| `Phil\InboundMailBundle\Infrastructure\Webhook\SesRequestParser` (avec `webhook.ses`) | `SesRequestParser` |
| `Phil\InboundMailBundle\Infrastructure\Imap\ImapMailbox` (avec `imap`) | `ImapMailbox`, sur TLS |
| `Phil\InboundMailBundle\Infrastructure\Helpdesk\HelpdeskReplies` (avec `helpdesk`) | `HelpdeskReplies` |
| `phil_inbound_mail.reader` | `Phil\MimeReader\MimeReader`, à `max_bytes` et `max_depth` |
| `phil_inbound_mail.clock` | `Symfony\Component\Clock\NativeClock` |
