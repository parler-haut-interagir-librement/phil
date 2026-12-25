<!-- phil-dev source-sha256=7d958ffa3d99c7c1ef82c98d7be53e63afe244ba944ad63172385fad4da0f508 -->
# Installation

```sh
composer require phil/press-kit-bundle
```

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_press_kit.yaml` et importe les pages
publiques sous `/press`. Sans elle, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\PressKitBundle\PhilPressKitBundle::class => ['all' => true],
```

et importez les routes, au préfixe de votre choix :

```yaml
# config/routes/phil_press_kit.yaml
phil_press_kit:
    resource: '@PhilPressKitBundle/config/routes.php'
    prefix: /press
```

Le paquet exige PHP 8.5 ou une version plus récente avec les extensions `zip` et `mbstring`, Symfony 8.2 ou une
version plus récente, Doctrine DBAL 4.6, Twig 3 et `phil/media-bundle`, dont les médias sont les logos, les photos et
les portraits des trousses.

Il faut aussi à l'application DoctrineBundle, pour la connexion du magasin `doctrine`, TwigBundle, pour les pages, et
`symfony/translation`, pour leurs textes. Le bundle ne les installe pas :

```sh
composer require doctrine/doctrine-bundle symfony/twig-bundle symfony/translation
```

## La table

Les trousses sont gardées dans une table, `phil_press_kit_kit` par défaut. Avec Doctrine ORM installé, le bundle
l'ajoute au schéma que l'ORM génère : `doctrine:migrations:diff` écrit la migration qui la crée. Sans l'ORM, créez-la
à partir de `PressKitTables::configure()`.

| Colonne | Type | Ce qu'elle contient |
|---|---|---|
| `kit_key` | chaîne de 64, clé primaire | La clé de la trousse, comparée octet par octet |
| `published` | booléen | Si la trousse est montrée |
| `document` | texte | Toute la trousse en JSON, relue par `PressKit::fromArray()` |
