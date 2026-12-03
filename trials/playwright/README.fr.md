# Essai de Playwright

Les suites de navigateur de `checkin-bundle` et de `data-table-bundle`, écrites une seconde fois avec
[playwright-php/playwright-symfony](https://github.com/playwright-php/playwright-symfony), pour les comparer aux suites
Panther de `phpunit.browser.dist.xml`. L'essai vit hors de toutes les barrières : aucun script de la racine ne le lance,
les chemins de `phil-dev.php` l'excluent, et ses dépendances vivent dans son propre `composer.json`.

## Ce qui diffère des suites Panther

- Ni serveur web ni port : les requêtes de la page passent par le noyau du test, dans le processus de PHPUnit. Deux
  exécutions, ou deux processus de ParaTest, ne se disputent jamais un port.
- Les scripts et la page qu'écrit le routeur de Panther sont servis par des gestionnaires `page.route()`, avant le noyau.
- Le réseau est coupé par `BrowserContext::setOffline()`, là où Panther appelle les DevTools de Chrome.
- L'attente passe par `page.waitForFunction()`, avec les mêmes conditions que les suites Panther.

## Le lancer

Depuis ce dossier, une fois :

```bash
composer install
vendor/bin/playwright-install
npm ci --ignore-scripts --prefix ../../packages/checkin-bundle/tests/Browser
npm ci --ignore-scripts --prefix ../../packages/data-table-bundle/tests/Browser
```

`playwright-install` sans `--browsers` n'installe que le serveur Node : la suite pilote le Chrome du système
(`PLAYWRIGHT_CHANNEL=chrome` dans `phpunit.dist.xml`), comme le fait le chromedriver de Panther. Puis :

```bash
php ../../vendor/bin/phpunit -c phpunit.dist.xml
php ../../vendor/bin/paratest -c phpunit.dist.xml -p 5 --functional
```

`bootstrap.php` inscrit le chargeur automatique de ce dossier avant celui du monodépôt : Composer place chacun en tête,
si bien que les classes du monodépôt l'emportent et que seules celles de Playwright viennent d'ici.
