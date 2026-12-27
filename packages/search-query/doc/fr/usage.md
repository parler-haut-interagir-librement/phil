<!-- phil-dev source-sha256=ce59fd01338b7e0f1dfcbc4510011d4576f9be8feab21580c7faf09706e51ba1 -->
# Utilisation

## Déclarer les champs

```php
use Phil\SearchQuery\Field;
use Phil\SearchQuery\QueryParser;
use Phil\SearchQuery\Syntax;

$parser = new QueryParser(new Syntax([
    Field::text('tag')->named('étiquette'),
    Field::choice('type', ['page', 'chapter'])->spelled(['chapitre' => 'chapter']),
    Field::flag('solo'),
    Field::number('price')->named('prix'),
    Field::date('date'),
    Field::path('in')->named('dans'),
    Field::choice('sort', ['date', 'title'])->single(),
], labels: true));
```

Le premier nom est celui que lit votre code, en lettres minuscules, chiffres et `_` ; ceux de `named()` sont d'autres
noms que les gens peuvent taper, dans toutes les langues. `spelled()` fait de même pour les valeurs d'un choix.
`single()` en fait une option : une valeur, donnée une fois, jamais exclue.

Ne déclarez que les champs sur lesquels une personne peut filtrer. Un champ omis ne peut pas être atteint depuis la
boîte de recherche.

## Lire une requête

```php
use Phil\SearchQuery\Value\DateRange;
use Phil\SearchQuery\Value\TextValue;

$query = $parser->parse($typed, new DateTimeImmutable('now', $personTimeZone));

foreach ($query->selection('date')->all as $range) {
    if ($range instanceof DateRange) {
        $from = $range->startsAt($personTimeZone);    // included, or null
        $before = $range->endsBefore($personTimeZone); // excluded, or null
    }
}

$sort = $query->option('sort');
$order = $sort instanceof TextValue ? $sort->text : 'date';
```

Le deuxième argument est l'instant présent dans le fuseau horaire de la personne : tard le soir à Montréal, `today`
n'est pas encore le lendemain. Sans lui, `today` est signalé comme n'étant pas une date.

`selection()` rassemble tous les filtres d'un champ. Un document répond quand il a chaque valeur de `all`, au moins
une de chaque liste de `any`, et aucune de `none`. Pour un champ qu'un document n'a qu'une fois, comme un type,
`type:page type:chapter` ne trouve rien : les gens tapent `type:page,chapter`.

`texts()` donne les mots et les phrases, y compris ceux qui sont exclus. Pour un moteur qui ne connaît que des mots,
`plainText()` les donne sans guillemets et sans ceux qui sont exclus.

Une requête qui ne fait qu'exclure trouve presque tout : `onlyExcludes()` le dit, pour les moteurs qui la refusent.

## Accents

Chaque texte gardé a ses accents en un seul point de code quand il en existe un (NFC), comme les noms et les choix que
vous déclarez : `TextValue::$text`, `Text::$text`, `Label::$value` et `Field::choices()` ne contiennent jamais « é » en
deux. Comparez-les à des textes conservés sous la même forme : normalisez les vôtres en les enregistrant, avec
`Normalizer::normalize()`.

Seul ce qui est gardé change. La place et le texte d'un problème sont ceux du texte tel qu'il a été tapé. La borne d'une
valeur compte les caractères gardés, et celle du texte entier, les caractères tapés.

## Rester en sécurité

- **C'est un souhait, pas un droit.** Ajoutez vos propres conditions sur ce qu'une personne peut voir, peu importe ce
  qu'elle a tapé. Un filtre qui n'a pas pu être lu est laissé de côté, et la recherche trouve alors plus, pas moins.
- **Les valeurs sont tapées par des gens.** Liez-les comme paramètres, et échappez `%` et `_` dans un `LIKE`. Échappez
  tout ce que vous montrez.
- **Un nom comme `author:me` ne veut rien dire ici** : donnez-lui son sens quand vous lisez la valeur.

## Montrer les problèmes

```twig
<form role="search">
    <label for="q">Search</label>
    <input type="search" id="q" name="q" value="{{ typed }}"{% if query.problems %} aria-describedby="q-problems"{% endif %}>
    {% if query.problems %}
        <ul id="q-problems">
            {% for problem in query.problems|slice(0, 5) %}
                <li>{{ problem.kind.value|trans(problem.parameters, 'phil_search_query') }}</li>
            {% endfor %}
        </ul>
    {% endif %}
</form>
```

Gardez le texte tapé dans la boîte, et montrez quand même les résultats trouvés. `isComplete()` dit si quelque chose a
été laissé de côté ; une remarque, comme un guillemet jamais fermé, ne laisse rien de côté. Une requête a au plus
20 problèmes, et au-delà `isComplete()` reste juste. Ne montrez que les premiers, cinq ici.

Pour mettre le curseur sur une erreur, donnez au navigateur `utf16Offset` et `utf16Length` :

```js
input.setSelectionRange(span.utf16Offset, span.utf16Offset + span.utf16Length);
```

Un navigateur envoie exactement ce qui est dans la boîte : lisez-le avant d'en retirer les espaces, car des espaces
retirées au début déplaceraient toutes les places.

## Des liens qui changent une requête

```php
foreach ($query->filters() as $filter) {
    $link = '?'.http_build_query(['q' => (string) $query->without($filter)]);
}
```

`with()` ajoute une clause : un `Filter`, un `Label`, `Text::word()` ou `Text::phrase()` ; une option remplace celle
qui est déjà donnée. Réécrite puis relue, une requête demande la même chose, avec les champs sous leur premier nom, tant
qu'elle tient dans les bornes : le texte réécrit peut être plus long que le texte tapé. Une date relative est écrite
comme le jour qu'elle était : pour garder une recherche, gardez le texte tel qu'il a été tapé.

## Bornes

```php
use Phil\SearchQuery\ParserLimits;

$parser = new QueryParser($syntax, new ParserLimits(characters: 1000, clauses: 40));
```

| Borne | Par défaut | Au plus |
|---|---|---|
| Caractères d'un texte | 500 | 2 000 |
| Mots, phrases, filtres et étiquettes | 20 | 100 |
| Valeurs d'un filtre | 20 | 100 |
| Caractères d'un mot, d'une phrase ou d'une valeur | 100 | 500 |

Deux bornes ne changent jamais : une requête a au plus 20 problèmes (`ParserLimits::PROBLEMS`), et les cinq premiers
noms inconnus d'un texte sont comparés à vos champs pour en suggérer un (`ParserLimits::SUGGESTIONS`).

Donnez aux membres connectés des bornes plus larges qu'aux personnes de passage si vous le voulez : chaque clause est
du travail pour votre moteur de recherche. Une borne sur une recherche ne limite pas le nombre de recherches ; un
limiteur de débit le fait.
