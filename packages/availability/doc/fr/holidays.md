<!-- phil-dev source-sha256=2697b7577e73222cd99f369d2b047c0d9ae5e63d6027115c1c463013d6c18ad9 -->
# Jours fériés

Un `Holiday` a une clé, un nom, un premier jour et un nombre de jours. Un `HolidayCalendar` contient ceux d'une source ou
de plusieurs, 5000 au plus, et se donne à `ResourceAvailability`.

## D'un almanach

`phil/almanac` calcule les dates, sans réseau :

```php
use Phil\Almanac\Almanac;
use Phil\Almanac\Definition;
use Phil\Almanac\Rule\RuleParser;
use Phil\Availability\Holidays\AlmanacHolidays;
use Phil\Availability\Holidays\HolidayCalendar;

$zone = new DateTimeZone('America/Toronto');
$almanac = new Almanac([
    new Definition('canada-day', 'Canada Day', RuleParser::parse('07-01'), tags: ['closed']),
    new Definition('good-friday', 'Good Friday', RuleParser::parse('easter - 2 days'), tags: ['closed']),
], $zone);

$calendar = new HolidayCalendar(AlmanacHolidays::between($almanac, '2027-01-01', '2028-12-31', $zone, ['closed']));
```

## Jours fériés travaillés

Nommez dans `worked` les jours fériés où la ressource travaille, par leur clé ou par leur nom :

```php
$calendar = new HolidayCalendar($holidays, worked: ['good-friday', 'Remembrance Day']);
```

Un flux donne souvent une autre clé au même jour férié chaque année : son nom vaut d'une année à l'autre.

## D'un flux

`FeedRefresher` relit les flux et enregistre un `FeedState` pour chacun, par le port `FeedStateStore` :

```php
use Phil\Availability\Holidays\DailyRefresh;
use Phil\Availability\Holidays\FeedRefresher;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\Holidays\HolidayFeed;

$refresher = new FeedRefresher($source, $states, $clock, new DailyRefresh(4, 30, new DateTimeZone('America/Toronto')));
$refresher->refreshDue([new HolidayFeed('holidays-ca', $address)]);

$calendar = new HolidayCalendar($states->load('holidays-ca')?->holidays ?? []);
```

Lancez `refreshDue()` souvent, toutes les quinze minutes par exemple : `DailyRefresh` laisse lire un flux une fois par
jour, après son heure. Un flux en échec est relu après `retryMinutes`, 60 par défaut.

- **Un échec garde les derniers jours fériés lus.** `isFailing()`, `failure`, `failures` et `succeededAt` disent quoi
  montrer à un administrateur.
- **Un flux sans jour férié est un échec.** Un calendrier vidé par erreur n'ouvre pas tous les jours fériés. Pour ne plus
  employer un flux, cessez de lire son état.
- Chaque lecture garde les jours fériés de 31 jours avant aujourd'hui à 731 jours après. Augmentez `ahead` si les
  réservations se prennent plus loin.

`toArray()` donne un état en valeurs simples, à garder en JSON, et `fromArray()` le relit, vérifié.

L'adresse d'un calendrier privé porte son secret. Gardez-la comme un mot de passe : ni l'état ni un message de la
bibliothèque ne la contient.

## Lire une adresse iCalendar

`CalendarImportHolidays` lit un flux avec `phil/calendar-import`, que vous installez à côté de la bibliothèque. Il refuse
les réseaux privés, borne le temps et les octets d'une lecture, et vérifie le texte :

```php
use Phil\Availability\Holidays\CalendarImportHolidays;
use Phil\CalendarImport\Source\IcsUrlSource;

$source = new CalendarImportHolidays(IcsUrlSource::create(), new DateTimeZone('America/Toronto'));
```

- **Seuls les événements d'une journée entière sont des jours fériés.** Ceux qui ont une heure, n'ont pas de nom ou
  durent plus d'un an sont laissés de côté.
- **Le fuseau horaire est celui d'un calendrier qui n'en nomme aucun.** Il compte pour les flux, dont ceux d'Outlook, qui
  écrivent la fin d'un jour férié répété comme une heure en UTC plutôt que comme un jour.
- **Un échec dit son genre, jamais l'adresse.** `FeedState::$failure` contient alors une valeur de `FeedProblem` :

```php
use Phil\Availability\Holidays\FeedProblem;

$message = null === $state->failure ? null : match (FeedProblem::of($state->failure)) {
    FeedProblem::Address => 'The address is not one that can be read.',
    FeedProblem::Unreachable => 'The calendar did not answer.',
    FeedProblem::Status => 'The calendar answered with an error.',
    FeedProblem::Refused => 'The address leads to a private network, or redirects.',
    FeedProblem::TooLarge => 'The calendar is too large.',
    FeedProblem::Invalid => 'The answer is not a calendar.',
    FeedProblem::Other => 'The calendar gives no holiday for the period read.',
};
```

Pour lire un autre format, implémentez le port `HolidaySource`.

`HolidayExpander` étale les événements sur la période lue : règles, dates ajoutées et retirées, occurrences déplacées ou
annulées. Le rafraîchissement l'appelle ; une source donne les événements comme le flux les écrit.
