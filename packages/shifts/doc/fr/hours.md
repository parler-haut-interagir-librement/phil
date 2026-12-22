<!-- phil-dev source-sha256=428bac80be41e0b1af1c4a59c1ca3c84365ef882eb912583062ab7b00ecd3ca1 -->
# Heures, pointages et quarts accomplis

Ce qu'un bénévole a servi, c'est ce qu'imprime une attestation d'heures de bénévolat et ce que lit une récompense. Un
quart compte ses minutes ; quand un coordonnateur consigne les heures où un bénévole a pointé à l'arrivée et au départ,
les minutes pointées comptent à leur place. Les heures arrivent comme une horloge les affiche ; deux moments demandent
donc de l'attention : le quart de nuit qui finit après minuit, et l'heure que les horloges répètent à l'automne.

## Heures locales : l'heure répétée et l'heure sautée

`Hours\LocalTime::resolve()` change une date et une heure écrite `HH:MM` dans un fuseau en instant UTC. Quand on recule
l'heure — à Toronto le 2026-11-01, de 1 h à 2 h se vit deux fois —, une heure de cette plage nomme deux instants, et
`Hours\Occurrence` en choisit un : `Earlier` (−04:00, par défaut) ou `Later` (−05:00). Quand on avance l'heure, l'heure
sautée ne nomme aucun instant : une telle heure est refusée plutôt que déplacée, puisque personne n'a pointé à ce
moment.

```php
use Phil\Shifts\Hours\LocalTime;
use Phil\Shifts\Hours\Occurrence;

$toronto = new DateTimeZone('America/Toronto');

LocalTime::resolve('2026-11-01', '01:45', $toronto);                     // 05:45 UTC
LocalTime::resolve('2026-11-01', '01:45', $toronto, Occurrence::Later);  // 06:45 UTC
LocalTime::isRepeated('2026-11-01', '01:45', $toronto);                  // true
LocalTime::resolve('2026-03-08', '02:30', $toronto);                     // InvalidShift : sautée
```

`LocalTime::occurrenceOf()` dit de quelle occurrence est un instant, et `LocalTime::format()` l'écrit avec son
décalage — `2026-11-01 01:45 -05:00` —, pour qu'un relevé montre quel 1 h 45 a été retenu.

## Pointages

Un `Hours\Punch` est une période qu'un bénévole a servie sur un quart, de l'instant où il a pointé à l'arrivée à
l'instant où il a pointé au départ, tous deux en UTC. Ses minutes sont celles écoulées : une période qui traverse
l'heure répétée la compte, et une qui traverse l'heure sautée ne la compte pas. Elle dure de 1 à 1 440 minutes ; un
quart peut en avoir plusieurs, autour d'une pause.

`Punch::at()` en construit un à partir des heures qu'une horloge affichait :

- l'heure d'arrivée tombe le jour le plus proche de la plage du quart : sur un quart de 22 h à 2 h, 0 h 45 est le
  matin qui suit son début, et 21 h 45 le soir où il commence ;
- l'heure de départ tombe le premier jour qui la suit : 22 h à 2 h dure 4 heures.

```php
use Phil\Shifts\Hours\Punch;

// Un relais pendant le recul de l'heure : 1 h 15 avant, 1 h 45 après, 90 minutes servies.
$punch = Punch::at($relay, 'ada', $toronto, '01:15', '01:45', Occurrence::Earlier, Occurrence::Later);
$punch->minutes(); // 90

// La coordonnatrice corrige la fin pour le premier 1 h 45 : 30 minutes.
Punch::at($relay, 'ada', $toronto, '01:15', '01:45')->minutes(); // 30
```

`Punch::covered()` compte les minutes que couvre une liste de pointages, chaque minute une fois : deux pointages qui se
chevauchent ne comptent pas en double.

## Le relevé d'heures

`Hours\HoursReport::of()` lit les feuilles et les pointages d'un bénévole et donne les quarts terminés où il tenait une
place, en `Hours\ReportLine`, dans l'ordre où ils commencent :

- `serviceDate`, le jour où le quart a commencé dans le fuseau du relevé : le quart de nuit de 22 h à 2 h, et ses
  pointages après minuit, appartiennent au soir où il a commencé ;
- `scheduledMinutes`, ce que le quart compte ; `punchedMinutes`, ce que couvrent les pointages, null sans pointage ;
- `servedMinutes`, les minutes pointées s'il y en a, sinon celles prévues ; `weightedMinutes`, celles-ci pondérées par
  le poids du quart ;
- `punches`, dans l'ordre des arrivées.

Les totaux additionnent les lignes. Les jours `from` et `to`, inclus, bornent le relevé. Un pointage sur un quart où le
bénévole ne tenait pas de place, ou qui n'est pas terminé, n'est crédité de rien et figure dans `unmatched`, pour qu'un
coordonnateur y jette un œil.

```php
use Phil\Shifts\Hours\HoursReport;

$report = HoursReport::of('ada', $rosters, $punches, $toronto, $now, '2026-11-01', '2026-11-30');
$report->servedMinutes;
$report->weightedMinutes;
```

`ServedHours` reste ce que lit un répartiteur : les minutes détenues et les minutes que comptent les quarts, sans
pointage.

## Le quart accompli

`Event\ShiftCompleted` dit qu'un bénévole a servi un quart jusqu'à sa fin, avec les minutes servies — pointées, sinon
celles que compte le quart — et celles pondérées : ce que lit `tilttek/points` pour accorder des points.
`Hours\Completions::of()` en donne un pour chaque bénévole qui tenait une place une fois la plage du quart terminée, et
aucun avant ; celui qui les diffuse retient quels quarts l'ont été, pour que chacun le soit une fois. phil/shifts-bundle
le fait avec `phil:shifts:completions`.
