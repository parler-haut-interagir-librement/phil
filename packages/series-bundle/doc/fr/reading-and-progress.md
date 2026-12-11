<!-- phil-dev source-sha256=0637be7606490091282a2862427219ebea2542901fcd3cdfc0cb7343d36b8510 -->
# Lecture et progression

## Les lectures

```php
$reading->markRead($memberId, new Target('lesson', '42'));
```

Un membre lit une cible une fois : un second appel garde la première lecture. La lecture compte dans chaque série qui
tient la cible, et commence chacune d'elles pour le membre s'il ne l'avait pas commencée. Une cible qu'aucune série ne
tient est refusée par `TargetNotAllowed` : rien n'est gardé sans raison. Quand la lecture est la dernière entrée d'une
série que le membre n'avait pas lue, `SeriesFinished` est envoyé pour cette série, une fois la lecture sauvée.

Le bundle ne refuse pas la lecture d'une entrée verrouillée : l'application décide de ce qu'un membre peut ouvrir, avec
la progression ci-dessous et ses propres règles d'accès.

## La progression

```php
$progress = $reading->progress($memberId, $series->id());

$progress->percent();     // the share read, from 0 to 100, rounded down
$progress->next;          // the first open entry not read yet, or null
$progress->read;          // how many entries are read
$progress->total;
$progress->isFinished();
$progress->startedAt;     // when the member started, or null

foreach ($progress->entries as $item) {
    $item->state;         // EntryState::Read, Open or Locked
    $item->opensAt;       // when it opens, when that is known
    $item->readAt;
}
```

## Comment les entrées s'ouvrent

La date d'une entrée, quand elle en a une, s'applique toujours. En plus, une série ouvre ses entrées d'une de trois
façons :

| Façon | Une entrée s'ouvre |
|---|---|
| `Unlock::Open` | À sa propre date, ou tout de suite sans date. |
| `Unlock::Sequential` | Une fois que le membre a lu l'entrée d'avant ; la première entrée à sa propre date. |
| `Unlock::Drip` | n − 1 intervalles après le début de la série par le membre, pour l'entrée n. |

Un membre commence une série par `ReadingTracker::start()`, ou par sa première lecture d'une de ses entrées ; une série
commencée garde son premier jour. Avant que le membre commence, seule la première entrée d'un compte-gouttes est
ouverte. Les intervalles s'ajoutent au calendrier : avec `P1M`, une entrée s'ouvre le même jour de chaque mois, et avec
`P1D`, à la même heure chaque jour malgré un changement d'heure, dans le fuseau de la date de début telle que le magasin
la rend : UTC avec le magasin Doctrine, qui garde chaque instant en UTC.

Une entrée verrouillée dont la date n'est pas encore connue — en attente de l'entrée d'avant, ou du début du membre — a
un `opensAt` null.

## Avec les droits d'accès

Le bundle ordonne et ouvre ; il ne décide pas qui peut voir une série ni ce qu'un membre a payé. Une application qui
vend des cours vérifie ses propres droits d'accès — phil/content-access, par exemple — avant de montrer une entrée, et
l'état de l'entrée dans la progression du membre ensuite.

## Export et effacement

```php
$privacy->export($memberId); // ['starts' => [...], 'readings' => [...]], dates in ISO 8601
$privacy->forget($memberId); // removes every start and reading, in one transaction
```

Le paquet ne garde d'un membre que les séries qu'il a commencées et les cibles qu'il a lues. Un membre est un
identifiant stable, jamais une adresse courriel.

Avec phil/privacy-bundle installé, `SeriesPrivacy` répond pour le module `series` dans une demande d'accès ou
d'effacement, la personne concernée étant le membre : l'export liste ses débuts et ses lectures, l'effacement retire les
deux. Une personne qui ne peut pas être un membre, une adresse courriel par exemple, n'a rien ici.

## Abonnés

Avec phil/follow-bundle enregistré, `NotifySeriesFollowers` publie une activité `entry.added` sur la série, sujet
`phil_series.series` et l'identifiant de la série, à chaque `EntryAdded` ; follow-bundle avise ensuite chaque abonné
par phil/notifications-bundle, au niveau qu'il a choisi. L'activité prend l'identifiant `series-entry:` suivi de celui
de l'entrée, de sorte qu'un événement envoyé deux fois rejoint chaque abonné une seule fois. Les membres suivent une
série par `Follows::follow($member, new SubjectReference('phil_series.series', $seriesId))` ;
`followers.enabled: false` éteint l'avis.
