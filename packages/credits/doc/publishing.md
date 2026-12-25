# Publishing credits

Every form takes its words from `Terms`: `Terms::forLocale('fr_CA')` for English and French locales, or a `Terms` built
with the words of another language.

## The HTML page

```php
use Phil\Credits\Export\HtmlCredits;
use Phil\Credits\Terms;

$html = new HtmlCredits(Terms::forLocale($locale), headingLevel: 2, idPrefix: 'credits')->render($credits);
```

In a Twig template, print it with the `raw` filter: every text in it is already escaped.

The page has a heading and a list for each group, then the works used, the use of generative AI and the rights; a group
without credits is left out. For assistive technologies:

- the headings start at the level you give, 2 to 6, one below the title of the page;
- a text shown in another language than the page carries its `lang`;
- a name or a rights holder written in another direction does not disturb the text around it;
- each list keeps its role when a style removes its markers.

The library gives no style. Links need one that does not rely on color alone. The classes are `phil-credits`,
`phil-credits-name`, `phil-credits-roles`, `phil-credits-note`, `phil-credits-rights` and `phil-credits-changes`. The id
of a group's heading is `credits-group-writing`: the prefix, `group` and the id of the group.

## EPUB

```php
use Phil\Credits\Export\{EpubCreator, EpubCredits};
use Phil\Epub\Creator;

$creator = static fn (EpubCreator $one): Creator => new Creator($one->name, $one->role(), $one->fileAs);

$creators = array_map($creator, EpubCredits::creators($credits));
$contributors = array_map($creator, EpubCredits::contributors($credits));
$rights = $credits->rights->text(Terms::forLocale('en'));
```

Give the three to the `Metadata` of `phil/epub`. Authors and creators are the creators of the book; everyone else who
has a role is a contributor, and people thanked without one are only on the page. Each person is in one list only.
`roles` holds all their codes; `phil/epub` writes one, the first.

Another choice of creators, for a comic book for example:

```php
EpubCredits::creators($credits, [Relator::Author, Relator::Artist]);
```

`contributors()`, `PdfCredits::author()` and `SchemaOrgCredits::properties()` take the same list: give it to all of them.

## PDF

The information of a PDF has one author and no other role:

```php
use Phil\Credits\Export\PdfCredits;
use Phil\PagedMedia\Pdf\Metadata;

$metadata = new Metadata(title: 'The Northern Coast', author: PdfCredits::author($credits));
```

The names are separated by semicolons, and the author is `null` when the credits have no creator. Print the page of
credits in the document itself for the other roles.

## schema.org

```php
use Phil\Credits\Export\SchemaOrgCredits;
use Phil\StructuredData\Type\CreativeWork;

$work = CreativeWork::of('The Northern Coast', type: 'Book')
    ->withProperties(SchemaOrgCredits::properties($credits, Terms::forLocale('en')));
```

| Credit | Property |
|---|---|
| Author, creator, translator, publisher, producer, sponsor, funder | The property of that name |
| Editor | `editor` for a person |
| Any other role, and an editor that is an organization | `contributor`, through a `Role` with its `roleName` |
| A named role with a nearest code | The property of that code, through a `Role` with its `roleName` |
| The rights of the work | `copyrightNotice`, `copyrightYear`, and `license` when it has an address |
| Works used | `hasPart`, each with its `creditText` and its own rights |

Rights to confirm write no licence. People thanked without a role are only on the page.

## Storing

```php
use Phil\Credits\Format\CreditsJson;

$json = CreditsJson::encode($credits);
$credits = CreditsJson::decode($json);
```

Keep the JSON in a column beside the work. Reading is strict: an unknown key, a wrong type or a broken rule throws
`InvalidCredits` with its place, such as `groups[2].credits[0].name`. The text is 16 MiB at most, checked before it is
parsed.

The credits hold names: personal data. Remove or correct a name when the person asks for it, in the stored form and in
the files already made from it:

```php
use Phil\Credits\Contributor;

$credits = $credits->withoutContributor(Contributor::person('Kim Merci'));
```

It removes every line of that name; give the page of the person to spare a namesake who has another one. A name written
in a credit line, a note or a rights holder stays: change those too.
