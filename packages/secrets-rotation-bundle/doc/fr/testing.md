<!-- phil-dev source-sha256=87fddede0ff65b2304eeb04d8856856b938ee21a659a64a4a12e20c3a07cd1e3 -->
# Tests

Les tests du bundle tournent depuis le monodépôt PHIL :

```sh
vendor/bin/phpunit packages/secrets-rotation-bundle/tests
```

`tests/Unit` couvre l'inventaire construit depuis la configuration, le dossier des anneaux, `KeyRings`, l'avanceur et
ses journaux, le calendrier et les quatre commandes, sur des anneaux gardés en mémoire et une horloge que les tests
déplacent ; chaque test qui affiche ou journalise vérifie qu'aucun matériau des anneaux n'apparaît, brut, en
hexadécimal ou en base64. `tests/Functional` démarre une application avec FrameworkBundle, lance les commandes depuis
sa console sur des anneaux gardés dans des fichiers, et les relit par `KeyRings`.

## Tester du code qui lit un anneau de clés

Donnez au bundle un magasin en mémoire, et initialisez l'anneau dans le test :

```yaml
# config/packages/test/phil_secrets_rotation.yaml
phil_secrets_rotation:
    store: Phil\SecretsRotation\Store\InMemoryKeyRingStore

services:
    Phil\SecretsRotation\Store\InMemoryKeyRingStore:
        public: true
```

```php
$rotator = static::getContainer()->get(Phil\SecretsRotation\Rotator::class);
$rotator->initialize('signed-links');
```

Un test qui a besoin d'une clé connue enregistre un anneau à lui, `KeyRing::initial('signed-links', Key::current(1,
$material, $now))`, dans le magasin.
