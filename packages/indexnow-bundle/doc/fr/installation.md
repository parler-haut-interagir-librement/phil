<!-- phil-dev source-sha256=1b8717008a3e26a605f3c5e2c1f8cbe02d62bbf8262957e3207c0ee3c6617885 -->

# Installation

```sh
composer require phil/indexnow-bundle symfony/http-client
```

Symfony Flex applique la recette : elle enregistre le bundle, écrit `config/packages/phil_indexnow.yaml` et
`config/routes/phil_indexnow.yaml`, et ajoute `INDEXNOW_KEY` à `.env`. Le bundle n'envoie qu'en production : la
recette l'éteint en `dev` et en `test`. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\IndexnowBundle\PhilIndexnowBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou plus récent, et un client HTTP, comme
`symfony/http-client`, comme service `http_client`.

## La clé

Chaque site a sa propre clé, de 8 à 128 lettres, chiffres ou traits d'union. Tout le monde peut la lire dans son
fichier, mais elle vit dans les secrets, pour qu'une copie du code n'envoie pas au nom du site :

```sh
php -r 'echo bin2hex(random_bytes(16)), PHP_EOL;'
php bin/console secrets:set INDEXNOW_KEY --env=prod
```

## La route du fichier de clé

La route `phil_indexnow_key_file` sert `/{key}.txt` à la racine du site, à une priorité basse : un fichier texte que
l'application sert elle-même, comme `/llms-full.txt`, garde sa route. Une clé dont le fichier vit dans un dossier,
donné par `key_location`, ne répond que des adresses sous ce dossier ; importez la route une seconde fois sous lui :

```yaml
# config/routes/phil_indexnow.yaml
phil_indexnow:
    resource: '@PhilIndexnowBundle/config/routes.php'

phil_indexnow_guide:
    resource: '@PhilIndexnowBundle/config/routes.php'
    prefix: /guide
    name_prefix: guide_
```
