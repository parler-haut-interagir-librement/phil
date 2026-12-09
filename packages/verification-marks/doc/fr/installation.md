<!-- phil-dev source-sha256=42ec81f6b2f326bafeac2d71ee23fdc5496f84ae69fb3e32686bad3417e983e3 -->
# Installation

```sh
composer require phil/verification-marks
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-dom`, `ext-filter`, `ext-libxml`, `ext-mbstring`,
`ext-sodium` et `ext-uri`, et installe `psr/clock`, `psr/event-dispatcher` et `symfony/uid`.

## Construire le service

`VerificationMarks` prend un magasin, une horloge PSR-20 et, au besoin, un répartiteur d'événements PSR-14, une règle
des vérificateurs et le nom de la preuve de domaine :

```php
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\VerificationMarks;
use Symfony\Component\Clock\NativeClock;

$marks = new VerificationMarks(
    $store,                 // an implementation of Contract\VerificationMarksStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives MarkIssued and MarkRevoked
    new NamedVerifiers(     // optional: nobody grants or recognizes without it
        ['editor-1', 'editor-2'],
        ['organization:city' => ['press-officer']],
    ),
    'verification-mark',    // optional: the name of the TXT record and of the well-known file
);
```

- **Le magasin** garde les marques et les défis de domaine en attente. `InMemoryVerificationMarksStore` sert aux tests
  et aux scripts ; une application les garde dans sa base de données en implémentant
  `Contract\VerificationMarksStoreInterface`, comme le décrit [Points d'extension](extension-points.md).
- **L'horloge** donne les moments où une marque est donnée, vérifiée et révoquée, et quand un défi expire : une horloge
  figée dans les tests.
- **Le répartiteur** reçoit un événement après chaque marque donnée ou révoquée, aux seuls identifiants.
- **La règle** dit qui peut accorder une marque, déclarer un compte automatisé, parler au nom d'un organisme, et
  révoquer ces marques ; voir [Marques](marks.md#qui-donne-et-qui-révoque).
- **Le nom** de la preuve de domaine compte de 1 à 40 lettres minuscules, chiffres ou `-`, et commence par une lettre.
  Le changer plus tard fait échouer à leur prochaine vérification les domaines prouvés sous l'ancien nom.

Le service ne garde aucun état entre deux appels : une seule instance sert toutes les requêtes d'un *worker*.
