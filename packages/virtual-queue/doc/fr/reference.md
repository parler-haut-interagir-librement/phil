<!-- phil-dev source-sha256=339421d0cce3f471d4ccbf9dbc3622029b9861729852ba93f61745b45bb200d4 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `QueuePolicy` | Les règles d'une file, chaque réglage vérifié selon sa plage. |
| `Line` | La file d'un kiosque ou d'une activité : arrivées, appels, groupes, fenêtre de retour, estimations et rappels. |
| `Ticket` | Une place dans une file : identifiant, numéro, groupe de visiteurs, groupe d'embarquement, état et heures. |
| `TicketStatus` | En attente, appelé, servi, manqué ou parti. |
| `Refusal` | Pourquoi une file refuse un groupe : fermée, pleine, taille du groupe ou doublon. |
| `Estimate` | Les groupes devant un billet et son attente estimée. |
| `EstimateBasis` | Si une estimation repose sur le rythme mesuré ou sur le temps de service configuré. |
| `TicketCode` | Des codes aléatoires courts pour suivre un billet sans compte. |
| `LineCodec` | Une file en JSON versionné. |
| `Exception\VirtualQueueExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidPolicy` | Un réglage hors de sa plage. |
| `Exception\JoinRefused` | Un groupe que la file ne peut pas prendre, avec son motif. |
| `Exception\InvalidInput` | Un appel que la bibliothèque refuse. |
| `Exception\InvalidTransition` | Une étape qu'un billet ou la file ne peut pas franchir. |
| `Exception\InvalidEncoding` | Une file stockée que le codec refuse. |

`Ticket::call()`, `end()`, `requeue()` et `remind()` sont marqués `@internal` : la file franchit chaque étape, et une
application ne les appelle jamais.
