<!-- phil-dev source-sha256=edb3bc1ae810d62355e2a237f16faf4f6c911d0efe2bcfc77d58bdb90b9e6bff -->
# Installation

```sh
composer require phil/activitypub-bundle
```

Avec Symfony Flex, la recette du paquet enregistre le bundle et écrit `config/packages/phil_activitypub.yaml` et
`config/routes/phil_activitypub.yaml`. Sans Flex, enregistrez le bundle et celui du kit, dans `config/bundles.php` :

```php
Phil\ActivitypubBundle\PhilActivitypubBundle::class => ['all' => true],
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
```

Importez ses routes sans préfixe, puisque WebFinger vit sous `/.well-known` :

```yaml
# config/routes/phil_activitypub.yaml
phil_activitypub:
    resource: '@PhilActivitypubBundle/config/routes.php'
```

| Route | Chemin | Ce qu'elle sert |
|---|---|---|
| `phil_activitypub_webfinger` | `GET /.well-known/webfinger` | La réponse WebFinger d'un acteur du site. |
| `phil_activitypub_actor` | `GET /actors/{username}` | Le document d'un acteur. |
| `phil_activitypub_inbox` | `POST /actors/{username}/inbox` | La boîte de réception d'un acteur. |
| `phil_activitypub_outbox` | `GET /actors/{username}/outbox` | Les textes publics d'un acteur, par pages. |
| `phil_activitypub_followers` | `GET /actors/{username}/followers` | Combien de personnes suivent un acteur, jamais lesquelles. |
| `phil_activitypub_object` | `GET /actors/{username}/objects/{key}` | Un texte public, ou `410` une fois supprimé. |
| `phil_activitypub_shared_inbox` | `POST /inbox` | La boîte de réception partagée du site. |

Enfin, écrivez le service `LocalActors` qui renvoie les acteurs du site, et nommez-le dans la configuration : voyez les
[points d'extension](extension-points.md). Les identifiants de ses acteurs sont les adresses de
`phil_activitypub_actor`.

## Les tables

Avec `store: doctrine`, le bundle ajoute ses tables, dont le nom commence par `phil_activitypub_`, au schéma que l'ORM
génère : `doctrine:migrations:diff` écrit la migration qui les crée.

| Table | Ce qu'elle garde |
|---|---|
| `phil_activitypub_followers` | Les abonnés des acteurs du site. |
| `phil_activitypub_follow_requests` | Les abonnements auxquels un acteur n'a pas encore répondu. |
| `phil_activitypub_following` | Les acteurs des autres serveurs que suivent ceux du site. |
| `phil_activitypub_objects` | Les textes publiés, et l'adresse de ceux qui sont supprimés. |
| `phil_activitypub_keys` | Les clés des acteurs, les privées scellées. |
| `phil_activitypub_server_failures` | Les serveurs qui ne répondent plus. |
| `phil_activitypub_signature_versions` | La génération de signatures HTTP que chaque serveur a acceptée en dernier. |
| `phil_activitypub_seen_signatures` | L'empreinte des signatures reçues, aussi longtemps que leur date est valable. |

## L'hôte du site

Les signatures nomment l'hôte pour lequel elles ont été faites, et le bundle le lit dans la requête. Listez les hôtes du
site dans `framework.trusted_hosts` : un serveur qui répond pour n'importe quel hôte accepterait une requête signée pour
un autre site.

```yaml
# config/packages/framework.yaml
framework:
    trusted_hosts: ['^example\.com$']
```

Un mandataire placé devant l'application transmet le `Host` tel qu'il est arrivé. Il peut terminer TLS : les adresses
sont rebâties en https quoi qu'il dise.

## Le processus de livraison

Avec `delivery: messenger`, un processus à part envoie les activités :

```sh
bin/console messenger:consume activitypub
```

## La page de partage

Avec `share.enabled`, importez aussi sa route ; un préfixe peut s'y ajouter :

```yaml
# config/routes/phil_activitypub_share.yaml
phil_activitypub_share:
    resource: '@PhilActivitypubBundle/config/share_routes.php'
```

La page et son bouton demandent `symfony/twig-bundle`, `symfony/translation` et `symfony/ux-twig-component` ; sans l'un
d'eux, le conteneur ne se construit pas. `symfony/asset` donne à la page la feuille de style du kit et
celle du bundle, `share.css`, que `bin/console assets:install` publie ; aucun style n'est écrit dans la page, qui respecte
donc une politique de sécurité du contenu stricte :

```sh
composer require symfony/asset symfony/twig-bundle symfony/translation symfony/ux-twig-component
```

Ils sont dessinés avec les recettes `Alert`, `Button`, `Field`, `Input` et `SkipLink` du kit UX de PHIL, que le Toolkit
de Symfony UX copie dans l'application :

```sh
for recipe in alert button field input skip-link; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

On les trouve sous le sous-répertoire des composants de la configuration `ux_toolkit` ; là où le Toolkit n'est pas
activé, comme souvent en production, répétez-le dans `phil_ux_kit.components.subdirectory`. Le kit journalise les
recettes qui manquent.

## Prérequis

Le paquet demande PHP 8.5 ou une version plus récente, avec les extensions `mbstring`, `openssl`, `sodium` et `uri`,
Symfony 8.2 ou une version plus récente et Doctrine ORM 3.8 ou une version plus récente. La boîte de réception lit
l'horloge par `Psr\Clock\ClockInterface` et diffuse par le service `event_dispatcher`, tous deux fournis par
FrameworkBundle.
