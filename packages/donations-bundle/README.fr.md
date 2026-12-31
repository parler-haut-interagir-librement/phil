<!-- phil-dev source-sha256=262d6c64fe5d78820ca7e665383c712b92b5cb83fb998a4f1daf8410dc8a30ad -->
# phil/donations-bundle

**Des dons ponctuels ou mensuels par le commerce, à des fonds aux objectifs que le sociofinancement réutilise.**

phil/donations-bundle est un bundle Symfony.

Un donateur donne à un fonds — une cause, un projet, le fonds général d'un organisme — une fois ou chaque mois, par le
panier et la caisse de `phil/commerce-bundle` : un don est une ligne de type `donation`, vendue à zéro, dont le
donateur choisit le montant dans les bornes du fonds, comme le prix libre du commerce. À côté du montant, le donateur
peut faire le don au nom de quelqu'un, en hommage ou en mémoire, avec une adresse pour l'en aviser ; laisser un
message, privé à moins qu'il choisisse de le montrer ; et rester anonyme. Un fonds qui offre un pourboire à la
plateforme le suggère après un choix de zéro, jamais présélectionné, sur une ligne à part sous sa propre catégorie de
taxe.

Une fois la commande payée en entier, chaque don est enregistré ; le premier don mensuel ouvre un engagement qui revient
le même jour chaque mois, le dernier jour d'un mois plus court à sa place, jusqu'à ce que le donateur le mette en pause
ou l'annule. Avec `phil/commerce-subscription-bundle`, un abonnement prélève chaque mois. Un remboursement retire la
même part de chaque don de sa commande, pourboire compris.

Un fonds peut viser un objectif : son solde, ou le budget d'une année — les dons ponctuels des douze derniers mois et
douze mois de chaque engagement actif —, à partir d'un montant de départ recueilli ailleurs, en un ou plusieurs
paliers. Les paliers sont les jalons d'un objectif de `phil/milestones` : une page de sociofinancement les réutilise
comme objectifs supplémentaires. La barre d'un objectif est logarithmique sous 30 %, pour que les premiers dons se
voient, et linéaire ensuite ; un reçu ou un remerciement rappelle l'objectif à partir du même état.

Chaque don reçu est suivi d'un remerciement, d'un avis à la personne que le donateur a nommée et, pour un organisme de
bienfaisance enregistré, d'un reçu fiscal officiel qu'émet `phil/receipt-email`. Savoir si un don donne droit à un reçu,
selon les règles de l'Agence du revenu du Canada, reste la décision de l'organisme.

## État

| Partie | État |
|---|---|
| Fonds de la configuration : bornes, montants suggérés, dons mensuels, pourboires | Implémenté |
| Dons dans le commerce : lignes, options, lignes de pourboire, catégories de taxe | Implémenté |
| Dons enregistrés au paiement, remboursements retirés | Implémenté |
| Engagements mensuels : échéances, prélèvements, pause, reprise, annulation | Implémenté |
| Objectifs de financement : solde ou budget annuel, montant de départ, paliers, barre | Implémenté |
| Stockage dans deux tables par DBAL, ajoutées au schéma de l'ORM | Implémenté |
| Prélever un engagement | Par `phil/commerce-subscription-bundle` quand il est inscrit ; sinon par l'application, avec `Pledges::due()` |
| Remerciement, et avis d'un don fait au nom de quelqu'un | Implémenté |
| Reçus fiscaux des organismes de bienfaisance enregistrés, un par don ou par année, par `phil/receipt-email` | Implémenté |
| Demandes d'accès et d'effacement, par `phil/privacy-bundle` | Implémenté |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Les fonds, les dons dans le panier, l'enregistrement, les engagements et les objectifs. |
| [La suite d'un don](doc/fr/follow-ups.md) | Le remerciement, l'avis, les reçus fiscaux. |
| [Renseignements personnels](doc/fr/privacy.md) | L'accès, l'effacement, la conservation. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements à écouter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

Avec Symfony Flex, la recette inscrit le bundle et écrit `config/packages/phil_donations.yaml` :

```yaml
# config/packages/phil_donations.yaml
phil_donations:
    funds:
        general:
            title: General fund
            currency: CAD
            minimum: '5.00'
            maximum: '10000.00'
            suggested: ['25.00', '50.00', '100.00']
            goal: { basis: annual_budget, starting: '1200.00', steps: { budget: '30000.00' } }
```

```php
$modifier->add($cart, SellableReference::of('donation', 'general:monthly'), 1, $context, LineConfiguration::of([
    'amount' => OptionValue::chosen('2500'), // 25.00 CAD each month
]));

$goals->standing('general', $clock->now())?->barWidth; // from 0 to 10000
```

## Prérequis

PHP 8.5 ou plus récent, avec les extensions filter et mbstring ; Symfony 8.2 ou plus récent ; `phil/commerce-bundle` et
Doctrine DBAL 4.6 ou plus récent.

Le bundle exige aussi `phil/ddd-bundle` 0.5, 0.6 ou 0.7, le vocabulaire commun des bundles qui ont une couche Domain,
qui amène `phil/ddd`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement.
Voir [LICENSE](LICENSE).
