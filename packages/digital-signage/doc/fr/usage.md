<!-- phil-dev source-sha256=9ef480c0cb60e46f578f23811a4b4d32018b76f2d643f106a3374f9c6b234f94 -->
# Utilisation

## Le programme depuis un horaire frab

`FrabReader` lit l'horaire qu'un programme d'événement exporte au format frab : `readXml()` pour `schedule.xml`,
`readJson()` pour `schedule.json` (le schéma C3VOC), `read()` pour l'un ou l'autre, distingués par leur premier
caractère.

```php
use Phil\DigitalSignage\Frab\FrabReader;

$programme = new FrabReader()->read($schedule);
```

Le programme garde le titre et le fuseau horaire de la conférence, ses salles dans l'ordre de l'horaire, et ses
présentations par début. Chaque présentation prend son identifiant de son `guid`, ou de son `id` à défaut ; son début
de sa `date`, un instant avec son décalage ; sa fin de sa `duration`, `HH:MM` ou `HH:MM:SS` ; sa salle de sa `room`,
ou de la salle sous laquelle elle est listée. Son sous-titre, sa piste, son type, sa langue et ses personnes sont
gardés quand ils sont donnés.

Un horaire vient d'un autre système : il est refusé en entier, avec `InvalidProgramme`, quand il dépasse 8 Mio, a plus
de 200 salles ou de 5 000 événements, un événement sans titre, salle, date ou durée, un événement listé deux fois, plus
de 50 personnes pour un événement, une présentation de plus de 24 heures, ou un texte plus long que sa borne. Un
horaire XML avec une déclaration de type de document est refusé avant d'être analysé : aucune entité n'est jamais
déclarée, développée ou chargée. Lisez l'horaire une fois, quand il change, et gardez le programme.

`NowAndNext::of()` donne à chaque salle sa présentation en cours — celle qui a commencé en dernier quand deux se
chevauchent — et la prochaine à commencer ; `Programme::nextChangeAfter()` le prochain instant où une présentation
commence ou finit.

## Les postes et leur couverture

Un `Post` est une place à combler pendant un quart : son titre, sa fenêtre, ses places, celles comblées, s'il est
critique, son lieu, et les noms qu'un écran peut montrer.

```php
use Phil\DigitalSignage\Coverage\CoverageBoard;
use Phil\DigitalSignage\Coverage\Post;

$door = new Post('door', 'Door', $from, $until, capacity: 3, filled: 2, critical: true, location: 'Main entrance');

$coverage = CoverageBoard::at($posts, $now, lookAheadMinutes: 60);
$coverage->underWay;   // the posts under way, by start
$coverage->missing;    // those that lack volunteers, under way or about to start, critical first
```

Un poste est comblé, en manque de bénévoles, ou critique quand il manque de bénévoles et qu'il est marqué critique.

Depuis phil/shifts, `RosterPosts` lit chaque liste comme un poste : les places du quart, ses bénévoles confirmés, s'il
est critique. La réserve et les intéressés ne comblent aucune place. Les noms viennent de `VolunteerNames`, que
l'application implémente d'après le consentement de ses membres ; un bénévole pour qui elle répond `null` reste hors
de l'écran.

```php
use Phil\DigitalSignage\Shifts\RosterPosts;

$posts = new RosterPosts($volunteerNames)->posts($rosters);
```

## Les annonces

```php
use Phil\DigitalSignage\Announcement\Announcement;
use Phil\DigitalSignage\Announcement\Priority;

new Announcement('lunch', 'Lunch is served in the hall', Priority::Normal, $from, $until, ['hall', 'desk']);
new Announcement('fire', 'Leave the building by the nearest exit', Priority::Urgent);
```

Une annonce tient en 280 caractères sur une ligne, et se montre depuis son début, si elle en a un, jusqu'à sa fin, si
elle en a une, sur les écrans qu'elle nomme, ou sur tous. `AnnouncementBoard::shownAt()` ordonne celles d'un écran :
les urgentes d'abord, puis les plus récentes. Une annonce urgente prend tout l'écran sur chaque écran qu'elle vise,
même un écran sans zone d'annonces.

## Un écran et son instantané

```php
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\ScreenComposer;
use Phil\DigitalSignage\Screen\Zone;

$hall = new Screen('hall', 'Hall', [Zone::Clock, Zone::Programme, Zone::Announcements], [], 'America/Toronto');
$desk = new Screen('desk', 'Volunteers', [Zone::Clock, Zone::MissingShifts, Zone::OnDuty], [], 'America/Toronto', 90);
$roomA = new Screen('room-a', 'Room A', [Zone::Programme, Zone::Clock], ['Room A']);

$composer = new ScreenComposer($clock, $programmeSource, $postSource, $announcementSource);
$snapshot = $composer->compose($hall);
```

L'identifiant d'un écran, en lettres minuscules, chiffres et tirets, nomme sa page et son sujet. Ses zones sont
dessinées dans son ordre ; il suit les salles qu'il liste, ou toutes ; son horloge est dans son fuseau horaire ; il
cherche les postes à combler jusqu'à 720 minutes à l'avance, 60 par défaut.

Le compositeur ne demande que les sources dont les zones de l'écran ont besoin, et les annonces pour chaque écran.
L'instantané contient ce que l'écran montre, l'instant où il a été fait, son `refreshAt` — le premier changement qu'il
connaît, ou cinq minutes plus tard — et une `version`, le SHA-256 de ce qu'il montre : deux instantanés au même
contenu ont la même version. `toArray()` donne ses valeurs JSON, pour un point d'accès de données.

## La page

`ScreenPage::render()` écrit le `<main>` de la page de l'écran, chaque texte échappé, pour le gabarit plein écran de
l'application.

```php
use Phil\DigitalSignage\Rendering\ScreenPage;
use Phil\DigitalSignage\Rendering\ScreenTexts;

$page = new ScreenPage(new ScreenTexts(
    language: 'fr',
    programme: 'En cours et à suivre',
    lastUpdated: 'Hors ligne — mis à jour à {time}',
    // ...
));

echo $page->render($snapshot, $updates->subscribeUrl($hall));
```

`ScreenTexts` contient les mots, en anglais par défaut, et le format de date PHP des heures, `H:i` par défaut ;
l'application passe ceux de son traducteur. Chaque zone est une `<section>` de classe `phil-signage-zone--<zone>` ;
les postes portent `phil-signage-post--filled`, `--missing` ou `--critical`. La feuille de style est celle de
l'application.

Le contrôleur recharge la page quand l'instantané arrive à échéance, jamais moins d'une seconde après et au moins
toutes les cinq minutes, et quand une mise à jour annonce une autre version. Il fait avancer l'horloge chaque seconde
dans le fuseau de l'écran. Dès que la page qu'il montre a plus de deux minutes — le réseau tombé, le service worker
répondant avec la dernière page —, il affiche le texte `lastUpdated` avec l'heure de cette page, et réessaie après
15 secondes, puis 30, jusqu'à cinq minutes.

## Les mises à jour

```php
use Phil\DigitalSignage\Mercure\MercureScreenUpdates;
use Phil\DigitalSignage\Screen\ScreenBroadcaster;

$updates = new MercureScreenUpdates($hub, 'https://example.com/screens/{id}');
$broadcaster = new ScreenBroadcaster($composer, $updates);

$broadcaster->broadcast($screens);   // every minute from the scheduler, and after a change
```

`ScreenBroadcaster` compose chaque écran et ne le prévient que quand sa version a changé depuis son dernier avis. La
mise à jour est publique et ne porte que la version et l'heure de rafraîchissement : l'écran recharge sa page par HTTP,
où s'appliquent les règles d'accès de l'application. `subscribeUrl()` donne l'adresse dans la version du protocole
réglée pour le hub : `match` pour Mercure 1.0, `topic` pour un hub 0.x.
