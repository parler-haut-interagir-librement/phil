<!-- phil-dev source-sha256=9cf5ffb3924f0cf7181459ccce02163a79ea351af24da6627586c4a078cdea21 -->
# Installation

```sh
composer require phil/speakers-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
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
d'autres paquets peuvent partager.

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
| `phil_speakers_space_slides` | Un fichier de diapositives, pour une personne de la conférence. |
| `phil_speakers_slides` | Un fichier de diapositives visible par tous. |
| `phil_speakers_feedback` | Le formulaire de rétroaction d'une conférence. |
| `phil_speakers_page` | La page publique d'une personne. |

Les routes ont besoin des services qu'elles nomment : sans `links.keys` ou `feedback.key`, la route existe et sa page
échoue. N'importez que les routes que vous employez, ou écrivez les vôtres.

Les pages demandent `symfony/twig-bundle`, `symfony/translation`, `twig/extra-bundle` et `twig/intl-extra`, qui écrit
les dates :

```sh
composer require symfony/twig-bundle symfony/translation twig/extra-bundle twig/intl-extra
```

Les liens et les messages partent par courriel avec `symfony/mailer` et `symfony/messenger`.
