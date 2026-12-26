# Writing credits

`Credits` never changes: each method returns new credits. What breaks a rule throws `InvalidCredits`, whose `path` names
the place when the credits are read from their stored form.

## Contributors

```php
use Phil\Credits\Contributor;

$ann = Contributor::person('Ann Writer', sortName: 'Writer, Ann', url: 'https://ann.example/');
$sam = Contributor::person('Sam Essai');
$kim = Contributor::person('Kim Merci');
$studio = Contributor::organization('Studio Boréal');
```

The name is the one the person asks to be credited under, which may be a pen name. A contributor belongs to one work:
the library has no profile shared between works. An address is `http` or `https`, without a user name or a password.

The same person may be credited in several groups. The exports name them once, with all their roles: two credits are for
the same contributor when they have the same kind and the same name, unless their two pages differ.

## Roles

A role is a case of `Relator`, a code of the MARC vocabulary, or a named role with its own words:

```php
use Phil\Credits\{Credit, LocalizedText, Relator, Role};

$playtester = Role::named(LocalizedText::of(['en' => 'Playtester', 'fr' => 'Tests de jeu']));

Credit::of($ann, [Relator::Author, Relator::Cartographer]);
Credit::of($studio, [Relator::Publisher]);
Credit::of($sam, [$playtester], note: LocalizedText::of(['en' => 'chapters 1 to 3', 'fr' => 'chapitres 1 à 3']));
Credit::of($kim); // thanked, without a role
```

The second argument of `Role::named()` is the nearest MARC code, for EPUB, which takes only codes, for the author of the
PDF and for the property of schema.org. Leave it out when no code is right: none is better than a wrong one. The French
roles name the work done, « Illustration », rather than the person, so that none carries a gender: `Relator::Editor` is
« Direction éditoriale », and `Relator::EditorialDirector`, above it, « Direction éditoriale générale ».

A `LocalizedText` answers in the language asked, else in a shorter form of it, another region of it, English, or the
first of its languages in alphabetical order.

## Groups

```php
use Phil\Credits\{CreditGroup, Credits, LocalizedText, StandardGroup};

$credits = Credits::of()
    ->withGroup(CreditGroup::standard(StandardGroup::Writing, [Credit::of($ann, [Relator::Author])]))
    ->withGroup(CreditGroup::standard(StandardGroup::Playtesting, [Credit::of($sam, [$playtester])], showRoles: false))
    ->withGroup(CreditGroup::of('guild', LocalizedText::of(['en' => 'The guild', 'fr' => 'La guilde']), [Credit::of($kim)]));

$credits = $credits->withGroupOrder(['playtesting', 'writing', 'guild']);
```

Groups and credits stay in the order they are given. `withGroup()` replaces the group that has the same id, in its
place. `showRoles: false` hides the role of each line when the heading already says it; the exports still write it.

## Works used

An `Attribution` is a work of someone else: a photo, a font, a text. Its credit line is what its author asks to see,
and is enough to publish. Its rights are apart:

```php
use Phil\Credits\{Attribution, CreativeCommons, License, LocalizedText, Rights};

$credits = $credits
    ->withAttribution(Attribution::of('cover-photo', 'Photo: Léo Trait / Agence Nord'))
    ->withAttribution(Attribution::of(
        'map',
        'Map by Zoé Carte',
        Rights::licensed(License::creativeCommons(CreativeCommons::BySa), 'Zoé Carte', 2024),
        title: 'The Northern Coast',
        url: 'https://maps.example/north',
        changes: LocalizedText::of(['en' => 'cropped and recoloured', 'fr' => 'recadrée et recolorée']),
    ));

$credits->attributionsToConfirm(); // the cover photo
```

Without rights, an attribution is to confirm: the page says that its reuse terms are not stated, and
`attributionsToConfirm()` gives it to the editors.

## Rights

| Factory | Meaning | On the page |
|---|---|---|
| `Rights::toConfirm()` | Nobody has checked; the default | Reuse terms not stated. |
| `Rights::reserved($holder)` | All rights reserved | © 2027 Ann Writer. All rights reserved. |
| `Rights::licensed($license)` | Under a licence | Licensed under CC BY-SA 4.0. |
| `Rights::permission($holder)` | The holder allowed this use, and none to the reader | Used with permission. |
| `Rights::publicDomain()` | No right remains, or it was given up | Public domain. |

Each takes `conditions`, a text in words. `License::of('ORC License', $url)` names any other licence. The library checks
the form of the rights, not whether they are true: it gives no legal opinion.

## Generative AI

```php
use Phil\CreationDisclosure\{CreationDisclosure, DigitalSourceType, Part};

$credits = $credits->withDisclosure(
    CreationDisclosure::of(Part::Text, Part::Image)->declare(Part::Text, DigitalSourceType::HumanEdits),
);
```

The page then says, part by part, what the work owes to generative AI; a part nobody declared shows as not declared. No
role credits an AI: the people who made the work are its contributors.

## Translators

`TranslatorCredits` makes a group from what `phil/translation-bundle` gives for a document. It separates those who
translated from those who reviewed:

```php
use Phil\Credits\Translation\TranslatorCredits;

$credits = $credits->withGroup(TranslatorCredits::group($translations->credits('article:42', $language)));
```

`$translations` is the `Translations` service of the bundle, and `$language` a `LanguageTag` of `phil/translation-memory`.
A translator who refused to be credited is left out by the bundle.

## Many entries

`withAttribution()` and `withGroup()` check every id again at each call. For a few hundred works or more, build the
list first and give it once: `Credits::of($rights, $groups, $attributions)`, and `$group->with(...$credits)` for the
lines of a group.

## Limits

| What | At most |
|---|---|
| Groups | 100 |
| Credits | 5,000 in a group, 10,000 in all |
| Roles of a credit | 20 |
| Works used | 5,000 |
| A name, a licence name | 200 characters |
| A holder, a title | 300 characters |
| A credit line, a localized text | 500 characters |
| Languages of a text | 50 |
| An address | 2,048 bytes |

A text is one line of UTF-8, with something to read in it. It is kept in the Unicode NFC form, so that « Léo » typed on
two devices is one name. Control characters and the marks that reverse the direction of the text around them are
refused.
