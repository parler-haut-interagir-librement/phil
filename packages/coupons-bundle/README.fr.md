<!-- phil-dev source-sha256=254f0c880594b0b9b2fd3f649ce2d6ffcd761f5522bccec929795551494c6442 -->
# phil/coupons-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/coupons-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/coupons-bundle)

**Des codes promotionnels avec Symfony pour les dons, billets et adhésions vendus hors catalogue : limites par code,
lots, liens qui appliquent un code, usages comptés à la commande.**

phil/coupons-bundle est un bundle Symfony. Il garde les codes promotionnels à part des promotions du catalogue : un
code donne ici un rabais sur un don, un billet ou une adhésion, que l'application vend sans produits.

Une **offre** est le rabais : un pourcentage, un montant fixe, ou aucun rabais mais des articles cachés qu'elle
**débloque** — un billet gardé hors de la liste publique pour les commanditaires. Un **coupon** est un code qui donne
une offre, selon ses propres **conditions** : combien d'usages, pour quel client, un premier achat seulement, de quand à
quand, et un **budget** de rabais pour tous ses usages ensemble. Une offre a plusieurs codes, chacun avec ses limites :
un code sur un dépliant, un lot pour un partenaire, un code par membre.

Pendant que le client paie, `Coupons::check()` dit ce qu'un code donne à l'achat, ou pourquoi il ne donne rien —
inconnu, retiré, pas encore ouvert, échu, épuisé, budget dépensé, donné à quelqu'un d'autre, déjà utilisé par ce client,
pour un premier achat seulement, ou qui ne couvre rien dans l'achat —, un motif que l'application dit au client dans ses
mots, traduit en anglais et en français. Rien n'est compté alors : `Coupons::redeem()` compte l'usage **une fois la
commande passée**, en une seule étape atomique qui ne laisse jamais deux commandes passées en même temps dépasser une
limite, et `Coupons::release()` le rend si la commande est annulée.

Les codes sont lus comme une personne les tape — minuscules, espaces et traits d'union laissés de côté — et les codes
générés écartent les caractères qu'on confond en les lisant à voix haute. Un **lot** ne remplit jamais plus du centième
des codes que permet son format, pour qu'on ne trouve pas un code en essayant ses voisins, et un code retiré n'est
jamais redonné. Un **lien** comme `/donate?coupon=SPRING-26` garde le code dans la session, à travers la connexion,
jusqu'au paiement. Un code peut valoir **une fois par client** : public, mais chaque client l'utilise une fois.

Les codes choisis ailleurs sont **importés** d'un fichier CSV, chaque ligne vérifiée avant qu'aucune ne soit ajoutée.
Une **campagne** remet un code à chaque personne d'une liste et le lui envoie, par `phil/notifications-bundle` ;
envoyée de nouveau, elle envoie les mêmes codes. Avec `phil/commerce-bundle`, chaque commande payée émet un code pour
la prochaine commande du même client, qui le reçoit.

## État

| Partie | État |
|---|---|
| `PhilCouponsBundle` et sa configuration `phil_coupons` | Implémenté et testé |
| Les offres (pourcentage, montant, déblocage), les coupons et leurs conditions, la vérification et ses motifs | Implémenté et testé |
| Les usages comptés une fois la commande passée, en une seule étape atomique, et rendus à l'annulation | Implémenté et testé |
| Les codes lus avec indulgence, générés en lots, `phil:coupons:generate` | Implémenté, testé et fuzzé |
| Les codes une fois par client, comptés en une seule étape atomique | Implémenté et testé |
| L'import de codes en CSV, `phil:coupons:import` | Implémenté, testé et fuzzé |
| Les codes envoyés à une liste par `phil/notifications-bundle`, `phil:coupons:send` | Implémenté et testé |
| Le lien qui garde un code dans la session, le coupon de la prochaine commande, émis et envoyé à chaque `OrderPurchased` de `phil/commerce-bundle` | Implémenté et testé |
| Les offres, codes et usages dans Doctrine DBAL (quatre tables, ajoutées au schéma de l'ORM) ou en mémoire | Implémenté et testé |
| Une page d'administration | Pas écrit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Coupons](doc/fr/coupons.md) | Les offres, les codes et leurs conditions, la vérification, les usages, les lots, les imports, les liens, les codes envoyés à une liste et le coupon de la prochaine commande. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et ses cibles de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\CouponsBundle\PhilCouponsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_coupons.yaml
phil_coupons:
    next_order:
        offer: thank-you
```

```php
$coupons->define(Offer::percentage('members', 15, ['membership', 'ticket']));
$coupons->create('MEMBERS-2026', 'members', new Terms(maxUses: 500, endsAt: new DateTimeImmutable('2027-01-01')));

$purchase = new Purchase(Currency::of('CAD'), [new Item('ticket:gala', Money::of(8_000, Currency::of('CAD')))], $customerId);
$result = $coupons->check('members-2026', $purchase);   // Accepted, with ->discount, or a Refusal

// once the order is placed
$coupons->redeem('members-2026', $orderNumber, $purchase);
```

## Prérequis

PHP 8.5 ou plus récent avec mbstring, Symfony 8.2.2 ou plus récent avec Doctrine DBAL 4, un service d'horloge PSR-20
(FrameworkBundle en inscrit un avec `symfony/clock`) et `phil/money`.

Le bundle exige aussi `phil/ddd-bundle` 0.5, 0.6 ou 0.7, le vocabulaire commun des bundles qui ont une couche Domain,
qui amène `phil/ddd`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
