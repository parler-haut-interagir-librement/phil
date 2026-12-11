<!-- phil-dev source-sha256=0d0ee0b184c265d38f37cdd19f26f22da4b4fe1d4e595e8b64ff6c4288d91677 -->
# phil/trade-in-bundle

**Racheter des articles usagés contre un crédit en magasin ou de l'argent : une liste de rachat par état, des offres vérifiées à l'inspection et un registre des achats.**

phil/trade-in-bundle est un bundle Symfony.

Une boutique qui rachète des articles usagés tient une liste de rachat : pour chaque article qu'elle prend, un prix en
argent par état, de neuf à mauvais, et au plus combien d'unités une reprise peut en apporter. Chaque prix est celui de
la boutique ; aucun n'est lu en direct sur une place de marché. Le vendeur prend le prix en argent, ou un crédit en
magasin majoré d'une part que la boutique fixe, 25 % par exemple : le crédit reste dans la boutique.

Une reprise se fait en deux temps. L'offre estime ce que le vendeur déclare — chaque article, son état, sa quantité —
d'après la liste de rachat, et reste valide un certain nombre de jours. L'inspection met un prix sur ce que la boutique
voit : un article dans l'état déclaré garde son prix offert tant que l'offre est valide ; un article dans un autre état
prend le prix de rachat de cet état, jamais plus que l'offre ; une fois l'offre expirée, la liste du jour s'applique. La
boutique peut prendre moins d'unités que déclaré, ou aucune.

Le vendeur choisit ensuite. Le crédit est accordé comme crédit en magasin de phil/commerce-stored-value-bundle, sous une
clé de la reprise, pour qu'un paiement repris après un échec ne l'accorde jamais deux fois. L'argent n'est consigné que
pour un vendeur dont la boutique a vérifié l'identité ; une boutique soumise à une loi qui l'exige à chaque achat la
vérifie aussi pour le crédit. Chaque achat à l'identité vérifiée figure au registre des achats, avec ses articles, leur
état et ce qui a été payé. Le vendeur peut aussi refuser, et garder ses articles.

## État

| Partie | État |
|---|---|
| La liste de rachat : un prix en argent par article et par état, une limite d'unités, la majoration du crédit | Implémenté et testé |
| `TradeIn` : offre, inspection, montant offert, paiement en crédit ou en argent, refus | Implémenté et testé |
| `TradeInDesk` : ce que la boutique fait d'une reprise, chaque changement dans une transaction | Implémenté et testé |
| Le crédit accordé par phil/commerce-stored-value-bundle, une seule fois sous sa clé | Implémenté et testé |
| L'identité du vendeur avant l'argent, ou avant tout paiement ; le registre des achats | Implémenté et testé |
| Reprises et liste de rachat gardées par Doctrine DBAL, ou en mémoire | Implémenté et testé |
| Les articles entrés en stock comme usagés, par l'application au moyen de `TradedInStock` | Implémenté et testé |
| Formulaires, pages et administration de la liste de rachat | Ceux de l'application |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, et les tables à migrer. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | La liste de rachat, les offres, les inspections, les paiements et le registre des achats. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sa cible de fuzz et son seuil de mutation. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle::class => ['all' => true],
Phil\TradeInBundle\PhilTradeInBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_trade_in.yaml
phil_trade_in:
    credit_bonus_percent: '25'
```

```php
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\ValueObject\Inspection;
use Phil\TradeInBundle\Domain\ValueObject\Item;

$buylist->set('CARD-123', Condition::Good, Money::of(400, Currency::of('CAD')));

$tradeIn = $desk->quote('customer-42', Currency::of('CAD'), [Item::of('CARD-123', 'A card', Condition::Good, 3)]);
$desk->inspect($tradeIn->id, [Inspection::of(0, Condition::Good, 3)]);
$desk->payInCredit($tradeIn->id); // 15.00 CAD of store credit: 12.00 and its 25 % bonus
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-json` et `ext-mbstring`, Symfony 8.2 ou une version plus récente,
Doctrine DBAL 4.6 et ORM 3.8, phil/commerce-stored-value-bundle et phil/money.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
