<!-- phil-dev source-sha256=43d7dc35b50a57d09115fe50b2a458763a5fc0b5febc4875fbf9cc394aa07d7f -->
# phil/invoicing-bundle

**Des factures hors du panier : numérotées sans trou, échéances et escomptes de règlement, paiements partiels, annulations et relances.**

phil/invoicing-bundle est un bundle Symfony.

Une facture réclame à un client ce que le panier ne vend pas : un service, un contrat, une soumission acceptée. Elle est
rédigée en brouillon, ses lignes ajoutées et retirées, puis émise : elle prend le numéro suivant de sa propre série
dans le registre des documents de phil/commerce-bundle, sans trou, sa date, ses conditions et son échéance, et ne change
plus jamais ensuite. Chaque ligne porte ses taux de phil/tax, arrondis sur la ligne, et la facture additionne chaque
taxe par son code.

Les paiements entrent à mesure qu'ils sont reçus, chacun sous la référence du processeur ou de la banque, qu'une facture
ne prend qu'une fois ; un paiement au-dessus du solde est refusé. Le paiement qui ramène le solde à zéro règle la
facture. Des conditions comme « 2 % 10, net 30 » donnent un escompte au client qui règle pendant sa période : le solde
moins l'escompte règle alors la facture, et l'escompte est noté comme pris. Une facture sur laquelle rien n'a été payé
peut être annulée, son numéro restant utilisé.

Une exécution quotidienne relance les clients de leurs factures en retard, une fois par étape de la politique — par
défaut 1, 7 et 30 jours après l'échéance —, par l'expéditeur que nomme l'application. Une relance qui échoue est tentée
de nouveau à l'exécution suivante.

## État

| Partie | État |
|---|---|
| `Invoice` : brouillon, lignes, émission, paiements, escompte de règlement, annulation, relances, solde | Implémenté et testé |
| `InvoiceLine`, `Customer`, `Payment`, `PaymentTerms` et `ReminderPolicy` | Implémenté et testé |
| `InvoiceDesk` : ce que l'application fait des factures, chaque changement dans une transaction | Implémenté et testé |
| Les numéros du registre des documents de phil/commerce-bundle, série `invoice` | Implémenté et testé |
| Les factures gardées par Doctrine DBAL, ou en mémoire | Implémenté et testé |
| `phil:invoicing:remind`, les relances quotidiennes | Implémenté et testé |
| Les factures d'un client dans ses demandes d'accès et d'effacement, avec phil/privacy-bundle | Implémenté et testé |
| Le PDF d'une facture et son courriel, par l'application au moyen d'`InvoiceSender` | Prévu |
| Un lien de paiement du solde, Factur-X, les factures récurrentes | Prévu |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, et la table à migrer. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Le brouillon, l'émission, les paiements, les escomptes, les annulations, les relances et les renseignements personnels. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sa cible de fuzz et sa barre de mutation. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\InvoicingBundle\PhilInvoicingBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_invoicing.yaml
phil_invoicing:
    terms: { net_days: 30 }
    sender: App\Invoicing\MailedInvoices
```

```php
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\Money\Currency;
use Phil\Money\Money;

$invoice = $desk->draft(Customer::of('C-42', 'Ann Example', 'ann@example.org'), Currency::of('CAD'));
$desk->addLine($invoice->id, InvoiceLine::of('Consulting, November', 12, Money::of(9_500, Currency::of('CAD')), $rates));
$desk->issue($invoice->id);
$desk->send($invoice->id);
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-filter`, `ext-json` et `ext-mbstring`, Symfony 8.2 ou plus récent,
Doctrine DBAL 4.6 et phil/commerce-bundle.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
