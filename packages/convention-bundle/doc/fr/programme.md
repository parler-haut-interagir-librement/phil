<!-- phil-dev source-sha256=aceb35378385012c20e13f1b7ec7b7699626ea07959a471cbf913dc3cdb13f7e -->
# La programmation

`Programme` est le service que l'application appelle : il ajoute les salles et les créneaux, programme les séances,
inscrit les gens et lit les places. Chaque changement se fait dans une seule transaction du magasin : un refus laisse
la programmation telle qu'elle était.

## Salles et créneaux

```php
$hall = $programme->addRoom('Main hall', tables: 12, venue: $venue->id);
$bar = $programme->addRoom('The bar', tables: 2);
$morning = $programme->addSlot('Saturday morning', new DateTimeImmutable('2027-05-01 09:00', $zone), new DateTimeImmutable('2027-05-01 13:00', $zone));
```

Une salle compte de 1 à 500 tables. Son lieu est l'identifiant d'un lieu de `phil/calendar-bundle`, pour une
convention répartie dans plusieurs bâtiments ; le nom de la salle est l'emplacement de ses événements. Un créneau finit
après avoir commencé, dans le fuseau des dates données : ses événements sont publiés dans ce fuseau.

Une salle ou un créneau se retire une fois qu'aucune séance ne s'en sert : `removeRoom()` et `removeSlot()` refusent
sinon.

## Séances

```php
$session = $programme->schedule('Dungeon crawl', $morning->id, $hall->id, tables: 2, minSeats: 3, maxSeats: 5, language: 'fr');
```

Une séance se joue à 1 table ou plus, chacune de `minSeats` à `maxSeats` joueurs, 100 au plus ; sa langue est une
étiquette BCP 47. La salle doit avoir les tables libres dans le créneau : les séances de la même salle comptent, dans
le même créneau et dans chaque créneau qui le chevauche — *samedi matin* et *samedi midi* se partagent les tables de
12 h à 13 h, *samedi après-midi*, à partir de 13 h, non. Sinon `schedule()` lève un `ProgrammeConflict` de raison
`RoomFull`, avec les tables qui restent et les séances qui tiennent les autres.

`cancelSession()` retire une séance et ses inscriptions. Si elle est publiée, son événement reste au calendrier, marqué
annulé : voir [Le calendrier](#le-calendrier).

## Inscriptions

```php
$programme->signUp($session->id, 'member:17', Role::GameMaster);       // the first table without a game master
$programme->signUp($session->id, 'member:42');                          // the table with the fewest players
$programme->signUp($session->id, 'member:43', Role::Player, table: 2);  // table 2, or its waiting list
```

La personne est la référence de l'application — l'identifiant d'un membre, un numéro de cocarde —, de 1 à 190 octets,
comparée exactement ; le bundle ne garde rien d'autre sur elle.

Un **joueur** qui ne demande aucune table est placé à celle qui a le moins de joueurs, le plus petit numéro d'abord,
pour que les tables atteignent leur minimum ensemble. Un joueur qui demande une table y est placé si elle a une place.
Sinon, il va sur la **liste d'attente**, avec la table qu'il a demandée.

Un **meneur** mène la table demandée, ou la première qui n'en a pas, et ne prend aucune place. Une séance dont toutes
les tables ont leur meneur en refuse un autre : `ProgrammeConflict` de raison `NoGameMasterSeat`.

Une personne s'inscrit une fois à une séance, quel que soit son rôle : `AlreadySignedUp` sinon. Et une personne
n'occupe qu'une place à la fois : une inscription à une séance dont le créneau chevauche celui d'une séance où elle est
placée ou qu'elle mène est refusée avec `PersonBusy`, qui nomme cette séance. Une place sur une liste d'attente ne
retient personne : on peut attendre une partie et en jouer une autre en même temps.

## Se retirer, et la liste d'attente

```php
$seated = $programme->withdraw($signUp->id);
```

Quand un joueur quitte une place, elle va au premier de la liste d'attente, dans l'ordre des inscriptions, qui a
demandé cette table ou aucune et n'est pas placé ailleurs à ce moment. `withdraw()` rend cette inscription, maintenant
placée, ou null.

Un meneur qui se retire laisse la table sans meneur : la table reste, ses joueurs gardent leur place, et un autre
meneur peut la prendre. Avec un répartiteur d'événements, `Programme` le signale alors à l'application par un
`GameMasterWithdrew` — la séance, la table, le meneur et les joueurs qui y sont placés —, pour qu'elle les prévienne ;
les organisateurs peuvent aussi annuler la séance. Rien n'est annulé de soi-même.

## Séances payantes

```php
$session = $programme->schedule('Dungeon crawl', $morning->id, $hall->id, fee: new Fee(1500, 'CAD'));
$programme->signUp($session->id, 'member:42', order: 'A-1001');
```

Une séance avec un `Fee` — des unités mineures d'une devise ISO 4217, jamais zéro — vend ses places ; une séance sans
prix est gratuite. Un joueur d'une séance payante s'inscrit par le numéro de la commande qui a payé la place, et
l'inscription le garde ; `paidBy($order)` donne les inscriptions d'une commande. Un meneur ne paie rien, et une séance
gratuite ne prend aucune commande : `InvalidProgramme` sinon.

Avec `phil/commerce-bundle` enregistré, le bundle vend lui-même les places :

| Étape | Ce qui se passe |
|---|---|
| Le panier | `SessionSellables` résout les références de type `convention_session`, dont l'identifiant est celui de la séance, en une place à son prix, sous la catégorie de taxe `commerce.tax_category`. Une séance gratuite, inconnue ou dont les tables sont pleines n'est rien de vendu. |
| Le paiement | À `OrderPurchased`, `SessionPurchases` inscrit le client de la commande pour jouer à chaque séance de la commande, par la commande — une place chacune, quelle que soit la quantité. Une commande d'invité n'inscrit personne. Deux acheteurs de la dernière place au même moment paient tous deux ; le second attend sur la liste. |
| Un remboursement | À `OrderRefunded`, `SessionRefunds` retire les places de la commande, dans l'ordre où elles ont été prises, chacune seulement tant que ce qui reste du remboursement couvre tout son prix dans sa devise. Un remboursement plus petit garde toutes les places. Un remboursement annoncé de nouveau ne retire rien de plus. |

Une place payée libérée autrement — retirée, ou sa séance annulée — est signalée par un `PaidSeatReleased` :
l'inscription, sa commande, le prix et la `ReleaseReason`. Le bundle ne rembourse rien de lui-même :
phil/commerce-bundle n'accorde un remboursement que par une personne du personnel, alors l'application leur montre ce
qui est dû. Une place retirée par le remboursement de sa commande n'est pas signalée une seconde fois.

## Événements

Avec un répartiteur d'événements PSR-14 — `event_dispatcher` quand FrameworkBundle l'enregistre —, `Programme`
signale, une fois le changement validé :

| Événement | Quand |
|---|---|
| `Domain\Event\PaidSeatReleased` | Une place payée, placée ou en attente, est retirée (`Withdrawn`) ou sa séance annulée (`SessionCancelled`) |
| `Domain\Event\GameMasterWithdrew` | Un meneur quitte une table |

Un écouteur qui lève une exception n'empêche pas les autres événements de partir : une séance annulée avec trois places
payées les signale toutes les trois, puis lève la première erreur. Le changement reste fait, et le demander de nouveau
ne signale plus rien : un écouteur qui peut échouer inscrit le remboursement dû dans une file qui réessaie, et la place
dont l'écouteur a échoué se rembourse à la main.

## Importer une programmation

```php
$reader = new TabletopEventsReader(new DateTimeZone('America/Toronto'), 'CAD');
$report = $programmeImport->import($reader->read($page));
```

Un lecteur fait de la programmation d'une autre plateforme un `ImportedProgramme` ; `ProgrammeImport` la fusionne dans
celle-ci. Une séance est reconnue par sa source — la plateforme et son propre identifiant, `tabletop.events:A1B2`. Une
nouvelle est programmée dans la salle du même nom et le créneau du même début et de la même fin ; une salle manquante
est ajoutée avec les tables que ses séances importées demandent, 500 au plus, et un créneau manquant sous le nom que la
plateforme lui donne, ou ses heures. Une séance déjà importée n'est jamais écrasée : les organisateurs ont pu la
changer ici, et des gens ont pu s'y inscrire. L'`ImportReport` liste ce qui a été créé (`created`), ce qui est
inchangé (`unchanged`), ce que la plateforme donne maintenant autrement (`changed`), ce qu'elle ne donne plus
(`missing`), ce que la programmation a refusé (`refused`, avec la raison) et ce que le lecteur a écarté (`skipped`).
Rien n'est retiré.

`TabletopEventsReader` lit les événements d'une convention tels que l'API de
[Tabletop.Events](https://tabletop.events/developer/) les donne : une page `{"result": {"items": [...]}}`, son
`result`, ou les éléments de plusieurs pages mis dans une seule liste. L'application va chercher les pages elle-même,
dans le respect des conditions de la plateforme et de son rythme d'environ une requête par seconde ; le lecteur ne fait
aucune requête.

| Champ de l'événement | Dans la séance |
|---|---|
| `id` | La source, `tabletop.events:<id>` |
| `name` | Le titre |
| `start_date` (UTC) et `duration` (minutes, une journée au plus) | Le créneau, dans le fuseau donné |
| `startdaypart_name` | Le nom d'un créneau ajouté |
| `room_name`, sinon `space_name` | La salle |
| `spaces_needed` | Les tables, 1 par défaut |
| `max_quantity` | Les places, partagées entre les tables et arrondies vers le haut ; une table a de 1 à 100 places |
| `price` | Le prix, dans la devise donnée ; un événement payant est écarté sans elle |

Un événement annulé, non programmé, sans billets ou hors bornes est écarté avec sa raison. Un document qui n'est pas
une telle liste, de plus de 8 Mio ou de plus de 5 000 événements est refusé en entier par `InvalidImport`. La
programmation de Warhorn n'est pas lue ici : son adaptateur attend l'accord de la plateforme.

## L'export frab

```php
$conference = new FrabConference('GA27', 'Gnome Archiviste 2027', new DateTimeZone('America/Toronto'), version: '2027-04-01');
$xml = $frabExport->xml($conference);
$json = $frabExport->json($conference);
```

`FrabExport` écrit la programmation en horaire frab, le format de l'outil d'horaire du Chaos Computer Club que lisent
les applis d'horaire, Engelsystem et C3VOC : `schedule.xml`, ou sa forme JSON du schéma C3VOC. C'est le seul export du
bundle ; `phil/schedule-app`, `phil/shifts` et `phil/digital-signage` le lisent.

Ses jours commencent à minuit dans le fuseau de la convention. Chacun contient les salles utilisées ce jour-là, par
nom, et leurs séances, par début : l'identifiant de la séance comme `guid`, un nombre qui en est tiré comme `id`, le
début, la durée de son créneau, sa salle, son titre, sa langue, et le `type` de la `FrabConference`, `game` par défaut.
Un créneau de plus d'une journée est écrit tel quel, même si la plupart des lecteurs le refusent.

Les places, les joueurs et les prix ne sont jamais publiés. Les meneurs d'une séance ne sont listés que sous le nom que
les `PublicNames` de l'application leur donnent — l'option `public_names` —, et omis quand elle n'en donne aucun : le
bundle garde des références, pas des noms, et ne publie un nom qu'avec l'accord de la personne.

## Lire les places

```php
$seats = $programme->seats($session->id);

foreach ($seats->tables as $table) {
    // $table->number, $table->gameMaster, $table->players, $table->free, $table->playable
}

$seats->waiting;  // the sign-ups waiting, in the order they are served
$seats->free();   // the seats left at all the tables
```

Une table est jouable dès qu'elle a son minimum de joueurs. `programmeOf($person)` donne les inscriptions d'une
personne par le début de leur créneau : sa propre programmation de la convention.

## Le calendrier

```php
$event = $programmeCalendar->publish($session->id);
```

`ProgrammeCalendar` publie une séance comme événement de `phil/calendar-bundle` : son titre, les heures de son créneau
dans leur fuseau, le nom de sa salle comme emplacement, le lieu de la salle, ses places comme capacité et les
étiquettes de la configuration. La séance garde l'identifiant de l'événement, pour que la publier de nouveau mette à
jour le même événement — après un changement de titre ou de tables. Un événement retiré du calendrier est publié à
neuf. `unpublish()` retire l'événement et l'oublie ; la séance reste.

Une séance publiée puis annulée garde son événement, marqué annulé : le calendrier n'y prend plus de présence, et les
flux iCalendar donnent le même `UID` avec `STATUS:CANCELLED` et un `SEQUENCE` plus haut. Un événement disparu d'un flux
pourrait rester dans l'agenda d'un abonné comme si la séance avait toujours lieu. L'événement est marqué dans la
transaction qui retire la séance : si le calendrier refuse, la séance est gardée.

La programmation ne connaît plus l'événement ensuite. Pour l'enlever plus tard, gardez son identifiant — le
`calendarEvent` de la séance — avant d'annuler, et donnez l'événement à `Calendar::remove()`. Pour l'enlever tout de
suite, quand une séance a été publiée par erreur, appelez `unpublish()` avant `cancelSession()`.

`draftOf()` donne l'`EventDraft` du calendrier pour une séance sans rien enregistrer, pour une application qui remplit
le reste — une description, une image — avant de programmer l'événement elle-même.

## Plusieurs personnes à la fois

Le magasin fait chaque changement dans une transaction, mais deux inscriptions pour la dernière place au même moment
peuvent toutes deux la lire libre sur une base qui ne verrouille pas ce qu'elle lit. `Programme` fait donc
chaque changement sous des verrous de la `LockFactory` de `symfony/lock` que nomme l'option `lock_factory`,
`lock.factory` par défaut, tenus jusqu'à ce que sa transaction soit validée :

| Changement | Verrous |
|---|---|
| `schedule()` | la salle, puis le créneau |
| `removeRoom()` | la salle |
| `removeSlot()` | le créneau |
| `signUp()` | la séance, puis la personne |
| `withdraw()` | la séance, puis la personne qu'il place depuis la liste d'attente |
| `cancelSession()` | la séance |
| Un import | la salle, puis le créneau, de chaque séance qu'il programme |

La seconde de deux inscriptions pour la dernière place attend la première, puis lit la place prise et passe en liste
d'attente ; une personne inscrite au même moment à deux parties de la même heure en obtient une et un conflit
`PersonBusy`. Les noms commencent par `phil_convention.` ; celui d'une personne est une empreinte de sa référence, que
le magasin de verrous ne voit jamais. Un créneau retiré pendant qu'on y programme une séance est soit retiré d'abord, et
la séance refusée par `UnknownItem`, soit gardé avec la séance, et son retrait refusé.

Le magasin de la fabrique doit être partagé par tous les serveurs qui prennent des inscriptions : un `FlockStore` ne
tient que pour une machine, un `RedisStore` ou le `DoctrineDbalStore` de la base pour tous. Le bundle refuse de
fonctionner sans fabrique ; seul un `Programme` que vous construisez vous-même sans elle ne prend aucun verrou.
