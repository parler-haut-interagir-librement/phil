<!-- phil-dev source-sha256=e19314f0a1ed037a78e73600dd7fa9b1a8f04db00160797ebc1bf6657b3852d7 -->
# Tests

## Les tests du paquet

Le bundle n'a pas encore de test : son code est écrit plus loin que ses tests, et rien ici n'a tourné dans une vraie
application. Sa première version publiée viendra avec eux.

## Tester une application

Sans base de données, gardez les choix en mémoire :

```yaml
# config/packages/phil_spaces.yaml
when@test:
    phil_spaces:
        store: memory
```

Activez ensuite ce dont le test a besoin :

```php
self::getContainer()->get(Spaces::class)->enable(new SpaceRef('group', $groupId), 'forum');
```

La mémoire vit aussi longtemps que le noyau : un client de test qui fait plusieurs requêtes appelle d'abord
`disableReboot()`.

Testez surtout votre `SpaceKindInterface` : une personne étrangère, un membre et une personne qui gère, chacune dans un
de ses espaces et dans un autre.
