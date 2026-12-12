<!-- phil-dev source-sha256=a5b17514277b0e6d56128c1d277b45349d6035e89752734fe9a46f99be977871 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : l'état d'Owncast se
lit par le `MockHttpClient` de Symfony, l'heure dans une `MockClock`. Dans le monodépôt, Infection maintient le paquet
à 100 % des mutants couverts.

La cible de fuzz `live-stream-playlist`, dans `tests/Fuzz`, lit n'importe quels octets comme la liste de lecture d'un
enregistrement et vérifie qu'ils sont refusés par `InvalidPlaylist`, ou lus en une chronologie dont les segments se
suivent, dont les trous sont à l'intérieur, et d'où chaque endroit reprend à l'intérieur ou nulle part.

Les étapes du contrôleur Stimulus s'exécutent sous l'exécuteur de tests de Node, depuis le dossier du paquet :

```sh
node --test tests/js
```

## Tester du code qui emploie une diffusion

Construisez la `LiveStream` dans le test et appelez `recordStatus()` pour la mettre dans la phase voulue. Donnez à
`StatusRefresher` votre propre `LiveStatus`, qui répond ce que le test fixe, et une `MockClock`.
