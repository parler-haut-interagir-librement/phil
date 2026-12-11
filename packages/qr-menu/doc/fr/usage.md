<!-- phil-dev source-sha256=d555f71221fbe3685689b3f4a3853ac44283a7a90def5f0d21d2774e8a42ffa5 -->
# Utilisation

## Bâtir un menu

Un menu tient ses sections dans l'ordre, et chaque section ses articles. Chaque prix est un `Money` de `phil/money`,
et tous les prix d'un menu sont dans la même devise.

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

Les constructeurs vérifient chaque règle et lancent `InvalidMenu` quand l'une est enfreinte :

- les identifiants font 1 à 64 lettres minuscules, chiffres, `-` ou `_` ; les identifiants de sections sont uniques
  dans le menu, ceux des articles aussi, même dans deux sections, et ceux des variantes dans leur article ;
- les textes tiennent sur une ligne : les suites de blancs deviennent une espace ; titres et noms font au plus 200
  caractères, libellés 100, descriptions 1000 ; un caractère de contrôle est refusé ;
- les prix ne sont pas négatifs, et tous dans une même devise ;
- la locale est une étiquette BCP 47, comme `fr-CA` ;
- un menu a au plus 100 sections et 1000 articles, un article au plus 50 variantes.

Allergènes et régimes sont gardés une fois chacun, dans l'ordre de leur enum : `Allergen` suit l'annexe II du
règlement (UE) 1169/2011, dont les quatorze allergènes couvrent aussi les allergènes prioritaires de Santé Canada.
Le prix d'un article à variantes est celui montré à côté de son nom, comme celui de la plus petite taille.

Un menu est dans une langue. Pour l'offrir en plusieurs, gardez un menu par langue aux mêmes identifiants.

## Ranger un menu

`MenuJson` écrit le menu dans un JSON qui lui est propre, les prix en chaînes décimales dans la `currency` du menu,
et le relit. Une clé à sa valeur par défaut n'est pas écrite.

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

Le lecteur est strict : une clé inconnue, une valeur du mauvais type, un allergène inconnu ou une règle enfreinte est
refusé par `InvalidMenu`, dont le `path` nomme la place, comme `sections[0].items[2].price`. Un texte de plus de
4 Mio, ou imbriqué plus profond qu'un menu ne l'est jamais, est refusé avant d'être lu. `toArray()` et `fromArray()`
font de même pour une colonne JSON que l'application décode elle-même.

## Épuiser un article

Un article épuisé reste au menu, grisé et nommé tel ; un article masqué quitte le menu que lisent les clients
jusqu'à son retour. Une variante s'épuise seule, et un article dont toutes les variantes sont épuisées est épuisé.

```php
use Phil\QrMenu\Availability;

$menu = $menu->withAvailability('latte', Availability::SoldOut);
$menu = $menu->withAvailability('tee', Availability::SoldOut, 'xl');
$menu = $menu->withAvailability('latte', Availability::Available);
```

Chaque changement est un nouveau menu : l'application le range, et le prochain client qui ouvre la page le lit. Un
article ou une variante inconnus lancent `UnknownItem`. `Menu::listed()` est le menu que lisent les clients, sans
les articles et variantes masqués, ni les sections restées vides.

## La page

`MenuHtml::render()` écrit le menu en page qu'un client ouvre depuis le code : un `<article>` avec le titre du menu,
une `<section>` par section, une liste d'articles, chacun avec son nom en titre, son prix mis en forme selon la
locale du menu, sa description, ses allergènes et ses régimes en toutes lettres, et ses variantes.

```php
use Phil\QrMenu\Html\MenuHtml;
use Phil\QrMenu\Wording;

echo MenuHtml::render($menu);
echo MenuHtml::render($menu, Wording::french(), headingLevel: 2);
```

La page n'a besoin ni de script ni d'image, et se lit dans l'ordre au clavier et au lecteur d'écran. Un article
épuisé le dit en toutes lettres, et porte la classe `isSoldOut` pour que la feuille de style le grise. Les mots
autour des textes du menu — « Épuisé », « Contient : », les noms des allergènes — sont en anglais, ou en français
pour une locale française ; une application d'autres langues passe un `Wording` bâti à partir de ses traductions.
Les titres commencent à `<h1>`, sauf si la page donne un autre niveau, de 1 à 4.

## Le JSON-LD

`MenuJsonLd` écrit le menu en `Menu` schema.org, pour l'élément de script de la page. Chaque article est offert à
son prix, ou au prix de chaque variante, `InStock` ou `SoldOut`, avec les régimes qui lui conviennent.

```php
use Phil\QrMenu\JsonLd\MenuJsonLd;

echo '<script type="application/ld+json">'.MenuJsonLd::encode($menu, 'https://menu.example.com/m').'</script>';
```

`<`, `>` et `&` sont échappés, si bien qu'aucun texte du menu ne ferme l'élément de script. schema.org n'a aucune
propriété pour les allergènes : la page les déclare.

## Les emplacements et leurs cartes

Chaque table ou comptoir où un code est affiché est un `Spot`, sous un jeton de 16 caractères tiré au hasard :
l'adresse finit par le jeton, jamais par le numéro de la table, si bien que personne n'atteint le menu d'une autre
table, ni ne compte les tables, en changeant un chiffre. L'application garde chaque emplacement, le trouve par son
jeton quand la page est ouverte, et en tire un nouveau pour retirer un code.

```php
use Phil\QrMenu\{MenuQr, Spot, Wording};

$spot = Spot::create('Table 4');
$spot->url('https://menu.example.com/m');   // https://menu.example.com/m/7k2…

if (!Spot::isToken($token)) {
    // Not a token: answer 404 before looking it up.
}

echo new MenuQr()->card($spot, 'https://menu.example.com/m', Wording::french());
```

La carte est une `<figure>` : le code en SVG, puis le libellé de l'emplacement, les mots qui disent quoi faire, et
l'adresse en lien, écrite en toutes lettres sans son schéma, pour qu'un client sans caméra, ou dont le lecteur
échoue, la tape. Le code est dessiné par `phil/qr-code` au niveau Quartile, puisqu'une carte sur une table se tache ;
`new MenuQr($writer, $level)` change le dessinateur ou le niveau, et `svg()` donne le code de n'importe quelle
adresse seul.
