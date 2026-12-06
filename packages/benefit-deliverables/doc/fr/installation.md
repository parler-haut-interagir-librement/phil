<!-- phil-dev source-sha256=71120840f978ba553502c8837485aa8eb16e4a7bb509637de37b8cc339178763 -->
# Installation

```sh
composer require phil/benefit-deliverables
```

Le paquet exige PHP 8.5 ou une version plus récente avec les extensions `mbstring` et `sodium`, `phil/address` 0.1 pour
les adresses postales, `phil/spreadsheet` 0.1 pour le fichier CSV et `symfony/uid` 8.2 pour les identifiants des
exports.

Il n'enregistre rien : une application construit `Checklist` et `ShippingExports` avec ses propres implémentations des
ports, par exemple comme services de son conteneur. Voir [Points d'extension](extension-points.md).

```php
use Phil\BenefitDeliverables\Checklist;
use Phil\BenefitDeliverables\Export\DownloadLinks;
use Phil\BenefitDeliverables\Export\LocalExportFileStore;
use Phil\BenefitDeliverables\Export\ShippingExports;

$checklist = new Checklist($entitlements, $deliveries);
$exports = new ShippingExports(
    $checklist,
    $addresses,
    $journal,
    new LocalExportFileStore('/var/lib/app/exports'),   // outside the web root
    new DownloadLinks($secret),                         // 32 bytes or more, from the application's secrets
);
```
