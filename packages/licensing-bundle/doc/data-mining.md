# Data mining

A work may reserve the text and data mining of its content, AI training among it, as article 4 of the EU directive
2019/790 allows a rights holder to. The bundle keeps that reservation for the site and for each work, and publishes it
where mining agents read it: the TDMRep headers and `<meta>` elements (W3C community group, final report of
2024-05-10), and the IPTC property "Data Mining" of images.

## The terms

`DataMining` holds the terms of the PLUS vocabulary that the IPTC property "Data Mining" (`plus:DataMining`) takes:

| Case | Code | TDMRep |
|---|---|---|
| `Unspecified` | `DMI-UNSPECIFIED` | unset |
| `Allowed` | `DMI-ALLOWED` | `0` |
| `ProhibitedAiMlTraining` | `DMI-PROHIBITED-AIMLTRAINING` | `1` |
| `ProhibitedGenAiMlTraining` | `DMI-PROHIBITED-GENAIMLTRAINING` | `1` |
| `ProhibitedExceptSearchEngineIndexing` | `DMI-PROHIBITED-EXCEPTSEARCHENGINEINDEXING` | `1` |
| `Prohibited` | `DMI-PROHIBITED` | `1` |
| `ProhibitedSeeConstraint` | `DMI-PROHIBITED-SEECONSTRAINT` | `1` |
| `ProhibitedSeeEmbeddedRightsExpression` | `DMI-PROHIBITED-SEEEMBEDDEDRIGHTSEXPR` | `1` |
| `ProhibitedSeeLinkedRightsExpression` | `DMI-PROHIBITED-SEELINKEDRIGHTSEXPR` | `1` |

`uri()` gives the address of a term, `http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED`; `fromUri()` reads it back.
Every prohibition, partial or not, is a reservation in the sense of TDMRep: the policy says what may still be licensed.

## A reservation

```php
use Phil\LicensingBundle\Domain\Catalog\DataMining;
use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;

$reservation = DataMiningReservation::of(DataMining::ProhibitedAiMlTraining, 'https://example.com/tdm-policy.json');
$declaration->reserveDataMining($reservation, $now);   // null: the work follows the site
```

| Part | Rule |
|---|---|
| `policy` | The http or https address of the TDM policy, an ODRL document; only with a prohibition, since agents read no policy beside anything else |
| `constraints` | The other constraints, in words, up to 4,000 characters; required with `DMI-PROHIBITED-SEECONSTRAINT` |

The reservation of the site is the `data_mining` section of the [configuration](configuration.md); a work with a
declaration that reserves nothing of its own follows it. `DataMiningReservations::of($subject)` gives the one that
holds for a subject, a `Licensable` object or a declaration.

The declaration keeps the reservation in three columns of `phil_licensing_declaration`: `data_mining`, `tdm_policy` and
`data_mining_constraints`, all nullable.

## The headers of a work

A controller names the work of its response in the `_licensing_subject` attribute of the request
(`TdmReservationHeaders::ATTRIBUTE`); the response then carries `tdm-reservation` and, with a policy, `tdm-policy`:

```php
$request->attributes->set(TdmReservationHeaders::ATTRIBUTE, $book);   // a Licensable, a SubjectReference or a declaration
```

```http
tdm-reservation: 1
tdm-policy: https://example.com/tdm-policy.json
```

The headers prevail over `/.well-known/tdmrep.json` for that response, which phil/well-known-bundle serves for the
paths of the site. A response that already carries `tdm-reservation` keeps it; a sub-request gets none; a work and a
site that say nothing get none either.

## The `<meta>` elements of a page

```twig
<head>
    {{ phil_licensing_tdm_meta(book) }}  {# those of the site without a subject #}
</head>
```

```html
<meta name="tdm-reservation" content="1"><meta name="tdm-policy" content="https://example.com/tdm-policy.json">
```

In an HTML page, they prevail over the headers and over the file. TDMRep advises a rights holder to use one technique:
the file for the site, the headers or the elements for the works that differ from it.

## The images

`DataMiningXmp::packet($reservation)` gives the XMP packet of an image: `plus:DataMining`, the address of the term,
and, with constraints, `plus:OtherConstraints` as a language alternative in `x-default`. An image writer embeds it into
a JPEG, a PNG, a WebP or an AVIF; the bundle writes no image itself.
