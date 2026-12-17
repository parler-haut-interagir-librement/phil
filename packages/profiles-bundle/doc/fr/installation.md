<!-- phil-dev source-sha256=c15518fe3f96c6fe5b4c1d9680027cb80a9270971273f968631cb7c221f19a17 -->
# Installation

```sh
composer require phil/profiles-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\ProfilesBundle\PhilProfilesBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-dom` et `ext-mbstring`, Symfony 8.2.2 ou une version plus
récente, et Doctrine ORM 3.8 ou une version plus récente pour le dépôt Doctrine.

## Les services que le bundle lit

| Service | Quand | Option pour en nommer un autre |
|---|---|---|
| `doctrine.orm.default_entity_manager` | `store: doctrine`, la valeur par défaut | `entity_manager` |
| Un `Phil\UserBlocks\UserBlocks` de `phil/user-blocks` | Pour cacher un profil aux membres que son propriétaire bloque | `user_blocks` |
| `http_client` | `link_verification` activée sans vérificateur propre à l'application | `link_verification.http_client` |
| `event_dispatcher` | Quand l'application en a un ; sinon les événements ne vont nulle part | — |

## Les tables

Avec Doctrine, le bundle ajoute son mapping d'attributs à l'ORM et garde trois tables : `phil_profiles_profile`,
`phil_profiles_field` et `phil_profiles_name_change`. Générez la migration avec Doctrine Migrations, comme pour les
entités de l'application.
