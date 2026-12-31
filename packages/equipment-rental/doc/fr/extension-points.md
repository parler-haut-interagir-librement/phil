<!-- phil-dev source-sha256=d50d22fbd5a37d0f9d2655e80fce1a87323e4ad60c82e92a96d2788d8547b350 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

## Les magasins

Une application qui conserve ses locations implémente les ports de `Phil\EquipmentRental\Contract` sur sa base de
données. `phil/equipment-rental-bundle` le fait avec Doctrine DBAL ; un autre magasin suit ceci :

| Port | Garde | Notes |
|---|---|---|
| `Equipments` | Les équipements et leurs articles | `ofItem()` trouve l'équipement d'un article : un index unique sur l'article le garde seul |
| `Kits` | Les lots et leurs parties | |
| `Accessories` | Les accessoires de chaque ressource | `save()` remplace la liste |
| `Rentals` | Les locations, leurs lignes et leurs pièces | Son verrou empêche une double location : voyez plus bas |

Chaque valeur de `Rental` est publique, et son constructeur les reprend toutes. Les adaptateurs en mémoire, sous
`Phil\EquipmentRental\Memory`, montrent chaque contrat.

### `Rentals::occupying()`

Elle donne chaque location sortie, peu importe ses dates, et celles qui sont retenues, confirmées ou revenues et qui
touchent la période. Une location oubliée est une pièce louée deux fois ; une de trop ne change rien. Le temps d'une
location va du plus tôt entre son début et sa remise au plus tard entre sa fin et son dernier retour.

### `Rentals::exclusively()`

Elle exécute le travail dans une transaction qui verrouille d'abord les lignes des équipements nommés, dans l'ordre
donné : deux demandes sur le même équipement passent l'une après l'autre, sans jamais s'attendre mutuellement. Les
magasins de la réserve écrivent dans la même transaction, sur la même connexion : une pièce remise sans sa location, ou
l'inverse, serait offerte deux fois. Avec `phil/stockroom-bundle`, ouvrez la transaction et appelez-y
`StockroomTransactions::run()` avec les articles de ces équipements, puisque d'autres mouvements des mêmes articles
peuvent être en cours. Elle verrouille 500 articles au plus, et en refuse davantage.

Quand le travail lève une exception, tout ce qu'il a écrit est défait. Un adaptateur qui garde les objets qu'il a lus,
comme le gestionnaire d'entités de Doctrine, les relit dans la base de données une fois le verrou pris.

## Le dépôt

`DepositHolder` retient, débite et libère un dépôt chez un fournisseur de paiement. Chaque appel peut revenir après un
échec : donnez au fournisseur une clé d'idempotence. Gardez seulement la référence du fournisseur, jamais un numéro de
carte. Une référence notée par `RentalDeposits::record()` revient au même port : quand rien ne passe par un fournisseur,
`charge()` et `release()` ne font rien.

## Les règles et les heures

`RentalShop` accepte tout `Phil\Reservation\Contract\Rule`, et tout `Phil\Reservation\Contract\Availability` pour les
heures du comptoir. Une règle lit la période et le moment de la demande. La demande ne lui dit ni qui loue ni quels
équipements, et sa quantité ne dit rien de la location : un quota par locataire, ou un rôle, se vérifie dans
l'application avant l'appel à `RentalDesk`.

## Les événements

Chacun passe par le répartiteur PSR-14 une fois le changement enregistré, avec l'identifiant de la location et la
référence qu'elle accompagne :

| Événement | Quand |
|---|---|
| `RentalHeld`, `RentalConfirmed`, `RentalExpired` | Une retenue, une réservation, une retenue dépassée |
| `RentalRescheduled`, `RentalCancelled` | Un changement, une annulation |
| `RentalHandedOver` | Les pièces sont parties |
| `PiecesReturned` | Des pièces sont revenues ou radiées ; `complete` quand il n'en reste plus |
| `RentalSettled` | Le dépôt a été débité ou libéré |
