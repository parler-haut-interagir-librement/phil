<!-- phil-dev source-sha256=418e1b2260baf59b9844e406333abb58a50838371451cee12dac1052019d9db6 -->
# Publier les crédits

Chaque forme prend ses mots de `Terms` : `Terms::forLocale('fr_CA')` pour les locales anglaises et françaises, ou un
`Terms` construit avec les mots d'une autre langue.

## La page HTML

```php
use Phil\Credits\Export\HtmlCredits;
use Phil\Credits\Terms;

$html = new HtmlCredits(Terms::forLocale($locale), headingLevel: 2, idPrefix: 'credits')->render($credits);
```

Dans un gabarit Twig, imprimez-la avec le filtre `raw` : chaque texte y est déjà échappé.

La page a un intertitre et une liste pour chaque groupe, puis les œuvres utilisées, le recours à l'IA générative et les
droits ; un groupe sans crédit est omis. Pour les technologies d'assistance :

- les intertitres commencent au niveau que vous donnez, de 2 à 6, un sous le titre de la page ;
- un texte affiché dans une autre langue que la page porte son `lang` ;
- un nom ou un titulaire écrit dans l'autre sens ne dérange pas le texte autour ;
- chaque liste garde son rôle quand un style retire ses puces.

La bibliothèque ne donne aucun style. Il en faut un aux liens qui ne repose pas sur la couleur seule. Les classes sont
`phil-credits`, `phil-credits-name`, `phil-credits-roles`, `phil-credits-note`, `phil-credits-rights` et
`phil-credits-changes`. L'identifiant de l'intertitre d'un groupe est `credits-group-writing` : le préfixe, `group` et
l'identifiant du groupe.

## EPUB

```php
use Phil\Credits\Export\{EpubCreator, EpubCredits};
use Phil\Epub\Creator;

$creator = static fn (EpubCreator $one): Creator => new Creator($one->name, $one->role(), $one->fileAs);

$creators = array_map($creator, EpubCredits::creators($credits));
$contributors = array_map($creator, EpubCredits::contributors($credits));
$rights = $credits->rights->text(Terms::forLocale('en'));
```

Donnez les trois au `Metadata` de `phil/epub`. Les auteurs et les créateurs sont les créateurs du livre ; toute autre
personne qui a un rôle est un contributeur, et une personne remerciée sans rôle est seulement sur la page. Chaque
personne est dans une seule liste. `roles` contient tous ses codes ; `phil/epub` en écrit un, le premier.

Un autre choix de créateurs, pour une bande dessinée par exemple :

```php
EpubCredits::creators($credits, [Relator::Author, Relator::Artist]);
```

`contributors()`, `PdfCredits::author()` et `SchemaOrgCredits::properties()` prennent la même liste : donnez-la à tous.

## PDF

Les informations d'un PDF ont un auteur et aucun autre rôle :

```php
use Phil\Credits\Export\PdfCredits;
use Phil\PagedMedia\Pdf\Metadata;

$metadata = new Metadata(title: 'The Northern Coast', author: PdfCredits::author($credits));
```

Les noms sont séparés par des points-virgules, et l'auteur est `null` quand les crédits n'ont pas de créateur.
Imprimez la page de crédits dans le document lui-même pour les autres rôles.

## schema.org

```php
use Phil\Credits\Export\SchemaOrgCredits;
use Phil\StructuredData\Type\CreativeWork;

$work = CreativeWork::of('The Northern Coast', type: 'Book')
    ->withProperties(SchemaOrgCredits::properties($credits, Terms::forLocale('en')));
```

| Crédit | Propriété |
|---|---|
| Écriture, création, traduction, édition, production, commandite, financement | La propriété de ce nom : `author`, `creator`, `translator`, `publisher`, `producer`, `sponsor`, `funder` |
| Direction éditoriale (`Relator::Editor`) | `editor` pour une personne |
| Tout autre rôle, et la direction éditoriale par une organisation | `contributor`, par un `Role` avec son `roleName` |
| Un rôle nommé qui a un code proche | La propriété de ce code, par un `Role` avec son `roleName` |
| Les droits de l'œuvre | `copyrightNotice`, `copyrightYear`, et `license` quand elle a une adresse |
| Les œuvres utilisées | `hasPart`, chacune avec son `creditText` et ses propres droits |

Des droits à confirmer n'écrivent aucune licence. Les personnes remerciées sans rôle sont seulement sur la page.

## Ranger

```php
use Phil\Credits\Format\CreditsJson;

$json = CreditsJson::encode($credits);
$credits = CreditsJson::decode($json);
```

Gardez le JSON dans une colonne à côté de l'œuvre. La lecture est stricte : une clé inconnue, un mauvais type ou une
règle enfreinte lance `InvalidCredits` avec son endroit, comme `groups[2].credits[0].name`. Le texte fait 16 Mio au
plus, vérifié avant l'analyse.

Les crédits contiennent des noms : des renseignements personnels. Retirez ou corrigez un nom quand la personne le
demande, dans la forme rangée et dans les fichiers déjà produits :

```php
use Phil\Credits\Contributor;

$credits = $credits->withoutContributor(Contributor::person('Kim Merci'));
```

Chaque ligne à ce nom est retirée ; donnez la page de la personne pour épargner un homonyme qui en a une autre. Un nom
écrit dans une mention, une note ou un titulaire de droits reste : changez-les aussi.
