<!-- phil-dev source-sha256=ae362803e619c359c53d9261278efb6d070e67c8ab44d741cc4115849fd21b00 -->
# phil/expense-split

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/expense-split/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/expense-split)

**Les dépenses partagées d'un groupe : partages au cent près, taux de change figés, litiges et plan de règlement.**

phil/expense-split est une bibliothèque PHP.

Une équipe pendant une fin de semaine de jeu, des amis en voyage, des colocataires : l'un paie l'épicerie, l'autre
l'essence, un troisième la location, et à la fin chacun veut savoir qui doit quoi à qui. La bibliothèque garde les
membres du groupe, les dépenses que chacun a payées et pour qui, et les remboursements qu'ils ont notés, et dit où en
est chaque membre.

Une dépense se partage à parts égales, par parts entières, par pourcentages au centième ou par montants exacts. Les
montants sont des entiers de `phil/money` : les parts s'additionnent toujours à la dépense, au cent près, les cents
restants allant aux parts les plus arrondies vers le bas. Une dépense payée dans une autre devise garde son montant
payé et le taux du jour, donné par l'application, de sorte qu'un taux plus récent ne change jamais ce que doit le
groupe.

Le relevé de chaque membre distingue ce qu'il a payé, ce qu'il doit, ce qu'il a remboursé et ce qu'on lui a remboursé,
et ce qu'un litige retient : un membre que la dépense concerne peut la contester, et tant que le litige n'est pas
réglé, elle ne compte dans aucun solde. Le plan de règlement propose peu de remboursements, la plus grosse dette
payant la plus grosse créance d'abord ; les membres se paient comme ils l'entendent et le notent. Les justificatifs
et les participants ne sont montrés qu'aux membres qu'une dépense concerne, et un groupe peut s'ouvrir à qui détient
un lien secret, sans compte.

Le paiement dans l'application et la lecture des reçus par OCR ou par une IA externe n'en font pas partie, à dessein.

## État

| Partie | État |
|---|---|
| `Group` : membres, dépenses et remboursements, toujours valide ; relevés et dépenses que voit un membre | Fait |
| `Split` : à parts égales, par parts, par pourcentages ou par montants, à l'unité | Fait |
| `Expense` et `ExchangeRate` : une dépense dans une autre devise au taux de son jour | Fait |
| `Dispute` : une dépense tenue hors des soldes jusqu'au règlement du litige | Fait |
| `Settlement` et `SettlementPlan` : les remboursements notés, et ceux qui ramèneraient chaque solde à zéro | Fait |
| `SecretLink` : un groupe ouvert par un lien, sans compte, seule son empreinte gardée | Fait |
| `GroupJson` : la forme rangée d'un groupe, stricte, chaque erreur avec sa place | Fait |
| Un bundle Symfony : stockage, pages, notifications | Non prévu dans ce paquet |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Groupes, partages, devises, litiges, relevés, plan de règlement, liens et stockage. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/expense-split
```

```php
use Phil\ExpenseSplit\{Expense, Group, Member, Split};
use Phil\Money\{Currency, Money};

$cad = Currency::of('CAD');
$weekend = Group::of('weekend', 'Weekend of play', $cad, [Member::of('ana', 'Ana'), Member::of('ben', 'Ben')])
    ->withExpense(Expense::of('groceries', 'Groceries', 'ana', Money::ofDecimal('100.00', $cad),
        Split::equally('ana', 'ben'), new DateTimeImmutable('2026-12-11')));

$weekend->settlementPlan(); // Ben pays Ana 50.00
```

## Prérequis

PHP 8.5 ou une version plus récente, avec les extensions mbstring et sodium.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
