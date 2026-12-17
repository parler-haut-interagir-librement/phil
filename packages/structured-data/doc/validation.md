# Validation

`Validator::validate(Graph $graph)` checks every node — those at the top of the graph and the nested ones — and
returns a `Report`.

```php
$report = new Validator()->validate($graph);

foreach ($report->errors() as $issue) {
    echo $issue->message, "\n"; // https://example.com/e#event needs startDate.
}
```

## Required and recommended properties

Each type has its `TypeRules`: the properties a node of that type needs, an error when one lacks, and those it should
have, a warning. An entry may be a list of which one property is enough. A type with a parent needs what its parent
needs too, and a node of several types what each of them needs. A property both required and recommended is only
required.

A type Google shows as a rich result needs what Google requires of it and should have what Google recommends, so that a
page without an error is eligible; the rule names Google's page, which each `Issue` it raises carries as
`documentation`. The other types need what schema.org makes of them.

| Type | Needs | Should have | Google's page |
|---|---|---|---|
| `WebSite` | `name`, `url` | `inLanguage`, `publisher` | [site-names](https://developers.google.com/search/docs/appearance/structured-data/site-names) |
| `WebPage` | `url` | `name`, `inLanguage`, `isPartOf` | |
| `FAQPage` (a `WebPage`) | `mainEntity` | | [faqpage](https://developers.google.com/search/docs/appearance/structured-data/faqpage) |
| `Question` | `name`, `acceptedAnswer` | | [faqpage](https://developers.google.com/search/docs/appearance/structured-data/faqpage) |
| `Answer` | `text` | | [faqpage](https://developers.google.com/search/docs/appearance/structured-data/faqpage) |
| `BreadcrumbList` | `itemListElement` | | [breadcrumb](https://developers.google.com/search/docs/appearance/structured-data/breadcrumb) |
| `ListItem` | `position`, `name` | `item`, which the last item of a trail may leave out | [breadcrumb](https://developers.google.com/search/docs/appearance/structured-data/breadcrumb) |
| `Organization` | `name` | `url`, `logo` | [organization](https://developers.google.com/search/docs/appearance/structured-data/organization) |
| `LocalBusiness` (an `Organization`) | `address` | `telephone`, `url`, `image`, `openingHoursSpecification`, `geo`, `priceRange` | [local-business](https://developers.google.com/search/docs/appearance/structured-data/local-business) |
| `Person` | `name` | `url`, `sameAs` | |
| `Event` | `name`, `startDate`, `location` | `endDate`, `eventStatus`, `eventAttendanceMode`, `description`, `image`, `offers`, `organizer`, `performer` | [event](https://developers.google.com/search/docs/appearance/structured-data/event) |
| `Place` | one of `name`, `address` | `address` | |
| `PostalAddress` | | `streetAddress`, `addressLocality`, `addressRegion`, `postalCode`, `addressCountry` | |
| `Product` | `name`, one of `offers`, `review`, `aggregateRating` | `image`, `description`, `sku`, `brand`, `gtin` | [product-snippet](https://developers.google.com/search/docs/appearance/structured-data/product-snippet) |
| `Offer` | one of `price`, `priceSpecification`; `priceCurrency` | `availability`, `url` | [merchant-listing](https://developers.google.com/search/docs/appearance/structured-data/merchant-listing) |
| `ShippingService` | `shippingConditions` | `name`, `fulfillmentType`, `handlingTime` | [shipping-policy](https://developers.google.com/search/docs/appearance/structured-data/shipping-policy) |
| `ShippingConditions` | | `shippingDestination`, one of `shippingRate`, `doesNotShip`; `orderValue`, `transitTime` | [shipping-policy](https://developers.google.com/search/docs/appearance/structured-data/shipping-policy) |
| `MonetaryAmount` | `currency`, one of `value`, `minValue`, `maxValue` | | [shipping-policy](https://developers.google.com/search/docs/appearance/structured-data/shipping-policy) |
| `CreativeWork` | | `name`, `author` | |
| `Book` (a `CreativeWork`) | `name`, `author` | `isbn`, `url`, `inLanguage`, `bookFormat` | [book](https://developers.google.com/search/docs/appearance/structured-data/book) |
| `Article` (a `CreativeWork`) | | `headline`, `author`, `datePublished`, `dateModified`, `image`, `publisher` | [article](https://developers.google.com/search/docs/appearance/structured-data/article) |
| `SoftwareSourceCode` (a `CreativeWork`) | `name`, `codeRepository` | `programmingLanguage`, `license`, `description`, `version` | |
| `SoftwareApplication` | `name`, `offers`, one of `aggregateRating`, `review` | `applicationCategory`, `operatingSystem`, `softwareVersion` | [software-app](https://developers.google.com/search/docs/appearance/structured-data/software-app) |
| `ImageObject` | one of `contentUrl`, `url` | `license`, `acquireLicensePage`, `creator`, `creditText`, `copyrightNotice`, `caption`, `width`, `height` | [image-license-metadata](https://developers.google.com/search/docs/appearance/structured-data/image-license-metadata) |

The kinds the factories build need what their parent needs: `Corporation`, `NGO`, `EducationalOrganization` and
`PerformingGroup` are organisations; `Store`, `Restaurant`, `CafeOrCoffeeShop`, `BarOrPub` and
`EntertainmentBusiness` local businesses; `BusinessEvent`, `EducationEvent`, `ExhibitionEvent`, `Festival`,
`MusicEvent`, `SocialEvent`, `SportsEvent` and `TheaterEvent` events; `NewsArticle`, `BlogPosting` and `TechArticle`
articles; `AboutPage`, `CollectionPage`, `ContactPage`, `ItemPage` and `ProfilePage` pages; `WebApplication`,
`MobileApplication` and `VideoGame` applications.

## Values

| Property | Checked | Code |
|---|---|---|
| `startDate`, `endDate`, `datePublished`, `dateModified`, `dateCreated`, `uploadDate`, `priceValidUntil`, `validFrom`, `validThrough`, `birthDate`, `foundingDate` | An ISO 8601 date, or date and time with maybe seconds, fractions and an offset; a day that exists | `invalid-date` |
| `url`, `logo`, `image`, `sameAs`, `codeRepository`, `contentUrl`, `thumbnailUrl`, `downloadUrl`, `installUrl`, `item` | An absolute HTTP or HTTPS address, read by phil/url as a browser reads it: a host name — no IP address, no single name —, no user name or password, no spaces | `invalid-url` |
| `priceCurrency`, `currency` | Three capitals, as ISO 4217 writes a currency | `invalid-currency` |
| `minValue` and `maxValue` of one node | The lower bound no greater than the upper one, both numbers; both bounds are included | `invalid-range` |
| `inLanguage` | A BCP 47 tag | `invalid-language` |

Only texts are checked: a node in `image` or `logo`, a number, a `LanguageString` are left alone. Each wrong value is
an error.

An address on `localhost` or under `.localhost` is an `invalid-url` too, since no search engine reaches it. A page
validated in development or in tests allows them: `new Validator(allowLocalhost: true)`, kept by `withRules()`. An IP
address, `http://127.0.0.1/`, stays invalid.

## References and types

A reference to a node the graph lacks is a warning, `unresolved-reference`: it may name a thing described elsewhere,
or a node a package forgot to give. A node at the top of the graph without a type is a warning, `untyped-node`: no
rule applies to it.

## The report

| Member | Gives |
|---|---|
| `$issues` | Every `Issue`, in the order of the graph |
| `errors()`, `warnings()` | The issues of one `Severity` |
| `isValid()` | Whether there is no error; warnings may remain |
| `toArray()` | The issues as data, for JSON |

An `Issue` holds its `severity`, its `code` — `missing-property`, `missing-recommended`, `invalid-date`,
`invalid-url`, `invalid-currency`, `invalid-range`, `invalid-language`, `unresolved-reference`, `untyped-node` —, the `node` it is
about — its `@id`, or its type and place, such as `Event @graph[2]`, then `›` and the property for a nested node —, the
`property`, an English `message`, and the `documentation` of the rule it breaks — Google's page —, or `null`.
