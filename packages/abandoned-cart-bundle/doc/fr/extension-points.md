<!-- phil-dev source-sha256=3c56783dc176d4f5056de716b21371fc41d3641ae8dd27bea2b31c2a39555cda -->
# Points d'extension

Le bundle enregistre les services — voir [Installation](installation.md). L'application fournit son
`ReminderSender`, à moins d'activer celui de `phil/notifications-bundle`, et peut remplacer un magasin ou
`SubjectAddresses` en faisant pointer son interface vers un service à elle.

## `Application\Port\ReminderSender`

Écrit et envoie un rappel. Avec `notifications` activé, le bundle le fait pointer vers
`Infrastructure\Notifications\NotificationsReminderSender` ; sinon, l'application le fait pointer vers son propre
service — voir [Envoi](sending.md).

| Méthode | Contrat |
|---|---|
| `send(Reminder $reminder): void` | Envoie un message à `$reminder->address`, avec l'identité de l'expéditeur, le lien de désabonnement et le lien de retour au panier ; lance `ReminderNotSent` quand il n'a pas pu |

Le panier est déjà marqué rappelé quand `send()` est appelé : un expéditeur ne réessaie jamais de lui-même.

## `Domain\Contract\WatchedCarts`

Garde les paniers surveillés, un par numéro de commande. `Infrastructure\Doctrine\DbalWatchedCarts` les garde dans
une table, `Infrastructure\Memory\InMemoryWatchedCarts` en mémoire.

| Méthode | Contrat |
|---|---|
| `find()`, `findByReopenHash()`, `findByUnsubscribeHash()` | Le panier, ou `null` |
| `save(WatchedCart $cart)` | Enregistre le panier entier, nouveau ou changé ; ne reprend jamais un rappel, une fin ou une activité plus récente qu'un autre processus a gardés avant lui |
| `remove(string $orderNumber)` | L'efface |
| `ofAddress(EmailAddress $address)` | Les paniers de l'adresse, par numéro de commande, pour une demande d'accès ou d'effacement |
| `due(DateTimeImmutable $idleSince, int $limit)` | Les paniers ouverts changés pour la dernière fois à `$idleSince` ou avant, les plus anciens d'abord, puis par numéro de commande |
| `purgeable(DateTimeImmutable $remindedBefore, int $limit)` | Les numéros de commande, dans l'ordre des octets, des paniers terminés sans rappel ou rappelés avant `$remindedBefore` |

## `Domain\Contract\ConsentLedger`

Garde les changements de consentement : chaque enregistrement est ajouté, aucun n'est changé ; un historique ne part
qu'une fois son consentement retiré depuis plus longtemps que la prescription.
`Infrastructure\Doctrine\DbalConsentLedger` les garde dans une table, `Infrastructure\Memory\InMemoryConsentLedger`
en mémoire.

| Méthode | Contrat |
|---|---|
| `add(ConsentRecord $record)` | Ajoute l'enregistrement |
| `latest(EmailAddress $address)` | Le dernier enregistrement de l'adresse, ou `null` |
| `history(EmailAddress $address)` | Chaque enregistrement de l'adresse, le plus ancien d'abord |
| `forget(EmailAddress $address)` | Supprime chaque enregistrement de l'adresse |
| `withdrawnBefore(DateTimeImmutable $before, int $limit)` | Les adresses dont le dernier enregistrement est un retrait fait avant `$before`, le retrait le plus ancien d'abord |

## `Application\Port\SubjectAddresses`

Les adresses sous lesquelles est connue la personne d'une demande d'accès ou d'effacement de `phil/privacy-bundle`. Par
défaut, `Infrastructure\Privacy\SubjectIsAddress` lit l'identifiant comme l'adresse — voir
[Demandes sur les renseignements personnels](privacy.md).

| Méthode | Contrat |
|---|---|
| `addressesOf(string $subject)` | Les adresses de la personne, aucune quand l'identifiant ne désigne personne |

## Choix

| Point | Comment |
|---|---|
| Les délais | `delay_minutes`, `window_days`, `reopen_hours`, `retention_days` et `consent_proof_years` — voir [Rappels](reminders.md#le-balayage) |
| Le verrou du balayage | `lock_factory`, l'identifiant de service d'une `LockFactory` dont le magasin est partagé par chaque hôte |
| Qui envoie | `sender` |
| Comment partent les rappels | `notifications`, ou un `ReminderSender` de l'application — voir [Envoi](sending.md) |
| Les demandes d'accès et d'effacement | `privacy`, activé par défaut avec `phil/privacy-bundle` — voir [Demandes sur les renseignements personnels](privacy.md) |
| Combien de paniers un appel traite | `--limit` des deux commandes, ou le `$limit` de `sweep()`, de `purge()` et de `purgeConsents()` |
| Pourquoi une surveillance prend fin, hors paiement ou annulation | `AbandonedCarts::end()` avec un `WatchEnd` |

## Stabilité

Le paquet n'est pas encore publié. Jusqu'à sa première version, chaque type public peut changer ; ensuite, les
contrats, la configuration et les champs de `Reminder`, `ConsentRecord` et `SweepResult` ne changent qu'avec une
nouvelle version mineure.
