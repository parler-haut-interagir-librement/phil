<!-- phil-dev source-sha256=1134e74cdba6aca9105d25873731083be7ab58e8778e2acf127d727f5342bb97 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

## Écrits par l'application

| Interface | Ce qu'elle fait | Nommée par |
|---|---|---|
| `Application\Contract\InboundMailHandlerInterface` | Crée le contenu d'un message : un billet, un commentaire, une réponse dans un fil, retenu ou non | `routes[].handler` |
| `Domain\Contract\SenderDirectoryInterface` | Dit si un auteur authentifié est connu, pour la route qu'a prise le message | `sender_directory` |
| `Infrastructure\Helpdesk\RequesterDirectoryInterface` | Donne le participant de l'adresse d'un auteur, pour `HelpdeskReplies` | `helpdesk.requesters` |

## Remplacés par l'application

| Interface | Par défaut | La remplacer pour |
|---|---|---|
| `Domain\Contract\RawMessageStoreInterface` | `FilesystemRawMessageStore` | Garder les messages bruts dans une base de données ou un magasin d'objets : `store.type: service` et `store.service` |
| `Application\Contract\RawMessageSealerInterface` | `KeyManagementSealer` | Sceller autrement les fichiers du magasin de fichiers : faites un alias de l'interface |
| `Phil\UploadScan\Contract\Scanner` | aucun | Analyser les pièces jointes : `scanner` nomme le service, comme celui de phil/upload-scan-bundle |
| `Application\Contract\MailboxInterface` | `ImapMailbox` | Lire une autre sorte de boîte pour `phil:inbound-mail:fetch` : faites un alias de l'interface |

Un magasin garde un message par clé — `add()` répond faux quand un message de la clé s'y trouve — et retire dans
`incinerate()` les messages reçus avant un moment. Il note un message traité dans `markProcessed()`, répond à
`isProcessed()`, et liste dans `unprocessed()` les messages reçus avant un moment et jamais traités ; les tests des deux
magasins du bundle montrent le contrat.

## Une autre entrée

Une entrée lit un message brut et ses destinataires d'enveloppe, puis appelle `InboundMailReceiver::receive()`, ou
`keep()` quand elle répond aussitôt à son expéditeur et laisse `process($key)` à un worker. Un analyseur du webhook
propre à un fournisseur est un analyseur de requête du composant Webhook de Symfony qui fait de même.

## Événements

| Événement | Quand |
|---|---|
| `Domain\Event\InboundMailScreened` | Un message a été traité ou trouvé en double : sa clé, son issue, sa route et ses raisons |
| `Infrastructure\Helpdesk\RequestFoundBySubject` | `HelpdeskReplies` a rangé une réponse par son seul objet : sa clé et la conversation de la demande, pour qu'un agent vérifie |

## Garanties

- `InboundMailReceiver` ne garde aucun état entre deux appels : une instance sert chaque requête et chaque worker.
- Un message rejeté n'atteint jamais un traitement ; un message retenu dit toujours pourquoi.
- Les événements et les événements distants ne portent ni adresse ni contenu.
