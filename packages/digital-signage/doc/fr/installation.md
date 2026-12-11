<!-- phil-dev source-sha256=fe1ea476c4bd8e0baac9653e2546736d0400af1857ea032f8bc8b8dbc9a1c613 -->
# Installation

```sh
composer require phil/digital-signage
```

Le paquet demande PHP 8.5 ou plus récent, avec les extensions dom, libxml et mbstring, phil/pwa-bundle et une
implémentation de psr/clock, comme symfony/clock. Deux paquets sont suggérés :

| Paquet | Pour |
|---|---|
| phil/shifts | `RosterPosts`, qui lit ses listes comme des postes |
| symfony/mercure | `MercureScreenUpdates`, qui prévient tout de suite les écrans que leur contenu a changé |

## Le contrôleur

Le contrôleur Stimulus `phil--digital-signage--screen` est livré sous `assets/` et enregistré par le bundle Stimulus
grâce au `assets/package.json` du paquet. `ScreenPage` écrit l'élément qui le porte.

## L'écran comme site installé

Un écran est le site installé dans un navigateur en mode kiosque. phil/pwa-bundle lui donne `display: fullscreen`, et
son service worker garde les pages des écrans : `ScreenPrecache`, étiqueté par l'autoconfiguration comme fournisseur
de précache, les ajoute à la liste de précache, et une règle `network-first` les sert depuis le réseau tant qu'il
répond, depuis la dernière copie quand il tombe.

```yaml
phil_pwa:
    manifest:
        # ...
        display: fullscreen
    service_worker:
        cache_rules:
            - { prefix: /screens/, strategy: network-first }
```

```yaml
services:
    Phil\DigitalSignage\Pwa\ScreenPrecache:
        arguments: ['@app.screens', '/screens/{id}']   # the application's iterable of screens
```

Une page servie avec `Cache-Control: private` ou `no-store` n'est jamais gardée par le worker : la page d'un écran est
publique pour les écrans qui la montrent, ou l'application la protège autrement, par exemple par le réseau où sont les
écrans.
