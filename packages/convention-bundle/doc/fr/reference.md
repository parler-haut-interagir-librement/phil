<!-- phil-dev source-sha256=b28f3f25d48a6b9420f8c8c0b5d436e4610c038f9462fa382a1ce6daf5bec1d3 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ConventionBundle\PhilConventionBundle` | Le bundle : sa configuration `phil_convention` et ses services. |
| `Application\Programme` | Salles, créneaux, séances, inscriptions, retraits, places, programmation d'une personne et places payées par une commande, sous des verrous quand on lui donne une `LockFactory` ; signale ses événements à un répartiteur PSR-14. Service public. |
| `Application\Import\ProgrammeImport` | Fusionne une programmation importée dans celle-ci, sans rien écraser ; rend un `ImportReport`. Service public. |
| `Application\Import\ImportedProgramme` | Ce qu'un lecteur a fait de la programmation d'une autre plateforme : son préfixe, ses séances, celles écartées. |
| `Application\Import\ImportedSession` | Une séance telle qu'une autre plateforme la donne : source, titre, début, fin, salle, tables, places, langue, prix, nom du créneau. |
| `Application\Import\ImportReport` | Ce qu'un import a fait : `created`, `unchanged`, `changed`, `missing`, `refused`, `skipped`. |
| `Application\Frab\FrabExport` | La programmation en horaire frab, `xml()` ou `json()`. Service public. |
| `Application\Frab\FrabConference` | Le sigle, le titre, le fuseau, la version, l'adresse et le type d'événement de l'horaire. |
| `Application\ProgrammeCalendar` | Publie, met à jour et dépublie les séances comme événements de `phil/calendar-bundle`, et marque l'événement d'une séance annulée ; `draftOf()`. Service public quand `calendar` est actif. |
| `Application\SessionSeats` | Les tables d'une séance, sa liste d'attente et ses places libres. |
| `Application\TableSeats` | Une table : son numéro, son meneur, ses joueurs, ses places libres, et si elle est jouable. |
| `Domain\Contract\ProgrammeStore` | Où la programmation est gardée. Alias public du magasin configuré. |
| `Domain\Contract\PublicNames` | Le nom qu'une personne a accepté de montrer dans l'export frab, implémenté par l'application. |
| `Domain\Contract\PublishedSessions` | L'endroit où les séances sont publiées, prévenu de celle qu'on annule. Alias de `ProgrammeCalendar` quand `calendar` est actif. |
| `Domain\Event\PaidSeatReleased` | Une place payée libérée alors que son argent est gardé : l'inscription, sa commande, le prix, la raison. |
| `Domain\Event\ReleaseReason` | `Withdrawn`, `SessionCancelled`, `Refunded`. |
| `Domain\Event\GameMasterWithdrew` | Un meneur a quitté une table : la séance, la table, le meneur, ses joueurs. |
| `Domain\Role` | `Player` ou `GameMaster`. |
| `Domain\ValueObject\Room` | Une salle, ses tables et son lieu. |
| `Domain\ValueObject\Slot` | Un créneau : un nom et un `Interval` de `phil/reservation`. |
| `Domain\ValueObject\Session` | Une séance : son titre, son créneau, sa salle, ses tables, ses places par table, sa langue, son événement de calendrier, son prix et sa source. |
| `Domain\ValueObject\SignUp` | Une personne inscrite : rôle, table où elle est placée ou aucune, table demandée, moment, et la commande qui l'a payée. |
| `Domain\ValueObject\Fee` | Ce que coûte une place, en unités mineures d'une devise ISO 4217. |
| `Domain\Exception\ConventionException` | L'interface de chaque exception du bundle. |
| `Domain\Exception\InvalidProgramme` | Une valeur que la programmation ne peut pas tenir, ou une salle ou un créneau encore utilisé. |
| `Domain\Exception\InvalidImport` | La programmation d'une autre plateforme refusée en entier. |
| `Domain\Exception\UnknownItem` | Aucune salle, aucun créneau, aucune séance ni inscription de cet identifiant. |
| `Domain\Exception\ProgrammeConflict` | Un refus qui heurte la programmation : sa `reason` et les `sessions` en cause. |
| `Domain\Exception\ConflictReason` | `RoomFull`, `PersonBusy`, `AlreadySignedUp`, `NoGameMasterSeat`. |
| `Infrastructure\Commerce\SessionSellables` | Résout une place d'une séance payante pour `phil/commerce-bundle`. Enregistré avec ce bundle. |
| `Infrastructure\Commerce\SessionPurchases` | Inscrit l'acheteur à `OrderPurchased`. Enregistré avec ce bundle. |
| `Infrastructure\Commerce\SessionRefunds` | Retire les places qu'un remboursement couvre à `OrderRefunded`. Enregistré avec ce bundle. |
| `Infrastructure\Import\TabletopEventsReader` | Lit les événements de l'API de Tabletop.Events. |
| `Infrastructure\Doctrine\DbalProgrammeStore` | Le magasin dans Doctrine DBAL. |
| `Infrastructure\Doctrine\ProgrammeTables` | Les cinq tables, ajoutées à un schéma de DBAL. |
| `Infrastructure\Doctrine\ProgrammeSchemaListener` | Ajoute les tables au schéma que l'ORM génère pour leur connexion. |
| `Infrastructure\Memory\InMemoryProgrammeStore` | Le magasin en mémoire, remis à zéro entre les requêtes. |

Les espaces de noms du tableau sont sous `Phil\ConventionBundle\`.
