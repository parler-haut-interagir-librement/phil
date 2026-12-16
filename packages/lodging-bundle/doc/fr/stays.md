<!-- phil-dev source-sha256=3746214ac9bf96326fa553576037ce6c7d5f93022dc6f046a8f9f0a638eaebf2 -->
# Séjours

## Ce que garde un séjour

Un `Stay` est la demande d'hébergement d'un invité pour un événement, et rien de plus :

| Partie | Ce que c'est |
|---|---|
| `event`, `guest` | Des identifiants : une lettre ou un chiffre, puis jusqu'à 63 lettres, chiffres, `.`, `_` ou `-`. Un invité est nommé par l'identifiant opaque de l'application, jamais par un nom ou une adresse courriel. |
| `dates` | Les nuits, en `StayDates`. |
| `needs` | Des besoins de la liste fermée `LodgingNeed`, chacun une fois, sans raison. |
| `roommates` | Jusqu'à 10 invités avec qui l'invité partagerait une chambre. |
| `preferences` | Jusqu'à 20 chambres, la plus voulue d'abord. |

Il n'y a aucun champ de texte libre : un besoin écrit en mots porterait sa raison, souvent un état de santé, dont
l'hébergement n'a pas l'usage. Les besoins sont ceux auxquels les chambres et les lits peuvent répondre :

| Besoin | Rempli par |
|---|---|
| `no_upper_bunk` | Un lit qui n'est pas un lit superposé du haut. |
| `ground_floor` | Une chambre avec la caractéristique `ground_floor`. |
| `step_free` | Une chambre avec la caractéristique `step_free`. |
| `private_bathroom` | Une chambre avec la caractéristique `private_bathroom`. |
| `quiet` | Une chambre avec la caractéristique `quiet`. |

## Des nuits sans heure

`StayDates::of('2027-06-11', '2027-06-13')` compte deux nuits : la date d'arrivée est la première nuit, la date de
départ n'est pas une nuit. Un séjour dure de 1 à 60 nuits, et chaque date s'écrit `YYYY-MM-DD` et existe. Deux séjours
dont l'un part le jour où l'autre arrive ne partagent aucune nuit, de sorte que les deux invités peuvent avoir le même
lit.

Comme intervalle de phil/reservation, un séjour va de minuit UTC de son arrivée à minuit UTC de son départ : une nuit
est une date, et le fuseau horaire de l'événement ne la déplace jamais.

## La politique de saisie

`Lodging::register()` n'accepte un séjour que dans la mesure où `IntakePolicy` le permet : les besoins que
l'organisateur a choisi de demander, dans `phil_lodging.needs`, et au plus `phil_lodging.roommates` colocataires. Un
séjour qui porte autre chose est refusé et rien n'est gardé. Par défaut, aucun besoin n'est demandé : recueillir ce
dont l'hébergement ne se sert pas est ce qu'interdit la Loi sur la protection des renseignements personnels dans le
secteur privé (la Loi 25 du Québec), à ses articles 4 et 5.

`register()` refuse aussi un séjour pour un événement non ouvert — `Lodging::open()` en ouvre un avec son dernier jour
— et une chambre préférée que l'événement n'a pas. Inscrire de nouveau remplace le séjour ; un lit déjà donné qui ne
convient plus aux nouvelles nuits ou aux nouveaux besoins est rendu.

```php
$lodging->open('summer-weekend', endsOn: '2027-06-13');
$lodging->register(new Stay('summer-weekend', 'u-104', StayDates::of('2027-06-11', '2027-06-13'), needs: [LodgingNeed::StepFree]));
$lodging->withdraw('summer-weekend', 'u-104');   // the guest cancels: the stay and the bed go
```

Chaque refus est un `InvalidLodging`, dont le message dit ce qui ne va pas, jamais à qui sont les données.
