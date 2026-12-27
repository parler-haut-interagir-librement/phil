<!-- phil-dev source-sha256=ec261a52ae1a001156290409df47151270d40aed6d49dec00835a602eca1c776 -->
# Installation

```sh
composer require phil/speakers-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_speakers.yaml` pour une application sur un seul serveur
et `config/routes/phil_speakers.yaml`, et ajoute à `.env` les deux clés à remplir. Sans Flex, écrivez-les vous-même, et
enregistrez le bundle dans `config/bundles.php`, avec ceux dont il lit les services :

```php
Phil\ProfilesBundle\PhilProfilesBundle::class => ['all' => true],
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\SpeakersBundle\PhilSpeakersBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-zip`, Symfony 8.2 ou une version plus
récente et Doctrine ORM 3.8 ou une version plus récente.

## Les tables

Les entités sont mappées quand DoctrineBundle est enregistré. Écrivez la migration, lisez-la, puis exécutez-la :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Elle crée dix tables sous `phil_speakers_` et, avec `links.keys`, les deux tables de `phil/access-links`, que
d'autres paquets peuvent partager. Sur MySQL et MariaDB, les identifiants et les clés prennent la collation
`utf8mb4_bin` : deux qui diffèrent par la casse ou un accent sont deux.

## Les pages

```yaml
# config/routes/phil_speakers.yaml
phil_speakers:
    resource: '@PhilSpeakersBundle/config/routes.php'
    prefix: /speakers
```

| Route | Page |
|---|---|
| `phil_speakers_space` | L'espace personnel, `/speakers/space` : la valeur de `links.page`. |
| `phil_speakers_link` | Où une personne se fait renvoyer un lien perdu, `/speakers/link`. |
| `phil_speakers_space_slides` | Un fichier de diapositives, pour une personne de la conférence. |
| `phil_speakers_slides` | Un fichier de diapositives visible par tous. |
| `phil_speakers_feedback` | Le formulaire de rétroaction d'une conférence. |
| `phil_speakers_page` | La page publique d'une personne. |

Les routes ont besoin des services qu'elles nomment : sans `links.keys` ou `feedback.key`, ou sans les paquets
ci-dessous, la route existe et sa page échoue. N'importez que les routes que vous employez, ou écrivez les vôtres.

Les pages sont dessinées avec les recettes de `phil/ux-kit-bundle`. Elles demandent Twig et ses composants, le
traducteur, les ressources, et `twig/intl-extra`, qui écrit les dates :

```sh
composer require symfony/twig-bundle symfony/ux-twig-component symfony/translation symfony/asset twig/extra-bundle twig/intl-extra
```

Leur mise en page lie la feuille de style de phil-ux, que vous installez comme le dit le
[guide du kit](https://github.com/parler-haut-interagir-librement/ux-kit-bundle/blob/main/doc/installation.md), ou c'est
le gabarit que vous nommez dans `layout`.

Activez la protection CSRF du framework, avec `symfony/security-csrf` : sans elle, les formulaires ne portent aucun
jeton.

PHP laisse tomber, sans erreur, les champs d'un formulaire au-delà de `max_input_vars`, 1 000 par défaut. Chaque
formulaire finit par un champ qui dit qu'il est complet : un formulaire coupé est refusé, et rien n'en est enregistré.

Les liens et les messages partent par courriel avec `symfony/mailer` et `symfony/messenger` ; la page des liens perdus a
besoin des deux.

Les formulaires publics sont limités, avec un pool de cache que tous les serveurs partagent : en production, lisez
[les limites](configuration.md#les-limites-des-formulaires-publics) avant le premier déploiement.
