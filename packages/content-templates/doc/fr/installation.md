<!-- phil-dev source-sha256=a7c0ba9afb7b7d0df125bab074f012da709759fa5b4fdfb8aa8ee7febaa22886 -->
# Installation

```sh
composer require phil/content-templates
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, et `psr/clock`.

## Construire les services

`TemplateRenderer` remplit un gabarit ; il prend une horloge PSR-20, qui écrit `{{ today }}` et `{{ now }}`.
`TemplateLibrary` propose les gabarits d'un magasin là où un contenu s'écrit, et remplit celui qui est choisi avec le
moteur de rendu.

```php
$renderer = new TemplateRenderer($clock);
$library = new TemplateLibrary($store, $renderer);
```

`InMemoryTemplateStore` garde les gabarits en mémoire : pour les tests, les scripts et les gabarits que l'application
écrit dans son code. Une application qui laisse modifier les gabarits implémente `Contract\TemplateStoreInterface` sur
sa base de données. Les deux services ne gardent rien entre deux appels : une instance de chacun sert toutes les
requêtes d'un worker.
