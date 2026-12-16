<!-- phil-dev source-sha256=760b75d3e7bec1154c9fd6f324c25093a0e133dd16a4e9cad36bdba19d346a7e -->
<!-- phil-dev source-sha256=0 -->
# Utilisation

## Lire un texte

`DateReader::read()` prend le texte et un `ReadingContext` : le moment de référence à partir duquel le texte est lu,
le fuseau où tombent ses dates, l'étiquette de langue de la personne, et si une date incomplète penche vers l'avenir
ou vers le passé.

```php
use Phil\NaturalDates\{DateReader, Preference, ReadingContext};

$timezone = new DateTimeZone('America/Toronto');
$context = new ReadingContext(new DateTimeImmutable('2026-11-12 15:30', $timezone), $timezone, 'fr-CA');
$reader = new DateReader();

$reading = $reader->read('jeudi prochain 19 h', $context);
$reading->start;            // 2026-11-19 19:00 in Toronto
$reading->end;              // 2026-11-19 19:01: the end is exclusive
$reading->precision;        // Precision::Minute
```

La bibliothèque ne lit aucune horloge : donnez-lui le moment où la personne a écrit le texte, dans le fuseau de
l'événement ou du compte. Un formulaire sur un événement passé — une partie jouée, une dépense — passe
`Preference::Past`, pour que « samedi » soit samedi dernier et « le 20 », le dernier 20 du mois.

La langue est la sous-étiquette principale de l'étiquette donnée, « fr » pour « fr-CA ». Le français et l'anglais sont
lus par défaut ; un `DateReader` construit avec d'autres langues ne lit que celles-là.

## Une date imprécise reste une période

Un texte nomme ce qu'il nomme, et rien de plus :

| Texte | Début | Fin | Précision |
|---|---|---|---|
| « demain » | 13 novembre, 0 h | 14 novembre, 0 h | `Day` |
| « demain soir » | 13 novembre, 17 h | 14 novembre, 0 h | `PartOfDay` |
| « la semaine prochaine » | lundi 16 novembre | lundi 23 novembre | `Week` |
| « fin novembre » | 21 novembre | 1er décembre | `Days` |
| « au printemps » | 1er mars 2027 | 1er juin 2027 | `Season` |
| « du 14 au 16 novembre » | 14 novembre | 17 novembre | `Day`, un intervalle |

`isMoment()` distingue un moment d'une période. `moment()` refuse une période avec `ImpreciseDate` : un rendez-vous a
besoin d'un jour et d'une heure, et on les demande à la personne. `withDay()` resserre une période à un jour qu'elle
contient, et `withTime()` resserre un jour ou un moment de la journée à une heure qu'il contient ; les deux refusent un
choix hors de la lecture avec `InvalidChoice`.

Les saisons sont météorologiques, comme dans l'hémisphère nord : l'hiver va de décembre à février, et il est nommé par
ses deux années. Les semaines commencent le lundi. « Jeudi prochain » est le prochain jeudi après aujourd'hui.

## Un texte refusé

Un texte que la bibliothèque ne sait pas lire est refusé avec `UnreadableDate` : son `problem` dit pourquoi, et son
`fragment` nomme le mot en cause quand il y en a un.

```php
try {
    $reader->read('demain à 19 h à 20 h', $context);
} catch (UnreadableDate $unreadable) {
    $unreadable->problem;   // Problem::Contradiction
    $unreadable->fragment;  // "20 h"
}
```

Les raisons sont un texte vide, un texte de plus de 200 caractères ou qui n'est pas en UTF-8, un mot inconnu, un mot
mal placé, une partie nommée deux fois, une date ou une heure qui n'existe pas, un jour de la semaine qui n'est pas
celui de la date, une heure sans jour pour une période, un intervalle qui finit avant de commencer, une année hors de
1000 à 9999, et un texte qui ne nomme aucune date.

## La question, puis la confirmation

Montrez la question à la personne, et gardez l'empreinte de la lecture avec elle, dans le formulaire :

```php
$reading->question();       // "Jeudi 19 novembre, 19 h 00 ?"
$reading->fingerprint();    // a hidden field of the form
```

Quand elle confirme, relisez le texte à partir du même contexte et confirmez-le avec l'empreinte renvoyée. Une lecture
qui diffère de celle qui a été montrée — un autre moment de référence, un autre jour passé minuit, un texte modifié —
est refusée avec `StaleConfirmation`, et la question est posée de nouveau.

```php
$confirmed = $reader->read($text, $context)->confirm($fingerprint);
```

La question nomme l'année seulement quand ce n'est pas celle de la référence, et un intervalle qui chevauche deux mois
les nomme tous les deux.

## Enregistrer une date confirmée

`ConfirmedDate::toArray()` donne le texte écrit, le début et la fin en ISO 8601 avec leur décalage, le fuseau, la
précision et s'il s'agit d'un intervalle. `ConfirmedDate::fromArray()` le relit et refuse toute autre forme avec
`InvalidStoredDate`, qui nomme la clé en cause.
