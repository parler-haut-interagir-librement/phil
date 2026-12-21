<!-- phil-dev source-sha256=d7485bc8cfef159de1120f1028c28d8d39fe23bb76d4b4d79b15f23dfdc9f3be -->
# Installation

## Prérequis

- PHP 8.5 ou une version plus récente, avec `ext-dom` et `ext-mbstring`.
- Symfony 8.2.2 ou une version plus récente : FrameworkBundle, TwigBundle et le composant Routing.
- Twig 3.32.1 ou une version plus récente et Symfony UX Twig Component 3.7 ou une version plus récente.
- Les recettes `card` et `badge` du kit PHIL UX, installées par le Symfony UX Toolkit.

Facultatifs :

| Paquet | Pour |
|---|---|
| `phil/monitoring-bundle` | Les états des composants tirés de ses vérifications et de ses tâches planifiées. |
| `symfony/cache` | Les états tirés des vérifications, conservés un moment. |
| `league/flysystem` | Une cible `flysystem`. |
| `symfony/console` | `phil:status-page:push`. |
| `symfony/messenger`, `symfony/scheduler` | Un instantané publié dans un worker, à intervalle régulier. |
| `symfony/translation` | La page en anglais et en français. |

## Installer

```sh
composer require phil/status-page-bundle
```

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_status_page.yaml` avec un composant et
importe les routes dans `config/routes/phil_status_page.yaml`. Sans Flex :

```php
// config/bundles.php
Phil\StatusPageBundle\PhilStatusPageBundle::class => ['all' => true],
```

```yaml
# config/routes/phil_status_page.yaml
phil_status_page:
    resource: '@PhilStatusPageBundle/config/routes.php'
```

Les routes sont `/status`, `/status.json` et `/status.atom` ; un préfixe ou un hôte relève de l'application, donné à
l'import.

## Les recettes du kit

Les gabarits dessinent leurs parties avec des recettes du kit PHIL UX, installées dans l'application ; rien n'est rendu
depuis `vendor/` :

```sh
php bin/console ux:install card --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install badge --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

On les trouve sous le sous-répertoire des composants de la configuration `ux_toolkit` ;
dans un environnement où le Toolkit n'est pas activé, comme l'est souvent la production, répétez-le dans
`kit_subdirectory`.
