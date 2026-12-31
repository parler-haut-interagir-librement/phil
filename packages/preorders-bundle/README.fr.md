<!-- phil-dev source-sha256=858f6e2cb029df7228e8ee120ab98216c862ecddebfb243b6cb285fe17900bd8 -->
# phil/preorders-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/preorders-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/preorders-bundle)

**Prenez des précommandes pour ce qui sort plus tard : un acompte maintenant, le solde facturé à la sortie, des
commandes modifiables jusqu'au verrouillage, les articles numériques livrés aussitôt.**

phil/preorders-bundle est un bundle Symfony.

Une sortie est annoncée avec une date estimée. Les commandes l'attendent avec un acompte, par les ventes différées de
phil/commerce-bundle, et restent modifiables jusqu'à son verrouillage ; à sa sortie, chaque acheteur est avisé, puis
leurs soldes sont appelés par lots. Les lignes livrées à l'achat, un PDF par exemple, partent tout de suite, les autres
une fois la commande facturée.

- Une sortie par commande, donc un seul solde différé par commande ; 100 lignes au plus.
- Un verrouillage à une heure fixée ou à la main : plus de nouvelle précommande ni de changement ensuite, mais le
  retrait reste possible jusqu'à la facturation. Le verrouillage est une fermeture douce : son heure peut être déplacée
  et une sortie verrouillée rouverte, jusqu'à sa sortie.
- Des rappels avant le verrouillage, deux semaines avant et chaque semaine par défaut, que chaque acheteur peut
  arrêter ; `phil:preorders:remind`.
- Un avis de sortie à chaque acheteur, une semaine avant par défaut : un solde n'est appelé qu'une fois son avis confirmé.
- Une garantie de prix : l'acheteur ne paie jamais plus que le plus bas des totaux annoncés pour ce qu'il a commandé,
  plus ce qu'il a ajouté à son prix d'alors, un plafond que le noyau commerce applique.
- Une date repoussée, avec un événement pour les acheteurs ; une sortie abandonnée annule ses précommandes ouvertes,
  chacune annoncée à l'application jusqu'à ce qu'elle confirme le remboursement.
- Une précommande dont l'acompte n'a jamais été payé expire à la sortie au lieu d'être facturée.
- Une précommande facturée ou expirée est annoncée à l'application jusqu'à ce qu'elle la confirme, pour qu'aucun solde
  appelé ne reste sans débit.
- Magasins Doctrine DBAL et en mémoire ; `phil:preorders:release`, qui reprend là où elle s'est arrêtée.

## État

| Partie | État |
|---|---|
| `PhilPreordersBundle` et sa configuration `phil_preorders` | Implémenté et testé |
| Sorties, précommandes, facturation à la sortie, `phil:preorders:release` | Implémenté et testé |
| Avis de sortie avant le solde, garantie de prix | Implémenté et testé |
| Rappels avant le verrouillage, fermeture douce déplacée ou défaite | Implémenté et testé |
| Magasins Doctrine DBAL et en mémoire | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Précommandes](doc/fr/preorders.md) | Sorties, précommandes, verrouillage, sortie, et ce que fait l'application. |
| [Mise à niveau](UPGRADE.fr.md) | Ce qui change d'une version à la suivante, et ce qu'une application doit faire. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\PreordersBundle\PhilPreordersBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_preorders.yaml
phil_preorders: ~
```

```php
$preorders->announce('deck-2', new DateTimeImmutable('2027-03-01'));
$preorders->place($order, 'deck-2', Deposit::share(2_000), ['product:deck-2-pdf']);
$preorders->release('deck-2');
```

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente.

Le bundle exige aussi `phil/ddd-bundle` 0.5, 0.6 ou 0.7, le vocabulaire commun des bundles qui ont une couche Domain,
qui amène `phil/ddd`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
