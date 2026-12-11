<!-- phil-dev source-sha256=978f123b64b838094218c7df1f18afe1fe8583a7085e5a5131a103f167a00d14 -->
# Fouille de données

Une œuvre peut réserver la fouille de textes et de données de son contenu, entraînement d'IA compris, comme l'article 4
de la directive européenne 2019/790 le permet à un titulaire de droits. Le bundle garde cette réserve pour le site et
pour chaque œuvre, et la publie là où les agents de fouille la lisent : les en-têtes et les éléments `<meta>` de TDMRep
(groupe communautaire du W3C, rapport final du 2024-05-10), et la propriété IPTC « Data Mining » des images.

## Les termes

`DataMining` tient les termes du vocabulaire PLUS que prend la propriété IPTC « Data Mining » (`plus:DataMining`) :

| Cas | Code | TDMRep |
|---|---|---|
| `Unspecified` | `DMI-UNSPECIFIED` | non défini |
| `Allowed` | `DMI-ALLOWED` | `0` |
| `ProhibitedAiMlTraining` | `DMI-PROHIBITED-AIMLTRAINING` | `1` |
| `ProhibitedGenAiMlTraining` | `DMI-PROHIBITED-GENAIMLTRAINING` | `1` |
| `ProhibitedExceptSearchEngineIndexing` | `DMI-PROHIBITED-EXCEPTSEARCHENGINEINDEXING` | `1` |
| `Prohibited` | `DMI-PROHIBITED` | `1` |
| `ProhibitedSeeConstraint` | `DMI-PROHIBITED-SEECONSTRAINT` | `1` |
| `ProhibitedSeeEmbeddedRightsExpression` | `DMI-PROHIBITED-SEEEMBEDDEDRIGHTSEXPR` | `1` |
| `ProhibitedSeeLinkedRightsExpression` | `DMI-PROHIBITED-SEELINKEDRIGHTSEXPR` | `1` |

`uri()` donne l'adresse d'un terme, `http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED` ; `fromUri()` la relit. Toute
interdiction, partielle ou non, est une réserve au sens de TDMRep : la politique dit ce qui peut encore faire l'objet
d'une licence.

## Une réserve

```php
use Phil\LicensingBundle\Domain\Catalog\DataMining;
use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;

$reservation = DataMiningReservation::of(DataMining::ProhibitedAiMlTraining, 'https://example.com/tdm-policy.json');
$declaration->reserveDataMining($reservation, $now);   // null: the work follows the site
```

| Partie | Règle |
|---|---|
| `policy` | L'adresse http ou https de la politique TDM, un document ODRL ; seulement avec une interdiction, puisque les agents ne lisent aucune politique à côté d'autre chose |
| `constraints` | Les autres contraintes, en mots, jusqu'à 4 000 caractères ; obligatoires avec `DMI-PROHIBITED-SEECONSTRAINT` |

La réserve du site est la section `data_mining` de la [configuration](configuration.md) ; une œuvre dont la
déclaration ne réserve rien en propre la suit. `DataMiningReservations::of($subject)` donne celle qui vaut pour un sujet,
un objet `Licensable` ou une déclaration.

La déclaration garde la réserve dans trois colonnes de `phil_licensing_declaration` : `data_mining`, `tdm_policy` et
`data_mining_constraints`, toutes facultatives.

## Les en-têtes d'une œuvre

Un contrôleur nomme l'œuvre de sa réponse dans l'attribut `_licensing_subject` de la requête
(`TdmReservationHeaders::ATTRIBUTE`) ; la réponse porte alors `tdm-reservation` et, avec une politique, `tdm-policy` :

```php
$request->attributes->set(TdmReservationHeaders::ATTRIBUTE, $book);   // a Licensable, a SubjectReference or a declaration
```

```http
tdm-reservation: 1
tdm-policy: https://example.com/tdm-policy.json
```

Les en-têtes l'emportent, pour cette réponse, sur `/.well-known/tdmrep.json`, que phil/well-known-bundle sert pour les
chemins du site. Une réponse qui porte déjà `tdm-reservation` la garde ; une sous-requête n'en reçoit pas ; une œuvre
et un site qui ne disent rien non plus.

## Les éléments `<meta>` d'une page

```twig
<head>
    {{ phil_licensing_tdm_meta(book) }}  {# those of the site without a subject #}
</head>
```

```html
<meta name="tdm-reservation" content="1"><meta name="tdm-policy" content="https://example.com/tdm-policy.json">
```

Dans une page HTML, ils l'emportent sur les en-têtes et sur le fichier. TDMRep conseille au titulaire de droits une
seule technique : le fichier pour le site, les en-têtes ou les éléments pour les œuvres qui s'en écartent.

## Les images

`DataMiningXmp::packet($reservation)` donne le paquet XMP d'une image : `plus:DataMining`, l'adresse du terme, et, avec
des contraintes, `plus:OtherConstraints` en alternative de langues dans `x-default`. Un rédacteur d'images l'insère
dans un JPEG, un PNG, un WebP ou un AVIF ; le bundle n'écrit lui-même aucune image.
