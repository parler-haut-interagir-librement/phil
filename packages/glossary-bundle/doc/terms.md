# Terms

A term is a `GlossaryEntry` kept in a scope, a `GlossaryScope`: a glossary key and a locale. A site keeps one glossary
per locale, and may keep several, as `default` and `rules`.

```php
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;

$entry = GlossaryEntry::create(
    slug: null,                         // derived from the label when null: "isbn"
    label: 'ISBN',                      // the spelling the glossary keeps
    definition: 'The identifier of a book.',
    forms: ['ISBNs'],                   // other spellings that link to the term
    discouraged: ['Isbn'],              // spellings corrected into the label
    expansion: 'International Standard Book Number',
    caseSensitive: false,
    autoLink: true,
    locale: 'en',                       // the locale the slug is derived in
);
```

## What a term holds

| Part | Rule |
|---|---|
| Slug | The anchor of the term on the glossary page and its key in its scope: a lowercase ASCII letter or digit, then up to 99 lowercase letters, digits or `-`. Derived from the label, its letters folded to ASCII, when not given: `Société d’État` gives `societe-d-etat`. |
| Label | The spelling the glossary keeps, shown on the page and linked like any other spelling. |
| Definition | Plain text, 1 to 10,000 characters. The page escapes it, keeps its line breaks and links the other terms it names. |
| Other spellings | Synonyms, plurals, abbreviations — up to 50. A spelling repeated, or the label repeated, is kept once. |
| Spellings to correct | Up to 50, each compared as written. A spelling cannot both link and be corrected. |
| Expansion | The words of an abbreviation, rendered as the `title` of an `<abbr>`. |
| Case | Whether the linked spellings compare their case: `NASA` links while `nasa` does not. |
| Linking on its own | A term that does not link on its own is shown on the page and linked by `glossary_term()` only. |

A spelling holds 1 to 120 characters, valid UTF-8, no control nor invisible formatting character; its runs of white
space become one space, and it is composed (NFC). Breaking any rule throws
`InvalidTerm`, whose message says which.

## Writing terms

`Phil\GlossaryBundle\Application\Terms` writes the terms, then has the glossary forget the scope it changed:

```php
$term = $terms->define($scope, $entry);                 // defines the slug, or revises it
$term = $terms->revise($scope, 'isbn', $renamedEntry);   // may change the slug
$removed = $terms->remove($scope, 'isbn');               // false when there was none
```

A scope holds up to 10,000 terms. Renaming a term onto the slug of another one of its scope is refused.

The entity is an ordinary Doctrine entity: an administration page may write it through the entity manager, as
`$term->revise($entry, $now)` then `flush()`. The bundle hears the change and has the glossary forget the scope.

## Conflicts

Two terms that link from the same spelling get in each other's way: only the first by slug receives the links. So does
a spelling one term corrects that another links from. `Glossary::conflicts($scope)` lists them, and so does the
command:

```sh
php bin/console phil:glossary:audit fr --glossary=rules
```

It prints each spelling, the kind of conflict — `shared_spelling` or `corrected_spelling_links` — and the slugs of
the terms, and fails when there is one, for a check before a deployment.
