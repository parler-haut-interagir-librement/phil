<!-- phil-dev source-sha256=b997a764bf33b3edf56e8b32df56990add03b7ee03f4b78524096ac29a68e26c -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : le magasin Doctrine tourne sur SQLite en mémoire,
devant les mêmes tests de contrat que le magasin en mémoire ; les services tournent sur la boîte à idées de
phil/ideas-bundle en mémoire, et sur un magasin de feuille de route qui rend des copies, pour qu'un changement non
sauvegardé se perde comme dans une base de données ; deux éditeurs qui lient en même temps sont joués par un magasin
qui lie d'abord pour l'autre ; et le conteneur est construit à partir du bundle seul. Dans le monodépôt, Infection tient
le paquet à 100 % des mutants couverts.

## Tester le code qui se sert de la feuille de route

Réglez `store: memory` pour les deux bundles dans l'environnement de test :

```yaml
# config/packages/test/phil_roadmap.yaml
phil_ideas:
    store: memory
phil_roadmap:
    store: memory
    editors: ['test-editor']
```

```php
$item = static::getContainer()->get(Roadmap::class)->plan('test-editor', 'product', 'Dark mode');
static::getContainer()->get(Links::class)->link('test-editor', $item->id(), $idea->id());
```

Les magasins en mémoire vivent aussi longtemps que le conteneur : chaque test qui démarre un nouveau noyau part d'une
feuille de route vide. L'horloge est le service `phil_roadmap.clock`, prise de l'horloge globale de Symfony quand le
conteneur en a besoin la première fois : appelez `Symfony\Component\Clock\Clock::set(new MockClock(...))` avant que le
noyau démarre.
