<!-- phil-dev source-sha256=2af4fba852bceae8452ee0a2c5afe6342246e60895da77b97a24b43f2e1a2bc8 -->
# phil/user-blocks-bundle

**Tenez les membres, groupes, domaines et mots indésirables loin d'un membre, dans Symfony : mesures et filtres de
mots dans Doctrine, effacés avec le compte, purgés une fois finis.**

phil/user-blocks-bundle apporte les mesures de `phil/user-blocks` dans une application Symfony. Un membre met en
sourdine, ignore ou bloque un autre membre, met en sourdine ou ignore un groupe ou un domaine, et garde des filtres de
mots qui avertissent ou masquent ; la cible n'en sait jamais rien. Le bundle inscrit le service `UserBlocks` que
chaque fonction interroge — le forum, les messages, les commentaires, les mentions, les réactions, les abonnements — et
garde les mesures et les filtres dans deux tables Doctrine DBAL, sous un préfixe, ajoutées au schéma que génère l'ORM
pour qu'une migration les crée.

Chaque question de la librairie est une seule requête sur ces tables : savoir si un membre peut mentionner un autre,
lui répondre ou lui écrire lit une paire de lignes, et savoir qui avertir parmi 1 000 destinataires prend trois
requêtes, quel que soit leur nombre. Une mesure ou un filtre fini n'est plus lu ; un message de Messenger, un horaire
du planificateur de Symfony ou la commande `phil:user-blocks:purge` rend sa ligne.

Avec phil/privacy-bundle installé, les mesures que tient un membre et ses filtres de mots répondent à sa demande
d'accès, jamais les mesures que d'autres tiennent sur lui, et son effacement supprime les deux, avec les mesures
tenues sur lui comme membre.

Chaque service ne garde aucun état entre les requêtes et s'exécute en mode worker.

## État

| Partie | État |
|---|---|
| `PhilUserBlocksBundle` et sa configuration `phil_user_blocks` | Implémenté et testé |
| Le service `UserBlocks`, sur l'horloge et le répartiteur d'événements de Symfony | Implémenté et testé |
| Le magasin Doctrine DBAL des mesures et des filtres, ses tables dans le schéma de l'ORM | Implémenté et testé |
| La purge des mesures finies par message, par horaire et par la commande `phil:user-blocks:purge` | Implémenté et testé |
| L'export et l'effacement des mesures et des filtres d'un membre par phil/privacy-bundle | Implémenté et testé |
| La recette Flex : le bundle inscrit, sa configuration avec la purge quotidienne | Implémenté et testé |
| Le magasin sur MySQL 8.4 et PostgreSQL 17 | Implémenté et testé |
| Les mesures de l'instance, que chaque membre peut lever pour lui-même | Implémenté et testé |
| La page de réglages du membre | Implémenté et testé |
| Les vérifications des gabarits | Implémenté et testé |
| Les fonctionnalités averties de défaire un suivi après un blocage | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Stockage](doc/fr/storage.md) | Les deux tables, leurs colonnes et leurs index, le fonctionnement d'une sauvegarde, les migrations. |
| [Mesures de l'instance](doc/fr/instance.md) | Les groupes et domaines que les administrateurs mettent en sourdine ou ignorent pour tous, chaque membre les levant pour lui-même. |
| [Page de réglages et gabarits](doc/fr/settings.md) | La page du membre, les vérifications des gabarits, un suivi défait après un blocage. |
| [Purge](doc/fr/purge.md) | Pourquoi les mesures finies restent jusqu'à la purge, le message, l'horaire et la commande. |
| [Vie privée](doc/fr/privacy.md) | L'export et l'effacement de phil/privacy-bundle. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les messages et les événements, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester du code qui interroge `UserBlocks`. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/user-blocks-bundle
```

La recette Flex inscrit le bundle et écrit `config/packages/phil_user_blocks.yaml`, avec la purge en marche. Sans
Flex :

```php
// config/bundles.php
Phil\UserBlocksBundle\PhilUserBlocksBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_user_blocks.yaml
phil_user_blocks:
    purge:
        schedule: true
```

```php
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;

final readonly class ReplyController
{
    public function __construct(private UserBlocks $blocks) {}

    public function reply(string $member, string $author, Content $reply, array $watchers): void
    {
        if (!$this->blocks->canInteract($member, $author, Interaction::Reply)) {
            // refuse, in words that do not say a measure exists
        }

        $notify = $this->blocks->recipientsToNotify($reply, $watchers);
    }
}
```

## Prérequis

PHP 8.5 ou plus récent avec mbstring, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent. symfony/messenger,
symfony/scheduler, symfony/console, doctrine/orm et phil/privacy-bundle sont facultatifs : chaque partie se branche
quand son paquet est installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md)
et le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
