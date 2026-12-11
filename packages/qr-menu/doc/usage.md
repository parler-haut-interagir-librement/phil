# Usage

## Building a menu

A menu holds its sections in order, and each section its items. Every price is a `Money` of `phil/money`, and every
price of a menu is in the same currency.

```php
use Phil\Money\{Currency, Money};
use Phil\QrMenu\{Allergen, Diet, Menu, MenuItem, MenuSection, Variant};

$cad = Currency::of('CAD');

$menu = new Menu('kiosk', 'The kiosk', 'en-CA', [
    new MenuSection('drinks', 'Drinks', [
        new MenuItem('latte', 'Latte', Money::ofDecimal('4.50', $cad), 'Oat or cow milk',
            allergens: [Allergen::Milk], diets: [Diet::Vegetarian]),
    ]),
    new MenuSection('shop', 'Shop', [
        new MenuItem('tee', 'Gnome tee', Money::ofDecimal('25', $cad), variants: [
            new Variant('s', 'Small', Money::ofDecimal('25', $cad)),
            new Variant('xl', 'XL', Money::ofDecimal('28', $cad)),
        ]),
    ]),
]);
```

The constructors check every rule and throw `InvalidMenu` when one breaks:

- ids are 1 to 64 lower-case letters, digits, `-` or `_`; section ids are unique in the menu, item ids too, even in
  two sections, and variant ids in their item;
- texts are one line: runs of white space become one space; titles and names hold at most 200 characters, labels
  100, descriptions 1000; a control character is refused;
- prices are not negative, and all in one currency;
- the locale is a BCP 47 tag, such as `fr-CA`;
- a menu has at most 100 sections and 1000 items, an item at most 50 variants.

Allergens and diets are kept once each, in the order of their enum: `Allergen` follows Annex II of EU Regulation
1169/2011, whose fourteen allergens also cover the priority allergens of Health Canada. The price of an item with
variants is the one shown beside its name, such as that of the smallest size.

A menu is in one language. To offer it in several, keep one menu per language with the same ids.

## Storing a menu

`MenuJson` writes the menu as a JSON of its own, with prices as decimal strings in the menu's `currency`, and reads
it back. A key at its default value is not written.

```php
use Phil\QrMenu\Format\MenuJson;

$stored = MenuJson::encode($menu);
$menu = MenuJson::decode($stored);
```

```json
{"id":"kiosk","title":"The kiosk","locale":"en-CA","currency":"CAD","sections":[
  {"id":"drinks","title":"Drinks","items":[
    {"id":"latte","name":"Latte","price":"4.50","description":"Oat or cow milk",
     "allergens":["milk"],"diets":["vegetarian"],"availability":"sold-out"}]}]}
```

The reader is strict: an unknown key, a value of the wrong type, an unknown allergen or a broken rule is refused
with `InvalidMenu`, whose `path` names the place, such as `sections[0].items[2].price`. A text larger than 4 MiB,
or nested deeper than a menu ever is, is refused before it is parsed. `toArray()` and `fromArray()` do the same for
a JSON column the application decodes itself.

## Selling out

An item that sells out stays on the menu, greyed and named so; an item hidden leaves the menu the guests read until
it comes back. A variant sells out on its own, and an item whose variants are all sold out is sold out.

```php
use Phil\QrMenu\Availability;

$menu = $menu->withAvailability('latte', Availability::SoldOut);
$menu = $menu->withAvailability('tee', Availability::SoldOut, 'xl');
$menu = $menu->withAvailability('latte', Availability::Available);
```

Each change is a new menu: the application stores it, and the next guest who opens the page reads it. An unknown
item or variant throws `UnknownItem`. `Menu::listed()` is the menu the guests read, without the hidden items and
variants, nor the sections left empty.

## The page

`MenuHtml::render()` writes the menu as the page a guest opens from the code: an `<article>` with the menu's title,
a `<section>` per section, a list of items, each with its name as a heading, its price formatted in the menu's
locale, its description, its allergens and diets in words, and its variants.

```php
use Phil\QrMenu\Html\MenuHtml;
use Phil\QrMenu\Wording;

echo MenuHtml::render($menu);
echo MenuHtml::render($menu, Wording::french(), headingLevel: 2);
```

The page needs no script and no picture, and reads in order by keyboard and screen reader. A sold-out item says so
in words, and carries the class `isSoldOut` for the style sheet to grey it. The words around the menu's texts —
"Sold out", "Contains:", the names of the allergens — are English, or French for a French locale; an application
with other languages passes a `Wording` built from its translations. The headings start at `<h1>` unless the page
gives another level, from 1 to 4.

## The JSON-LD

`MenuJsonLd` writes the menu as a schema.org `Menu`, for the page's script element. Each item is offered at its
price, or at the price of each variant, `InStock` or `SoldOut`, with the diets it suits.

```php
use Phil\QrMenu\JsonLd\MenuJsonLd;

echo '<script type="application/ld+json">'.MenuJsonLd::encode($menu, 'https://menu.example.com/m').'</script>';
```

`<`, `>` and `&` are escaped, so that no text of the menu closes the script element. schema.org has no property for
allergens: the page states them.

## Spots and their cards

Each table or counter where a code is posted is a `Spot`, under a token of 16 characters drawn at random: the address
ends with the token, never with the table's number, so that nobody reaches the menu of another table, nor counts
the tables, by changing a digit. The application keeps each spot, finds it by its token when the page is opened,
and draws a new one to retire a code.

```php
use Phil\QrMenu\{MenuQr, Spot, Wording};

$spot = Spot::create('Table 4');
$spot->url('https://menu.example.com/m');   // https://menu.example.com/m/7k2…

if (!Spot::isToken($token)) {
    // Not a token: answer 404 before looking it up.
}

echo new MenuQr()->card($spot, 'https://menu.example.com/m', Wording::french());
```

The card is a `<figure>`: the code as SVG, then the spot's label, the words that say what to do, and the address
as a link, written out without its scheme, so that a guest without a camera, or whose reader fails, types it. The
code is drawn by `phil/qr-code` at the Quartile level, since a card on a table gets stained; `new MenuQr($writer,
$level)` changes the writer or the level, and `svg()` gives the code of any address alone.
