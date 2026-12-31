<!-- phil-dev source-sha256=52db7c8225724bbf2516e51915e99aac3011f23d88b2c455573bca7eeb1d5e93 -->
# phil/accounting-export-bundle

**Les ventes et les paiements de la boutique en écritures comptables : une écriture équilibrée par versement du processeur, en CSV, Beancount ou Ledger.**

phil/accounting-export-bundle est un bundle Symfony.

Le relevé bancaire montre ce que le processeur de paiement a déposé, pas ce qui a été vendu : ventes, remboursements,
taxes et frais retenus par le processeur se compensent en un seul dépôt. Le bundle écrit chaque versement en une
écriture qui explique son dépôt, à la manière d'A2X : le dépôt au débit de la banque, les ventes au crédit avant leurs
taxes et les remboursements au débit, chaque taxe au crédit par son code de taux, nette de ses remboursements, les frais
au débit, les cartes-cadeaux vendues au crédit de leur passif. Le rapprochement bancaire fait alors correspondre une
ligne du relevé à une écriture.

Ce sur quoi le dépôt et son activité ne s'accordent pas va à un compte d'écart, pour que l'écriture s'équilibre et que
l'écart reste visible. Une taxe sans compte arrête l'export plutôt que d'aboutir ailleurs. Les comptes sont nommés par
configuration ; les écritures sont écrites en CSV, en Beancount ou en Ledger, ou dans un format de l'application.

Les versements viennent de l'application, qui les lit chez son processeur ; un reçu ou une note de crédit de
phil/commerce-bundle devient une vente ou un remboursement d'un versement par `ReceiptActivity`.

## État

| Partie | État |
|---|---|
| `Payout` et son `Activity` : ventes, remboursements, frais, cartes-cadeaux vendues | Implémenté et testé |
| `PayoutJournal` : une écriture équilibrée par versement, l'écart en vue | Implémenté et testé |
| `ChartOfAccounts`, `Account`, `JournalEntry` et `Posting` | Implémenté et testé |
| `AccountingExporter` et `phil:accounting:export` | Implémenté et testé |
| Les formats `csv`, `beancount` et `ledger` | Implémenté et testé |
| `ReceiptActivity` : un reçu ou une note de crédit de phil/commerce-bundle en vente ou en remboursement | Implémenté et testé |
| Les versements de Stripe et de Square, lus dans leurs rapports | Prévu |
| L'API d'un logiciel comptable, QuickBooks Online ou Xero | Prévu |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Les versements, leur écriture, les formats et la commande. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sa cible de fuzz et sa barre de mutation. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\AccountingExportBundle\PhilAccountingExportBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_accounting_export.yaml
phil_accounting_export:
    source: App\Accounting\ProcessorPayouts
    accounts:
        taxes: { GST: 'Liabilities:Taxes:GST', QST: 'Liabilities:Taxes:QST' }
```

```sh
bin/console phil:accounting:export 2026-12-01 2026-12-31 --format=beancount >> books/2026.beancount
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2 ou plus récent et phil/commerce-bundle.

Le bundle exige aussi `phil/ddd-bundle` 0.5, 0.6 ou 0.7, le vocabulaire commun des bundles qui ont une couche Domain,
qui amène `phil/ddd`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
