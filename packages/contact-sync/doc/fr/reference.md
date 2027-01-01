<!-- phil-dev source-sha256=9c6b6c06b8768cc235cd7d5ccd21e27e57a9e5a3f43e745da9c5a3f1eebd6b4e -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `AddressBook` | L'adresse d'un carnet sur un serveur CardDAV et ses identifiants ; vérifie les chemins que donne le serveur. |
| `Credentials` | HTTP Basic avec un mot de passe d'application, ou un jeton porteur ; le secret ne se montre jamais. |
| `CardDavClient` | Le client : `pull()`, `changes()`, `cards()`, `save()` et `delete()`. |
| `SyncToken` | La marque du dernier état du carnet selon le serveur, redonnée pour ne demander que ce qui a changé. |
| `ChangePage` | Une réponse à un rapport de synchronisation : chemins changés avec leurs étiquettes d'entité, chemins retirés, le prochain jeton, tronquée ou non. |
| `Pull` | Les changements depuis un jeton : les fiches lues en entier, les chemins retirés, le prochain jeton, complet ou non. |
| `RemoteCard` | Une fiche telle que la garde le serveur : son chemin, son étiquette d'entité et sa vCard. |
| `SaveOutcome` | Ce qu'il est advenu d'une fiche écrite : `Saved` ou `Conflict`. |
| `Saved` | La fiche est écrite ; sa nouvelle étiquette d'entité, quand le serveur en a donné une forte. |
| `Conflict` | Rien n'est écrit : la vCard de l'application et la version du serveur, pour revue. |
| `DeleteOutcome` | Ce qu'il est advenu d'une fiche supprimée : `Deleted`, `AlreadyGone` ou `Conflict`. |
| `VCardReader` | Lit une vCard en fiche, en gardant les lignes que la fiche ne reprend pas. |
| `VCardReading` | Une vCard lue : la fiche, les lignes gardées, les notices et les groupes des lignes ; réécrit la fiche avec ses lignes gardées. |
| `Exception\ContactSyncException` | Ce qu'implémente chaque exception du paquet. |
| `Exception\CardDavError` | Le serveur n'est pas joint, refuse, ou répond par ce qui ne se lit pas ; nomme l'opération et le statut. |
| `Exception\InvalidSyncToken` | Le serveur ne connaît plus le jeton : tirez de nouveau sans jeton. |
| `Exception\WeakEntityTag` | Une fiche ne s'écrit ni ne s'efface sur une étiquette d'entité faible : rien n'a été envoyé. |
| `Exception\UnreadableVCard` | Une vCard qui ne se lit pas. |

`Multistatus` est interne : la lecture des réponses du serveur par le client.
