<!-- phil-dev source-sha256=6285390fc984c24a45efae0ecac80323ee7eccad26728c5802622803e6573701 -->
# Clavardages

Un clavardage est une conversation de `phil/conversation-bundle`, ouverte par un visiteur seul avec `startOpen()`, et la
fiche que la bibliothèque garde à côté. L'identifiant du clavardage est celui de la conversation, un UUID.

## Ce que contient un clavardage

| Champ | Ce que c'est |
|---|---|
| `id` | L'identifiant de la conversation, et du clavardage. |
| `visitor` | Le participant qu'est le visiteur : `visitor-` suivi d'un ULID, créé pour ce clavardage. |
| `tokenHash` | L'empreinte SHA-256 du jeton du visiteur ; le jeton lui-même n'est jamais gardé. |
| `visitorName` | Le nom que le visiteur a donné, nettoyé, ou null. |
| `status` | `waiting`, `offline`, `active` ou `closed`. |
| `agent` | L'agent qui tient le clavardage, ou qui l'a tenu en dernier ; null tant que personne ne l'a pris. |
| `startedAt`, `lastActivityAt`, `closedAt` | Quand il s'est ouvert, quand quelqu'un y a écrit ou l'a pris pour la dernière fois, quand il s'est fermé. |
| `transcriptsSent` | Combien de fois la transcription est partie par courriel. |
| `version` | Un de plus à chaque changement ; un magasin ne garde un changement que sur la version d'où il part. |

Les messages ne sont pas dans le clavardage : ils sont dans la conversation, scellés au repos, et se lisent par
`visitorThread()` ou par le `ConversationReader` du bundle.

## Statuts

| Statut | Atteint par | Ensuite |
|---|---|---|
| `waiting` | `start()` quand un agent peut répondre | Dans la file ; le visiteur écrit ; un agent le prend. |
| `offline` | `start()` quand personne ne répond | Relayé une fois, dans la file ; le visiteur écrit ; un agent le prend. |
| `active` | `take()` ou `transfer()` | Son agent et le visiteur écrivent ; son agent le transfère ou le ferme. |
| `closed` | `visitorClose()`, `close()` ou `closeIdle()` | Personne n'écrit ; le visiteur le lit et demande la transcription, jusqu'à ce que `purge()` le retire. |

## Le visiteur et le jeton

`start()` rend un `VisitorPass` : l'identifiant du clavardage, le participant du visiteur, et un jeton de 64 caractères
hexadécimaux tiré de `random_bytes()`. L'application garde le laissez-passer dans la session du visiteur, ou dans un
témoin qui lui est propre, marqué `HttpOnly`, `Secure` et `SameSite=Lax`, jamais dans une adresse. Chaque appel du
visiteur prend l'identifiant du clavardage et le jeton : un mauvais jeton se lit comme aucun clavardage, `ChatNotFound`,
comparé en temps constant. Un vidage du laissez-passer montre `***` à la place du jeton.

Le nom est facultatif et seulement montré aux agents : ses caractères de contrôle et de mise en forme sont retirés, ses
espaces ramenées à une seule et rognées ; une fois nettoyé, il contient au plus 80 caractères, sinon `InvalidVisitor`.
Un nom laissé vide n'est pas un nom. On ne demande jamais d'adresse courriel au visiteur pour clavarder.

## Les agents

Qui est agent, c'est à l'application d'en décider : les méthodes de l'équipe — `queue()`, `chat()`, `activeOf()`,
`take()`, `agentSay()`, `transfer()`, `close()` — prennent l'identifiant de l'agent et ne vérifient rien d'autre. Un
agent est nommé par l'identifiant stable que l'application donne à ses membres, comme le bundle nomme les participants ;
un identifiant qui commence par `visitor-` est refusé par `InvalidAgent`.

- `take()` prend un clavardage en attente ou hors ligne et rejoint sa conversation. Un clavardage qu'un autre agent a
  pris d'abord lève `ChatAlreadyTaken` ; reprendre un clavardage qu'on tient déjà ne fait rien.
- Seul l'agent qui tient un clavardage y écrit, le transfère ou le ferme, sinon `NotAssigned` ; avant que quelqu'un ne
  le prenne, `ChatNotOpen`.
- `transfer()` donne le clavardage à un autre agent, qui rejoint la conversation pendant que le premier la quitte.
- `close()` et toutes les autres façons de fermer font quitter la conversation à l'agent ; le visiteur y reste, pour la
  lire.

## Limites

| Limite | `LiveChatLimits` | Par défaut | Une fois atteinte |
|---|---|---|---|
| Clavardages dans la file | `queueSize` | 100 | `start()` lève `QueueFull`. |
| Clavardages qu'un agent mène à la fois | `agentChats` | 5 | `take()` et `transfer()` lèvent `AgentAtCapacity`. |
| Transcriptions envoyées par clavardage | `transcripts` | 3 | `sendTranscript()` lève `TranscriptLimitReached`. |
| Secondes sans message avant qu'un clavardage ouvert ne se ferme | `idleSeconds` | 1 800 | `closeIdle()` le ferme. |
| Jours pendant lesquels un clavardage fermé est gardé | `retentionDays` | 30 | `purge()` le retire. |
| Messages dans une transcription | `transcriptMessages` | 500 | Les plus anciens sont omis, et la transcription le dit. |

Une limite sous 1 lève `InvalidLimit`. La file est comptée avant que le clavardage ne soit gardé : deux visiteurs en même
temps peuvent la dépasser d'un. Le bundle borne chaque message, à 10 000 caractères par défaut. La fréquence à laquelle
un visiteur ouvre un clavardage ou écrit appartient à l'application : un limiteur de débit sur les routes du widget,
par adresse.

## Changements concurrents

Chaque changement lit le clavardage, le change, et demande au magasin de le garder sur la version qu'il a lue. Quand une
autre requête l'a changé entre-temps, le changement le relit et vérifie de nouveau, trois fois au plus, puis lève
`ChatChanged`, qu'on peut réessayer sans risque. Deux agents qui prennent le même clavardage en même temps : l'un le
prend, l'autre reçoit `ChatAlreadyTaken`.

## La transcription

`transcript()` rend le clavardage du visiteur sous forme de `Transcript` : ses lignes dans l'ordre d'envoi, chacune avec
son auteur — `visitor`, `staff`, jamais le nom de l'agent, ou `erased` quand l'auteur a été effacé —, son moment et son
texte. `PlainTextTranscript` l'écrit en texte brut pour un courriel, dans le fuseau horaire et avec les libellés que
donne l'application, chaque message en retrait et ses caractères de contrôle retirés, pour qu'aucun message ne se fasse
passer pour un autre.

`sendTranscript()` vérifie l'adresse — une adresse valide de 254 caractères au plus —, compte l'envoi, puis remet
l'adresse et la transcription à l'expéditeur. L'adresse n'est pas gardée et n'est pas dans l'événement `TranscriptSent`.
Sans expéditeur, toute adresse est refusée.
