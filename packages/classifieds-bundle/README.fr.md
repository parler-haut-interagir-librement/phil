<!-- phil-dev source-sha256=b44bc5a95e2fb1c79db12b8ebd67e8e8dea772a7f22d68d03273698b2cc9af45 -->
# phil/classifieds-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/classifieds-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/classifieds-bundle)

**Des petites annonces entre membres : vendre, donner ou échanger, avec des catégories, des photos, des réponses que
l'auteur accepte, une modération, et aucun paiement pris par le site.**

phil/classifieds-bundle fait vivre les petites annonces d'une communauté dans une application Symfony : ce qu'un membre
vend, donne ou veut échanger. Une petite annonce est une annonce de `phil/listings` : elle vit 30 jours, se prolonge, se
relance, se modère et se signale selon ses règles. Le bundle ajoute ce qu'il faut à une petite annonce. Le site déclare
ses catégories et leurs propres champs ; une annonce a un prix, des photos gardées par `phil/media-bundle` et un secteur,
avec un lieu exact que seul un membre accepté peut lire.

Un membre intéressé répond, et l'auteur accepte ou refuse : l'application met alors les deux en contact. L'article peut
changer de mains pendant un événement du site, aux heures où l'auteur y est, ou dans un des lieux publics que le site
propose. Une catégorie dont les produits sont souvent rappelés montre un avertissement et la liste officielle des
rappels. Le site ne prend aucun paiement et ne garde aucun argent.

Le bundle donne les services et les gabarits d'une annonce, en anglais et en français. Les pages et les formulaires
reviennent à l'application, qui appelle les services.

## État

| Partie | État |
|---|---|
| Annonces : brouillons, modification pendant 24 heures, prolongation, relance, fermeture | Fait et testé |
| Catégories et leurs champs, avis de rappel, âges minimums | Fait et testé |
| Photos par `phil/media-bundle` | Fait et testé |
| Réponses : envoyées, acceptées, refusées, retirées | Fait et testé |
| Recherche, modération, signalements, expiration, purge | Fait et testé |
| Remise pendant les événements de `phil/calendar-bundle` | Fait et testé |
| Lieux publics proposés pour la remise | Fait et testé |
| Demandes d'accès et d'effacement de `phil/privacy-bundle` | Fait et testé |
| Gabarits, données structurées, anglais et français | Fait et testé |
| La recette Flex : le bundle et sa configuration, éteint tant que ses deux services manquent | Fait et testé |
| Pages, formulaires et messages aux membres | Pas ici : ceux de l'application, sur les services |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, les bundles, les tables, les deux services à donner, les commandes planifiées. |
| [Annonces](doc/fr/ads.md) | Écrire une annonce, ses photos, sa vie, les réponses, la recherche, les pages. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements, les gabarits, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et tester une application. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```yaml
# config/packages/phil_classifieds.yaml
phil_classifieds:
    categories:
        games:
            label: 'Board games'
            fields:
                condition:
                    type: choice
                    label: 'Condition'
                    required: true
                    choices: { new: 'New', used: 'Used' }
```

```php
use Phil\ClassifiedsBundle\Application\AdContent;
use Phil\ClassifiedsBundle\Application\Ads;
use Phil\ClassifiedsBundle\Domain\Description;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\Listings\ListingId;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Title;
use Phil\Money\Currency;
use Phil\Money\Money;

$id = ListingId::of('0197f3a0-5b1c-7c1e-9d1e-2f6f0a4b8c11');
$author = MemberId::of('member-1');
// $ads is the service Ads
$ads->draft($id, $author, new AdContent(
    Title::of('Cooperative board game'),
    'games',
    Description::of('Complete, played twice.'),
    Price::amount(Money::ofDecimal('25.00', Currency::of('CAD'))),
    Location::area('Rosemont', '12 Example Street'),
    ['condition' => ['used']],
));
$ads->submit($id, $author); // published, for 30 days
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-fileinfo`, `ext-intl` et `ext-mbstring` ; Symfony 8.2 ou une version plus
récente ; Doctrine ORM 3.8 ; `phil/listings`, `phil/media-bundle`, `phil/money`, `phil/structured-data` et `phil/url`.
`phil/calendar-bundle` et `phil/privacy-bundle` sont facultatifs.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
