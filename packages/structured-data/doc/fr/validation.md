<!-- phil-dev source-sha256=0efdb1ede16c288543b57126f703cefc0b4e0af1594b27013ed95cf45a3c0338 -->
# Validation

`Validator::validate(Graph $graph)` vérifie chaque nœud — ceux du premier niveau du graphe et ceux qui sont imbriqués —
et retourne un `Report`.

```php
$report = new Validator()->validate($graph);

foreach ($report->errors() as $issue) {
    echo $issue->message, "\n"; // https://example.com/e#event needs startDate.
}
```

## Propriétés requises et recommandées

Chaque type a ses `TypeRules` : les propriétés dont un nœud de ce type a besoin, dont l'absence est une erreur, et
celles qu'il devrait avoir, dont l'absence est un avertissement. Une entrée peut être une liste dont une seule
propriété suffit. Un type doté d'un parent a aussi besoin de ce dont son parent a besoin, et un nœud de plusieurs types
de ce dont chacun d'eux a besoin. Une propriété à la fois requise et recommandée est seulement requise.

Un type que Google affiche en résultat enrichi a besoin de ce que Google en exige et devrait avoir ce que Google
recommande, pour qu'une page sans erreur y soit admissible ; la règle nomme la page de Google, que chaque `Issue`
qu'elle soulève porte dans `documentation`. Les autres types ont besoin de ce qu'en fait schema.org.

| Type | A besoin de | Devrait avoir | Page de Google |
|---|---|---|---|
| `WebSite` | `name`, `url` | `inLanguage`, `publisher` | [site-names](https://developers.google.com/search/docs/appearance/structured-data/site-names) |
| `WebPage` | `url` | `name`, `inLanguage`, `isPartOf` | |
| `FAQPage` (une `WebPage`) | `mainEntity` | | [faqpage](https://developers.google.com/search/docs/appearance/structured-data/faqpage) |
| `Question` | `name`, `acceptedAnswer` | | [faqpage](https://developers.google.com/search/docs/appearance/structured-data/faqpage) |
| `Answer` | `text` | | [faqpage](https://developers.google.com/search/docs/appearance/structured-data/faqpage) |
| `BreadcrumbList` | `itemListElement` | | [breadcrumb](https://developers.google.com/search/docs/appearance/structured-data/breadcrumb) |
| `ListItem` | `position`, `name` | `item`, que le dernier élément d'un fil peut omettre | [breadcrumb](https://developers.google.com/search/docs/appearance/structured-data/breadcrumb) |
| `Organization` | `name` | `url`, `logo` | [organization](https://developers.google.com/search/docs/appearance/structured-data/organization) |
| `LocalBusiness` (une `Organization`) | `address` | `telephone`, `url`, `image`, `openingHoursSpecification`, `geo`, `priceRange` | [local-business](https://developers.google.com/search/docs/appearance/structured-data/local-business) |
| `Person` | `name` | `url`, `sameAs` | |
| `Event` | `name`, `startDate`, `location` | `endDate`, `eventStatus`, `eventAttendanceMode`, `description`, `image`, `offers`, `organizer`, `performer` | [event](https://developers.google.com/search/docs/appearance/structured-data/event) |
| `Place` | l'une de `name`, `address` | `address` | |
| `PostalAddress` | | `streetAddress`, `addressLocality`, `addressRegion`, `postalCode`, `addressCountry` | |
| `Product` | `name`, l'une de `offers`, `review`, `aggregateRating` | `image`, `description`, `sku`, `brand`, `gtin` | [product-snippet](https://developers.google.com/search/docs/appearance/structured-data/product-snippet) |
| `Offer` | l'une de `price`, `priceSpecification` ; `priceCurrency` | `availability`, `url` | [merchant-listing](https://developers.google.com/search/docs/appearance/structured-data/merchant-listing) |
| `ShippingService` | `shippingConditions` | `name`, `fulfillmentType`, `handlingTime` | [shipping-policy](https://developers.google.com/search/docs/appearance/structured-data/shipping-policy) |
| `ShippingConditions` | | `shippingDestination`, l'une de `shippingRate`, `doesNotShip` ; `orderValue`, `transitTime` | [shipping-policy](https://developers.google.com/search/docs/appearance/structured-data/shipping-policy) |
| `MonetaryAmount` | `currency`, l'une de `value`, `minValue`, `maxValue` | | [shipping-policy](https://developers.google.com/search/docs/appearance/structured-data/shipping-policy) |
| `CreativeWork` | | `name`, `author` | |
| `Book` (un `CreativeWork`) | `name`, `author` | `isbn`, `url`, `inLanguage`, `bookFormat` | [book](https://developers.google.com/search/docs/appearance/structured-data/book) |
| `Article` (un `CreativeWork`) | | `headline`, `author`, `datePublished`, `dateModified`, `image`, `publisher` | [article](https://developers.google.com/search/docs/appearance/structured-data/article) |
| `SoftwareSourceCode` (un `CreativeWork`) | `name`, `codeRepository` | `programmingLanguage`, `license`, `description`, `version` | |
| `SoftwareApplication` | `name`, `offers`, l'une de `aggregateRating`, `review` | `applicationCategory`, `operatingSystem`, `softwareVersion` | [software-app](https://developers.google.com/search/docs/appearance/structured-data/software-app) |
| `ImageObject` | l'une de `contentUrl`, `url` | `license`, `acquireLicensePage`, `creator`, `creditText`, `copyrightNotice`, `caption`, `width`, `height` | [image-license-metadata](https://developers.google.com/search/docs/appearance/structured-data/image-license-metadata) |

Les sortes que construisent les fabriques ont besoin de ce dont leur parent a besoin : `Corporation`, `NGO`,
`EducationalOrganization` et `PerformingGroup` sont des organisations ; `Store`, `Restaurant`, `CafeOrCoffeeShop`,
`BarOrPub` et `EntertainmentBusiness` des commerces locaux ; `BusinessEvent`, `EducationEvent`, `ExhibitionEvent`,
`Festival`, `MusicEvent`, `SocialEvent`, `SportsEvent` et `TheaterEvent` des événements ; `NewsArticle`,
`BlogPosting` et `TechArticle` des articles ; `AboutPage`, `CollectionPage`, `ContactPage`, `ItemPage` et
`ProfilePage` des pages ; `WebApplication`, `MobileApplication` et `VideoGame` des applications.

## Valeurs

| Propriété | Vérification | Code |
|---|---|---|
| `startDate`, `endDate`, `datePublished`, `dateModified`, `dateCreated`, `uploadDate`, `priceValidUntil`, `validFrom`, `validThrough`, `birthDate`, `foundingDate` | Une date ISO 8601, ou une date et une heure avec, au besoin, les secondes, des fractions et un décalage ; un jour qui existe | `invalid-date` |
| `url`, `logo`, `image`, `sameAs`, `codeRepository`, `contentUrl`, `thumbnailUrl`, `downloadUrl`, `installUrl`, `item` | Une adresse HTTP ou HTTPS absolue, lue par phil/url comme un navigateur la lit : un nom d'hôte (ni adresse IP, ni nom seul), sans nom d'utilisateur ni mot de passe, sans espace | `invalid-url` |
| `priceCurrency`, `currency` | Trois majuscules, comme ISO 4217 écrit une devise | `invalid-currency` |
| `minValue` et `maxValue` d'un même nœud | La borne inférieure au plus égale à la supérieure, toutes deux des nombres ; les deux bornes sont incluses | `invalid-range` |
| `inLanguage` | Une étiquette BCP 47 | `invalid-language` |

Seuls les textes sont vérifiés : un nœud dans `image` ou `logo`, un nombre, une `LanguageString` sont laissés tels
quels. Chaque valeur erronée est une erreur.

Une adresse sur `localhost` ou sous `.localhost` est aussi une `invalid-url`, puisqu'aucun moteur de recherche ne
l'atteint. Une page validée en développement ou en test les permet : `new Validator(allowLocalhost: true)`, que
`withRules()` conserve. Une adresse IP, `http://127.0.0.1/`, reste invalide.

## Références et types

Une référence à un nœud absent du graphe est un avertissement, `unresolved-reference` : elle peut nommer une chose
décrite ailleurs, ou un nœud qu'un paquet a oublié de fournir. Un nœud du premier niveau du graphe sans type est un
avertissement, `untyped-node` : aucune règle ne s'y applique.

## Le rapport

| Membre | Donne |
|---|---|
| `$issues` | Chaque `Issue`, dans l'ordre du graphe |
| `errors()`, `warnings()` | Les problèmes d'une seule `Severity` |
| `isValid()` | S'il n'y a aucune erreur ; des avertissements peuvent rester |
| `toArray()` | Les problèmes sous forme de données, pour le JSON |

Une `Issue` contient sa `severity`, son `code` — `missing-property`, `missing-recommended`, `invalid-date`,
`invalid-url`, `invalid-currency`, `invalid-range`, `invalid-language`, `unresolved-reference`, `untyped-node` —, le `node` qu'elle
concerne — son `@id`, ou son type et sa place, comme `Event @graph[2]`, puis `›` et la propriété pour un nœud
imbriqué —, la `property`, un `message` en anglais, et la `documentation` de la règle enfreinte — la page de Google —, ou `null`.
