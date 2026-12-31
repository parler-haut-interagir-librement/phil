<!-- phil-dev source-sha256=f660b7f1337722eb296a2eea4f2738ef282199f4799edd48e797b3a64a18c564 -->
# phil/commerce-payment-plans-bundle

**Le paiement en versements pour le noyau de commerce : montant minimal, date butoir, délai pour corriger un paiement
refusé, et rien d'expédié avant le dernier paiement.**

phil/commerce-payment-plans-bundle est un bundle Symfony.

Une boutique offre de payer une commande en versements, selon des conditions qu'elle nomme dans sa configuration :
combien de versements, à quel intervalle, à partir de quel total de commande — taxes et livraison comprises —, avant
quelle date butoir, et pendant combien de jours un versement refusé peut encore être payé. L'acheteur voit l'échéancier
avant de payer le premier versement à la caisse ; les autres échoient à un intervalle l'un de l'autre. Un mois compté
à partir du 31 tombe le dernier jour d'un mois plus court, sans dériver ensuite. Le total est partagé également, et les
cents restants vont aux premiers versements : le même total donne toujours le même échéancier.

À l'approche de la date butoir, moins de versements sont offerts ; quand moins de deux y tiennent, le plan n'est plus
offert. Un plan copie son échéancier et son délai de correction à son ouverture : un changement des conditions ne
touche que les commandes passées après lui.

Chaque plan ouvre une vente différée de `phil/commerce-bundle` dont le dépôt est le premier versement, dont les biens
sont mis de côté dès la commande et ne partent qu'une fois la vente soldée : `DeferredSales::mayFulfil()` reste faux
jusqu'au dernier versement, pour tout module qui expédie. Un paiement plus grand que demandé paie d'avance les
versements suivants ; un remboursement rend de nouveau dus les versements qu'il découvre, avec un délai de correction à eux.

Quand le prélèvement d'un versement dû est refusé, l'acheteur apprend jusqu'à quand le corriger : sa date d'échéance
plus le délai de correction, qu'un refus ne déplace pas. Un plan toujours impayé après ce délai tombe en défaut, et ses
biens sont libérés.

La mise de côté au comptoir est un plan dont le premier versement est le dépôt ; le dépôt d'un revendeur avec le solde
demandé plus tard est un plan de deux versements. Le crédit d'un prêteur tiers n'en fait pas partie : c'est du
crédit, soumis aux règles du crédit à la consommation.

## État

| Partie | État |
|---|---|
| Conditions de la configuration : nombre, intervalle, minimum, date butoir, délai de correction | Implémenté |
| Échéancier : partage égal, cents aux premiers versements, mois ramenés à leur dernier jour | Implémenté |
| Plans : versements payés à mesure que les paiements les couvrent, paiement d'avance, remboursements, fin | Implémenté |
| Versements refusés, délai de correction, défaut et annulation | Implémenté |
| Vente différée du commerce : biens mis de côté, rien d'expédié avant le dernier versement | Implémenté |
| Stockage dans deux tables par DBAL, ajoutées au schéma de l'ORM, ou en mémoire | Implémenté |
| Prélèvement d'un versement sur le moyen de paiement enregistré de l'acheteur | Laissé à l'application, par `PaymentPlans::due()` |
| Remboursement d'un plan en défaut ou annulé | Laissé à l'application, selon ses conditions de vente |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Offrir un plan, l'ouvrir, prélever, refus, défauts. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements à écouter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et sa cible de fuzzing. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\CommercePaymentPlansBundle\PhilCommercePaymentPlansBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_commerce_payment_plans.yaml
phil_commerce_payment_plans:
    plans:
        three_months:
            instalments: 3
            interval: P1M
            currency: CAD
            minimum: '150.00'
            grace_days: 7
```

```php
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\Money\Money;

$paymentPlans->offers($order, $clock->now());                    // the terms offered for this order
$schedule = $paymentPlans->preview($order, 'three_months', $clock->now());   // 66.67, 66.67, 66.66 for 200.00

// once the buyer accepts it, often in a later request: a schedule that changed since then is refused
$accepted = array_map(static fn (Instalment $instalment): Money => $instalment->amount, $schedule);
$entityManager->wrapInTransaction(static fn () => $paymentPlans->open($order, 'three_months', $clock->now(), $accepted));
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension mbstring ; Symfony 8.2 ou une version plus récente ;
`phil/commerce-bundle` et Doctrine DBAL 4.6 ou une version plus récente.

Le bundle exige aussi `phil/ddd-bundle` 0.5, 0.6 ou 0.7, le vocabulaire commun des bundles qui ont une couche Domain,
qui amène `phil/ddd`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement.
Voir [LICENSE](LICENSE).
