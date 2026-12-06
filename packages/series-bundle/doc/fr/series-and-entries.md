<!-- phil-dev source-sha256=72b03854ea6fcb692b901cd6f17a3d4c5914fce6fe2bf2b1c5089345855c52b8 -->
# Séries et entrées

## Les cibles

Une entrée pointe une cible, telle que l'application la nomme : un type — `article`, `lesson`, `episode` — et un
identifiant dans ce type. Le bundle ne lit jamais la cible ; il garde le titre donné à l'entrée, pour la table des
matières, et l'application lui en donne un nouveau par `SeriesEntries::retitle()` quand la cible est renommée.

```php
use Phil\SeriesBundle\Domain\ValueObject\Target;

$target = new Target('lesson', '42'); // its key is "lesson:42"
```

Un type compte de 1 à 64 lettres ASCII minuscules, chiffres, `.`, `_` ou `-`, commençant par une lettre, jamais `:` ;
un identifiant, de 1 à 191 octets d'UTF-8 imprimable sans espaces. L'option `target_types` borne les types acceptés.

## Les séries

`SeriesCatalog` crée une série avec un titre, le rythme qu'elle annonce, et la façon d'ouvrir ses entrées :

```php
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\Enum\Unlock;

$series = $catalog->create('Linear algebra');                     // ongoing, no cadence, entries open by date
$course = $catalog->create('Week by week', 'P1W', Unlock::Drip, 'P1W');

$catalog->changeStatus($series->id(), SeriesStatus::Paused);      // dispatches SeriesStatusChanged
$catalog->announce($series->id(), 'P2W');                         // or null for none
$catalog->unlockBy($series->id(), Unlock::Sequential);
$catalog->remove($series->id());                                  // its seasons, entries and starts go with it
```

Une série est en cours, en pause ou terminée. Un rythme et un intervalle de compte-gouttes sont des durées ISO 8601 en
nombres entiers, comme `P1W`, `P1M` ou `PT12H`, d'une heure à 366 jours, mesurées depuis le 1er janvier 2000. Retirer
une série garde les lectures de ses cibles, que d'autres séries peuvent tenir.

## Les entrées et leur ordre

```php
$entry = $entries->add($series->id(), new Target('lesson', '1'), 'Vectors');
$entries->add($series->id(), new Target('lesson', '2'), 'Matrices', null, new DateTimeImmutable('2027-01-04 08:00'));

$entries->moveBefore($second->id(), $entry->id());
$entries->moveAfter($entry->id(), $third->id());
$entries->schedule($entry->id(), new DateTimeImmutable('2027-01-11 08:00')); // or null: open from the start
$entries->remove($entry->id());                                              // the entries after it move up
```

Une entrée s'ajoute à la fin de la série, ou d'une saison. Une cible paraît une fois dans une série —
`TargetNotAllowed` sinon — et dans autant de séries que l'application le veut, chacune avec sa place. L'ordre se dit par
avant et après, jamais par un numéro : les places vont de 1 sans trou, à travers les saisons, et sont renumérotées à
chaque déplacement et retrait. Une série tient 10 000 entrées au plus. `EntryAdded` est envoyé pour chaque entrée
ajoutée, pour que l'application avise les abonnés de la série.

## Les saisons

Une série peut avoir des saisons : parties, modules, volumes. Elle n'en a aucune, ou chacune de ses entrées est dans
l'une d'elles.

```php
$part1 = $seasons->add($series->id(), 'Basics');  // the first season takes the entries already there
$part2 = $seasons->add($series->id(), 'Advanced');

$entries->add($series->id(), new Target('lesson', '9'), 'Eigenvalues');           // at the end of the last season
$entries->add($series->id(), new Target('lesson', '3'), 'Bases', $part1->id());   // at the end of "Basics"
$entries->moveToSeason($entry->id(), $part2->id());
$seasons->moveBefore($part2->id(), $part1->id());                                 // its entries move with it
$seasons->remove($part2->id());                                                   // only when empty
```

Une entrée déplacée avant ou après une autre prend la saison de celle-ci. Une série tient 100 saisons au plus.

## La table des matières, précédent et suivant

```php
$contents = $navigation->tableOfContents($series->id());

foreach ($contents->seasons as $season) {
    foreach ($contents->entriesOf($season) as $entry) {
        // "Season {$season->position()}, episode {$contents->numberInSeason($entry)}: {$entry->title()}"
    }
}

$around = $navigation->neighbours($series->id(), new Target('lesson', '2')); // ->previous, ->current, ->next, ->total
$memberships = $navigation->entriesOf(new Target('lesson', '2'));          // its entry in every series
$expected = $navigation->nextExpected($series->id());
```

La prochaine entrée est attendue un rythme après la dernière entrée déjà parue — sa propre date, ou le jour de son
ajout sans date —, pour une série en cours qui annonce un rythme et a une entrée parue ; sinon `nextExpected()` répond
null.

## Les données structurées

`SeriesJsonLd` écrit les données structurées de schema.org, à partir d'adresses que l'application donne déjà analysées
en `Uri\WhatWg\Url` :

```php
use Uri\WhatWg\Url;

$data = $jsonLd->series($contents, new Url('https://example.org/series/algebra'), fn (Entry $entry): Url => $this->urlOf($entry));
$part = $jsonLd->partOf($series, new Url('https://example.org/series/algebra'), $entry); // isPartOf and position
```

La série est une `CreativeWorkSeries` dont `hasPart` liste, par position, les entrées déjà parues ; une entrée dont la
date est à venir est laissée de côté. L'application encode le tableau dans un élément
`<script type="application/ld+json">`.
