<!-- phil-dev source-sha256=98747b272a175e1170a74f05efb0f6a8978fd43b6c809b37aa740feac5a5f42f -->
# User lists bundle

**phil/user-lists dans Symfony : les listes de membres gardées dans votre base par Doctrine DBAL, bornes tenues sous
verrou, membres bloqués tenus à l'écart, effacées avec le compte.**

Le bundle inscrit le service `UserLists` de
[phil/user-lists](https://github.com/parler-haut-interagir-librement/user-lists) sur le magasin Doctrine DBAL de la
librairie, dont les trois tables s'ajoutent au schéma que génère l'ORM. Un nouveau membre d'une liste passe les
règles que choisit l'application — par défaut, personne qui bloque le propriétaire ou que le propriétaire bloque, par
phil/user-blocks-bundle ; seulement ceux que le propriétaire suit — ou la règle propre à l'application. Des pages laissent
un membre tenir ses listes, y mettre quelqu'un depuis son profil et lire ce que les membres d'une liste ont publié. Les
listes du membre répondent à l'export et à l'effacement de phil/privacy-bundle.

## État

| Partie | État |
|---|---|
| `PhilUserListsBundle` et sa configuration `phil_user_lists` | Implémenté et testé |
| `UserLists` sur le magasin Doctrine DBAL, ses tables dans le schéma de l'ORM | Implémenté et testé |
| Règle d'ajout `not_blocked`, ou la règle de l'application | Implémenté et testé |
| Règle par défaut, règle `followed` sur un service de l'application | Implémenté et testé |
| Export et effacement de phil/privacy-bundle | Implémenté et testé |
| Nombre de listes d'autres membres où figure le membre, dans son export | Implémenté et testé |
| Pages : listes, « Ajouter aux listes », fil d'une liste, téléchargements JSON et CSV | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Les pages](doc/fr/pages.md) | Les routes, « Ajouter aux listes », le nom des membres, le fil d'une liste. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\UserListsBundle\PhilUserListsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_user_lists.yaml
phil_user_lists:
    membership:
        rules: [default]
```

```php
$list = $userLists->create($owner, new ListDefinition('Thursday table'));
$userLists->add($owner, $list->id, $member);
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent.

## Contribuer

Les contributions sont les bienvenues dans le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans une issue publique.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement.
Voir [LICENSE](LICENSE).
