<!-- phil-dev source-sha256=b5099a98ac4fd24061f2c05f449f7d9b1da9deea686cda8c9a301dea7d590cdd -->
# Présentateurs

Les services de cette page appartiennent à l'organisation : aucun ne vérifie qui demande. Appelez-les depuis des pages
que votre application protège.

## Une personne

Une personne qui présente est un seul profil — un nom, des pronoms, une ligne, une biographie, jusqu'à dix liens — gardé
d'un événement à l'autre. Elle n'a pas besoin de compte. L'adresse est celle où part son lien personnel ; un compte la
rattache à un membre.

```php
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

$ana = $speakers->reuseOrCreate(
    new SpeakerProfile('Ana Lopes', 'she/her', 'Cartographer', 'Draws maps by hand.', [new ProfileLink('Site', 'https://example.org/ana')]),
    'ana@example.org',
);
```

`reuseOrCreate()` rend la personne déjà connue sous ce compte ou cette adresse, avec le profil qu'elle a : un nouvel
événement ne l'écrase jamais, ni son adresse, ni son compte. `create()` refuse une adresse ou un compte que quelqu'un
d'autre a. Rattachez à un compte une personne trouvée par son adresse avec `contact()` : d'ici là, un export ou un
effacement demandé sous le compte ne la trouve pas.

`copyFromAccount()` remplace le profil par le profil public du compte dans `phil/profiles-bundle` ; voyez les
[points d'extension](extension-points.md).

`erase()` retire la personne, ses disponibilités, ses liens, les messages qu'elle a écrits et son nom sur ses
conférences. Les conférences et leurs diapositives restent jusqu'à `Talks::remove()`.

## Un événement et ses présentateurs

```php
$events->save('spring-2027', 'Spring Days 2027', 'America/Toronto', $startsAt, $endsAt, editableUntil: $deadline);
$events->invite('spring-2027', $ana->id);
$events->writeBiography('spring-2027', $ana->id, 'Ana draws the map of this year.');
```

L'identifiant est celui de l'application : de 1 à 64 lettres, chiffres, points, traits d'union et traits de soulignement.
Les conférences et les disponibilités se changent jusqu'à `editableUntil`, le début de l'événement par défaut. La
biographie écrite pour un événement remplace celle du profil à cet endroit, et nulle part ailleurs.

Quand deux requêtes enregistrent le même événement au même instant, l'une est refusée avec `Refusal::EventBusy`, dont la
phrase demande de recommencer. Rien d'elle n'est enregistré, les valeurs de l'autre restent, et le gestionnaire d'entités
reste ouvert.

```php
$events->withdraw('spring-2027', $ana->id); // their name leaves the talks of this event, and their links close
$events->remove('spring-2027');             // the event goes, with everything it holds
```

`remove()` retire les conférences, leurs diapositives et fichiers, leurs avis et messages, les notes des salles, les
invitations et leurs liens. Les personnes restent, avec les autres événements. Rien ne ramène un événement retiré :
exportez d'abord ce que vous gardez.

## Conférences

```php
$talk = $talks->create('spring-2027', 'Maps drawn by hand', 'From the coast to the city.', [$ana->id, $ben->id], reference: 'session-42');
$talks->schedule($talk->id, new Interval($from, $until), 'Room B');
$talks->publish($talk->id, true);
$talks->noteRoom('spring-2027', 'Room B', 'The adapter is at the front desk.');
```

Chaque personne d'une conférence est d'abord invitée à son événement. `reference` est l'identifiant de la séance dans
l'application, par lequel elle trouve les inscrits. La note d'une salle se lit dans l'espace des personnes qui y
présentent, jamais sur une page publique.

## Disponibilités

La personne dit quand elle est disponible, dans le fuseau de l'événement : des plages, « à aucun moment », ou rien
encore. Les plages qui se chevauchent ou se touchent sont jointes, et coupées à l'événement.

```php
$common = $planner->common($talk->id, minutes: 50);

foreach ($common->windows->intervals as $window) {
    echo $window->start->format('D H:i'), ' – ', $window->end->format('H:i'), "\n";
}

$common->unanswered;                // the speakers who have not said: only their other talks are taken out
$planner->conflicts('spring-2027'); // the talks at a time that does not suit a speaker
```

`common()` garde les moments où tout le monde est disponible, enlève leurs autres conférences à tout événement, et
laisse de côté ce qui est trop court. `schedule()` refuse un moment hors de l'événement et rien d'autre : l'organisation
en sait parfois plus. `conflicts()` énumère ensuite chaque conférence donnée quand une personne n'est pas disponible, ou
en donne une autre du même événement.

## Ce que lit le public

`SpeakerPages::page()` donne la page d'une personne qui en a demandé une : son profil et ses conférences publiées à
chaque événement, la plus récente d'abord. Elle l'ouvre elle-même dans son espace, ou l'organisation le fait par
`Speakers::publish()`.

`SpeakerPages::programme()` donne les présentateurs de conférences publiées, avec ou sans page, pour un programme ou
l'export d'un horaire :

```php
foreach ($pages->programme([$talk->id])[$talk->id] ?? [] as $speaker) {
    echo $speaker->name; // the public name a frab export puts in "persons"
}
```
