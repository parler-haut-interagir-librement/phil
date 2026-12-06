<!-- phil-dev source-sha256=d78fea623908c1e646e86d46cb0722a0d38e674c5a1a4233ae1153df8edb32c0 -->
# phil/trust-levels-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/trust-levels-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/trust-levels-bundle)

**Laissez les membres gagner des droits à mesure qu'ils montrent qu'on peut leur faire confiance, dans Symfony : une
échelle en configuration, des niveaux gardés dans Doctrine, des évaluations planifiées, des membres de confiance qui
masquent.**

phil/trust-levels-bundle apporte les niveaux de confiance de `phil/trust-levels` dans une application Symfony.
L'**échelle** — les niveaux nommés, ce qui atteint et garde chacun, les privilèges qu'ils ouvrent — s'écrit dans la
configuration et se vérifie à la construction du conteneur. Le niveau de chaque membre et le porteur de chaque
pseudonyme sont gardés dans deux tables Doctrine DBAL, sous un préfixe, ajoutées au schéma que génère l'ORM pour
qu'une migration les crée.

L'application mesure ses membres : elle implémente une interface qui donne l'**activité** d'un membre — sa date
d'inscription, les décomptes d'actes comme les contributions approuvées ou les signalements retenus — et qui liste les
membres à évaluer. Le bundle évalue un membre à la demande, par un message de Messenger qui ne porte que l'identifiant
du membre, par la commande `phil:trust-levels:evaluate`, ou tous les membres selon un horaire du planificateur de
Symfony, pour que les décomptes sur une fenêtre fassent baisser le niveau d'un membre qui n'agit plus. Les octrois,
les restrictions et les levées faits à la main passent par le même service. Chaque changement d'un membre s'exécute
sous le verrou de ce membre, de symfony/lock, pour qu'une évaluation n'écrase jamais un octroi fait au même moment.

Avec phil/moderation-bundle installé, les membres dont le niveau ouvre `hide_content` sont les masqueurs de confiance
de la modération : ils masquent un contenu sur-le-champ, jusqu'à ce qu'un modérateur le révise. Tout paquet qui
interroge le service `TrustLevels` — créer un groupe, publier des liens — lit les mêmes niveaux.

Avec phil/privacy-bundle installé, le niveau d'un membre, les niveaux fixés pour lui et par lui, et les pseudonymes
qu'il porte répondent à sa demande d'accès, et son effacement les supprime. Avec phil/notifications-bundle, un membre
apprend que son niveau monte — « vous pouvez maintenant publier des liens » — ou baisse, par des identifiants seulement.

Chaque service ne garde aucun état entre les requêtes et s'exécute en mode worker.

## État

| Partie | État |
|---|---|
| `PhilTrustLevelsBundle` et sa configuration `phil_trust_levels`, l'échelle vérifiée à la construction | Implémenté et testé |
| Les magasins Doctrine DBAL des niveaux et des pseudonymes, leurs tables dans le schéma de l'ORM | Implémenté et testé |
| Les évaluations à partir de la source d'activité de l'application : un membre, tous les membres page par page, octrois, restrictions, levées | Implémenté et testé |
| Un verrou par membre avec symfony/lock | Implémenté et testé |
| Les messages et les handlers de Messenger, l'horaire du planificateur, la commande `phil:trust-levels:evaluate` | Implémenté et testé |
| Les masqueurs de confiance de phil/moderation-bundle | Implémenté et testé |
| Les pseudonymes tirés d'une clé configurée | Implémenté et testé |
| L'exportation et l'effacement des niveaux et des pseudonymes d'un membre par phil/privacy-bundle | Implémenté et testé |
| Les notifications des privilèges qu'un changement a ouverts ou fermés, par phil/notifications-bundle | Implémenté et testé |
| La recette Flex : le bundle enregistré, sa configuration, la clé des pseudonymes tirée de l'environnement | Implémenté et testé |
| Les magasins sur MySQL 8.4 et PostgreSQL 17 | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Évaluations](doc/fr/evaluations.md) | La source d'activité, l'évaluation d'un membre ou de tous, par message, commande et horaire, les niveaux fixés à la main, le verrou par membre. |
| [Stockage](doc/fr/storage.md) | Les deux tables, leurs colonnes, le fonctionnement d'une sauvegarde, les migrations. |
| [Modération et autres paquets](doc/fr/integrations.md) | Les masqueurs de confiance de phil/moderation-bundle, les pseudonymes, l'exportation et l'effacement de phil/privacy-bundle, les avis de phil/notifications-bundle, les paquets qui demandent un privilège. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les messages et les événements, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester du code qui vérifie la confiance. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/trust-levels-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_trust_levels.yaml` et ajoute
`TRUST_PSEUDONYMS_KEY` à `.env`. Sans Flex :

```php
// config/bundles.php
Phil\TrustLevelsBundle\PhilTrustLevelsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_trust_levels.yaml
phil_trust_levels:
    evaluation:
        activity_source: App\Trust\MemberActivity
        schedule: true
```

```php
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevelsBundle\Application\Evaluations;

final readonly class PostController
{
    public function __construct(private TrustLevels $trust, private Evaluations $evaluations) {}

    public function publish(string $member): void
    {
        if (!$this->trust->allows($member, Privilege::POST_LINKS)) {
            // keep the links out of the post
        }

        // after the contribution is approved
        $change = $this->evaluations->evaluate($member);
        // $change?->unlocked === ['post_links', 'post_images']
    }
}
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente et Doctrine DBAL 4.6 ou une version plus
récente. symfony/lock, symfony/messenger, symfony/scheduler, symfony/console, doctrine/orm, phil/moderation-bundle,
phil/privacy-bundle et phil/notifications-bundle sont facultatifs : chaque partie est branchée quand son paquet est
installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
