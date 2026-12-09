<!-- phil-dev source-sha256=471edfcfebd3c7eecd562c75f2c8e8192a1edde6808a5fbd93f7126149be416b -->
# Dates

Une `FuzzyDate` est une date connue au siècle, à la décennie, à l'année, au mois, au jour ou à la minute, qui peut être
approximative, au plus tard ou au plus tôt. Elle ne porte aucun fuseau horaire : elle s'écrit comme elle a été vécue.

## La notation

Son texte est proche d'EDTF, le format de date et d'heure étendu d'ISO 8601-2 :

| Texte | Signifie |
|---|---|
| `1820` | L'année 1820 |
| `1820-05` | Mai 1820 |
| `1820-05-14` | Le 14 mai 1820 |
| `1820-05-14T09:30` | Le 14 mai 1820 à 9 h 30 |
| `182X` | Les années 1820, de 1820 à 1829 |
| `18XX` | Les années 1800 à 1899 |
| `1820~` | Vers 1820 |
| `..1820` | En 1820 ou avant |
| `1820..` | En 1820 ou après |
| `-0043-03-15` | Le 15 mars 44 av. J.-C. |

Les années vont de -9999 à 9999, écrites sur quatre chiffres, et se comptent comme le font les astronomes : l'année
`0000` est l'an 1 av. J.-C., l'année `-0001` l'an 2 av. J.-C. Le calendrier est le grégorien proleptique, avant 1582
aussi. Une date a au plus un qualificatif : `~`, `..` devant ou `..` derrière. Une décennie ou un siècle commence à
l'année 0 ou après.

```php
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\Precision;
use Phil\TimelineBundle\Domain\Qualifier;

$date = FuzzyDate::parse('1820~');
$same = FuzzyDate::of(1820, qualifier: Qualifier::Circa);
$decade = FuzzyDate::decade(1827);                          // 182X
$day = FuzzyDate::fromDateTime($event->startsAt(), Precision::Day);

$date->toString();          // '1820~', which parse() reads back to the same date
$date->machineReadable();   // '1820', for the attribute datetime of an HTML time
```

`parse()` refuse tout le reste avec `InvalidDate` : un mois ou un jour qui n'existe pas, le 29 février d'une année
commune, une heure sans sa minute, des espaces autour du texte, deux qualificatifs, `-0000`. `machineReadable()` rend
null pour une décennie, un siècle et une année avant l'an 1, que HTML ne sait pas dire.

## L'ordre sur une ligne du temps

Une date couvre des minutes, de sa première à sa dernière : `1820` couvre l'année entière, `182X` dix ans.
`compare()` ordonne deux dates :

1. par la minute où chacune se range : sa première minute, ou la minute qui suit sa dernière quand elle veut dire « au
   plus tôt » ;
2. puis « au plus tard » d'abord et « au plus tôt » en dernier ;
3. puis la plus grossière d'abord, pour que « 1820 » ouvre les jours de 1820.

```text
1819-12-31T23:59, ..1820, 182X, 1820, 1820~, 1820-01, 1820-01-01, 1820-05-14, 1821-01-01, 1820..
```

« Vers 1820 » se range avec 1820. « En 1820 ou après » se range à la première minute de 1821, après les dates de 1821
qui commencent à ce moment. Une entrée qui a une fin prend l'ordre de son début.

## La façon de dire une date

`DateWriter` dit une date comme un lecteur la dirait, dans une langue : les mois et l'ordre des parties viennent d'ICU,
les mots autour viennent des textes du bundle, en anglais et en français.

| Texte | Anglais | Français |
|---|---|---|
| `1820-05-14` | May 14, 1820 | 14 mai 1820 |
| `182X` | 1820s | années 1820 |
| `18XX` | 19th century | 19e siècle |
| `1820~` | c. 1820 | vers 1820 |
| `..1820-05` | before May 1820 | avant mai 1820 |
| `-0043-03-15` | March 15, 44 BCE | 15 mars 44 av. J.-C. |

Un siècle écrit `18XX` se dit comme le siècle auquel appartient la plupart de ses années, « 19e siècle », comme on le
dit couramment. Un intervalle se dit de son début à sa fin, ou depuis son début quand il n'a pas encore de fin :
« 1994 au 1999 », « depuis 2020 ».

```php
use Phil\TimelineBundle\Application\DateWriter;

$writer->write(FuzzyDate::parse('1820~'), 'fr');                         // 'vers 1820'
$writer->span(FuzzyDate::parse('1994'), FuzzyDate::parse('1999'));       // '1994 to 1999'
```

Sans langue donnée, l'outil prend celle du traducteur, sinon l'anglais. Sans traducteur, les textes viennent du
catalogue du bundle pour la langue demandée, l'anglais quand il n'en a pas.
