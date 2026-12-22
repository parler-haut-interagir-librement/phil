<!-- phil-dev source-sha256=d184b142db66851868e2a57fed641ea0f67f5eeff5e860fae84079699d84944f -->
# Utilisation

## Décrire un lieu

`AccessibilityInfo::of()` prend le sujet (un lieu ou un événement), un nom et le résumé fauteuil roulant ; chaque
autre morceau est un argument nommé ou un changement `with…()`. Chaque changement rend de nouveaux renseignements et
passe par les mêmes règles.

```php
use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Availability;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\FireAlarm;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfo\Offer;
use Phil\AccessibilityInfo\Photo;
use Phil\AccessibilityInfo\Subject;
use Phil\AccessibilityInfo\Toilet;

$info = AccessibilityInfo::of(Subject::Venue, 'Centre des congrès', Level::Yes)
    ->withLayout("Two halls on the ground floor.\nRooms 201 to 210 upstairs.", 'maps/centre.pdf')
    ->withPhoto(Photo::of('photos/entrance.jpg', 'The main doors, level with the sidewalk, with a push button on the right.'))
    ->withEntrance(Entrance::of('main', 'Main entrance, rue Saint-Denis', main: true, doorWidthMm: 900, automaticDoor: true))
    ->withEntrance(Entrance::of('dock', 'Loading dock', steps: 3, stepHeightMm: 180, doorWidthMm: 1200))
    ->withToilet(Toilet::of('wc-1', 'Hall A, beside the cloakroom', wheelchair: true, doorWidthMm: 950, grabBars: true))
    ->withOffer(Offer::of(Feature::QuebecSignLanguage, Availability::OnRequest, 'Ask the accessibility desk', 14))
    ->withEmergency('Step-free exits at each end of both halls.', [FireAlarm::Audible, FireAlarm::Visual], 'Two elevators beside the main entrance.');
```

Les mesures sont en millimètres, de 1 à 10 000. Une entrée compte les marches sans rampe ni élévateur à côté ;
`stepFreeEntrances()` donne celles qui n'en ont aucune. Le résumé fauteuil roulant prend les valeurs d'OpenStreetMap,
pour être recopié sur une carte en `wheelchair=yes|limited|no`.

Une entrée, une toilette et une interruption sont remplacées par leur identifiant, une photo par sa référence et une
offre par son élément ; `withoutEntrance()`, `withoutToilet()`, `withoutPhoto()`, `withoutOffer()` et
`withoutDisruption()` en retirent une et lancent `UnknownEntry` quand elle n'y est pas.

## Trouver ce qui reste à publier

```php
foreach ($info->gaps() as $gap) {
    printf("%s: %s\n", $gap->reference(), $gap->value); // "13.2 a) i: map"
}

$info->isComplete(); // true once no gap is left
```

Chaque `Gap` est un morceau que CAN-ASC-5.2.1:2026 demande à un fournisseur de services de publier, avec l'article et le
paragraphe qui le demandent ; la [page de la norme](standard.md) les énumère. Les personnes de soutien ne comptent comme
publiées que si elles entrent sans frais et sans preuve du besoin, comme l'exige l'article 14.

## Annoncer une interruption

```php
use Phil\AccessibilityInfo\Disruption;

$info = $info->withDisruption(Disruption::of(
    'lift-2',
    'Elevator to the second floor',
    new DateTimeImmutable('2026-07-11T08:00:00-04:00'),
    new DateTimeImmutable('2026-07-11T17:00:00-04:00'),
    'Workshops of the second floor move to room 104.',
    '514-555-0100, accessibility desk',
));

$info->currentDisruptions(new DateTimeImmutable()); // under way or announced, not yet over, the soonest first
```

La fin estimée, les solutions de rechange et le contact sont exigés, puisque l'article 11 demande chacun d'eux.
Annoncez une interruption dès qu'elle est connue : un avis peut être ajouté avant qu'elle commence.

## Répondre aux besoins d'un visiteur

```php
foreach ($info->answer(Feature::QuebecSignLanguage, Feature::QuietRoom) as $answer) {
    $answer->isOffered();      // whether the place offers it
    $answer->needsArranging(); // offered on request: to arrange with the contact, at no cost
    $answer->offer?->noticeDays;
}
```

Les besoins que nomme un visiteur sont ses propres données. La bibliothèque ne les garde pas : l'application les
demande, répond, et ne les garde que le temps de la visite.

## Publier

`View\SchemaOrg::amenityFeatures()` donne les offres, une toilette accessible et un oui ou un non franc pour les
fauteuils roulants en valeurs `LocationFeatureSpecification` de schema.org, pour l'`amenityFeature` d'un `Place` en
JSON-LD. Un accès limité en fauteuil roulant est laissé de côté, puisque la valeur n'est que vraie ou fausse : publiez
plutôt les mesures dans la page. Les libellés sont en anglais ; traduisez la page elle-même d'après les valeurs de
`Feature`.

## Ranger les renseignements

```php
use Phil\AccessibilityInfo\Format\AccessibilityInfoJson;

$json = AccessibilityInfoJson::encode($info);
$info = AccessibilityInfoJson::decode($json);
```

La forme rangée est stricte : une clé inconnue, un mauvais type ou une règle brisée est refusé avec
`InvalidAccessibilityInfo`, qui nomme la place, comme `entrances[1].steps`. Un morceau qui manque n'est pas écrit, et
se relit manquant.
