# Usage

## Declaring the fields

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

The first name is the one your code reads, in lower-case letters, digits and `_`; those of `named()` are other names
people may type, in any language. `spelled()` does the same for the values of a choice. `single()` makes an option:
one value, given once, never excluded.

Declare only the fields a person may filter on. A field left out cannot be reached from the search box.

## Reading a query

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

The second argument is the present instant in the person's time zone: late in the evening in Montréal, `today` is not
yet the next day. Without it, `today` is reported as no date.

`selection()` gathers all the filters on a field. A document answers when it has every value of `all`, at least one of
each list of `any`, and none of `none`. For a field a document has only once, such as a type, `type:page type:chapter`
finds nothing: people type `type:page,chapter`.

`texts()` gives the words and phrases, those excluded among them. For an engine that knows only words, `plainText()`
gives them without quotation marks and without those excluded.

A query that only excludes finds nearly everything: `onlyExcludes()` tells, for engines that refuse it.

## Accents

Every text kept has its accents in one code point when there is one (NFC), and so do the names and choices you declare:
`TextValue::$text`, `Text::$text`, `Label::$value` and `Field::choices()` never hold “é” in two. Compare them with texts
stored in the same form: normalize yours when you save them, with `Normalizer::normalize()`.

Only what is kept changes. The place and the text of a problem are those of the text as it was typed. The bound on a
value counts the characters kept, and the bound on the whole text those typed.

## Keeping it safe

- **It is a wish, not a right.** Add your own conditions on what a person may see, whatever they typed. A filter that
  could not be read is left out, and the search then finds more, not less.
- **Values are typed by people.** Bind them as parameters, and escape `%` and `_` in a `LIKE`. Escape everything you
  show.
- **A name such as `author:me` means nothing here**: give it its sense when you read the value.

## Showing the problems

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

Keep the typed text in the box, and show the results found anyway. `isComplete()` tells whether something was left
out; a remark, such as a quotation mark never closed, leaves out nothing. A query has 20 problems at most, and past
them `isComplete()` stays right. Show the first ones only, five here.

To put the caret on a mistake, give the browser `utf16Offset` and `utf16Length`:

```js
input.setSelectionRange(span.utf16Offset, span.utf16Offset + span.utf16Length);
```

A browser submits exactly what is in the box, so read it before you trim it: spaces removed at the start would move
every place.

## Links that change a query

```php
foreach ($query->filters() as $filter) {
    $link = '?'.http_build_query(['q' => (string) $query->without($filter)]);
}
```

`with()` adds a clause, a `Filter`, a `Label`, `Text::word()` or `Text::phrase()`; an option replaces the one already
given. Written back and read again, a query asks the same, with fields under their first names, as long as it fits the
limits: the text written may be longer than the one typed. A relative date is written as the day it was: to save a
search, keep the text as it was typed.

## Bounds

```php
use Phil\SearchQuery\ParserLimits;

$parser = new QueryParser($syntax, new ParserLimits(characters: 1000, clauses: 40));
```

| Bound | Default | At most |
|---|---|---|
| Characters of a text | 500 | 2,000 |
| Words, phrases, filters and labels | 20 | 100 |
| Values of a filter | 20 | 100 |
| Characters of a word, a phrase or a value | 100 | 500 |

Two bounds never change: a query has 20 problems at most (`ParserLimits::PROBLEMS`), and the first five unknown names of
a text are compared with your fields to suggest one (`ParserLimits::SUGGESTIONS`).

Give signed-in members larger bounds than visitors if you wish: each clause is work for your search engine. A bound on
one search does not limit how often people search; a rate limiter does.
