<!-- phil-dev source-sha256=63bfd8a6f939b70654eecc177647c16822b6488e3734991f637ecb8bf03693ad -->
# phil/expenses-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/expenses-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/expenses-bundle)

**Des notes de frais pour Symfony : remboursements ou factures sous une politique montrée à chaque demandeur, pièces
justificatives privées, kilométrage et taxes récupérables, approuvées par une autre personne que le demandeur, deux
fois au-dessus d'un seuil, payées, répétées, et publiées en montants publics.**

phil/expenses-bundle permet aux membres d'une organisation de réclamer ce qu'ils ont dépensé pour elle — un billet de
train, un dîner avec une conférencière, un trajet vers un événement — ou d'apporter la facture d'un fournisseur à
payer. Une note de frais s'écrit comme un brouillon de lignes, chacune dans une catégorie de la politique de
l'organisation : un montant dépensé, dont les taxes récupérables qu'il comprend sont retirées aux taux que nomme la
catégorie, ou une distance parcourue au taux que l'organisation publie. Les reçus et les factures restent dans le
stockage privé de l'application ; la note de frais y renvoie.

La politique est un texte que chaque demandeur lit avant de soumettre, et des règles vérifiées à la soumission : un
reçu au-dessus d'un seuil, une limite par catégorie, la facture jointe. Une note qui y contrevient est refusée avec
chaque manquement, à montrer au demandeur ; une note soumise garde le SHA-256 du texte de la politique sous laquelle
elle l'a été.

Personne n'approuve, ne refuse, ne renvoie ni ne paie une note de frais qu'il a faite, et au-dessus d'un seuil une
note demande deux approbations de deux personnes différentes. Un réviseur peut renvoyer une note à son brouillon avec
ce qu'il faut changer. Chaque étape s'inscrit au journal de la note, avec qui l'a faite, et part en événement :
l'approbation porte les montants hors taxes par compte du plan comptable, et les taxes à récupérer, pour la
comptabilité.

Une note peut se répéter à quelques mois d'intervalle — un loyer, un abonnement — : une commande quotidienne rédige la
suivante, datée de l'occurrence, que son demandeur complète avec les reçus de la période. Le registre public donne,
pour une période, les notes approuvées telles que tout le monde peut les lire : un titre, un total et la part de chaque
catégorie, jamais qui a demandé, qui a été payé, ni un reçu.

Qui peut réviser ou payer revient à l'application, avec ses propres rôles ; le bundle refuse seulement ce qu'aucun rôle
ne permet.

C'est un bundle Symfony ; avec DoctrineBundle, les notes, les lignes, les reçus et les journaux sont mappés sur leurs
modèles du Domain et stockés.

## État

| Partie | État |
|---|---|
| La politique : son texte et son empreinte, des catégories avec un compte, des taxes et une limite, des seuils, un taux de kilométrage | Implémenté et testé |
| Notes de remboursement ou de facture, lignes dépensées ou parcourues, reçus en renvoi | Implémenté et testé |
| Taxes récupérables retirées de chaque montant, kilométrage au taux publié arrondi au cent | Implémenté et testé |
| La politique vérifiée à la soumission, chaque manquement donné | Implémenté et testé |
| Approbation par une autre personne que le demandeur, deux fois par deux personnes au-dessus d'un seuil | Implémenté et testé |
| Refus, renvoi au brouillon, retrait, paiement avec sa référence | Implémenté et testé |
| Répétition aux 1 à 12 mois, le brouillon suivant fait par la commande quotidienne | Implémenté et testé |
| Le registre public, sans personnes ni reçus | Implémenté et testé |
| Journal de chaque étape, événements pour les courriels et la comptabilité de l'application | Implémenté et testé |
| Les notes de frais dans une demande d'accès de phil/privacy-bundle | Implémenté et testé |
| Stockage sur Doctrine | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables, la commande quotidienne. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Notes de frais](doc/fr/expenses.md) | Les notes, la politique, les reçus, les révisions, les répétitions, le registre public. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements à écouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment les lancer. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\ExpensesBundle\PhilExpensesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_expenses.yaml
phil_expenses:
    currency: CAD
    policy: |
        Claim within 60 days. Keep every receipt above 25 $.
    receipt_required_above: '25.00'
    second_approval_above: '1000.00'
    mileage: { rate: '0.70', unit: km }
    taxes: { GST: '5', QST: '9.975' }
    categories:
        meals: { label: Meals, account: '5100', taxes: [GST, QST], limit: '80.00' }
        travel: { label: Travel, account: '5200' }
```

```php
$claim = $expenses->draft(ClaimKind::Reimbursement, 'user-42', 'Conference in Québec', null, $now);
$expenses->addLine($claim->id, 'user-42', 'meals', $day, 'Dinner with the speaker', Money::ofDecimal('64.30', $cad));
$expenses->attachReceipt($claim->id, 'user-42', 1, new ReceiptFile('receipts/9f2c.jpeg', 'dinner.jpeg', 'image/jpeg'), $now);
$expenses->addMileage($claim->id, 'user-42', 'travel', $day, 'Montréal to Québec and back', Distance::read('512'));
$expenses->submit($claim->id, 'user-42', $now);   // ExpenseSubmitted
$expenses->approve($claim->id, 'user-7', $now);    // ExpenseApproved, by account
```

## Prérequis

PHP 8.5 ou une version plus récente et Symfony 8.2 ou une version plus récente ; Doctrine ORM 3.8 ou une version plus
récente pour le stockage.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
