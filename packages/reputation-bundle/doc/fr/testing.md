<!-- phil-dev source-sha256=072c34473aeb6b72c0ad130b3a71836e22fc60873c40cf6d3e0286626fa969e1 -->
# Tests

## Les tests du paquet

Le bundle n'a pas encore de test : son code est écrit plus loin que ses tests, et rien ici n'a tourné dans une vraie
application. Sa première version publiée viendra avec eux.

## Tester une application

Sans base de données, gardez le grand livre en mémoire :

```yaml
# config/packages/phil_reputation.yaml
when@test:
    phil_reputation:
        store: memory
        cache: { pool: ~ }
```

```php
self::getContainer()->get(Recognitions::class)->recognize('helpful', 'member-2', 'member-1', 'answer:42');
self::assertSame(11, self::getContainer()->get(Standings::class)->of('member-1')->points);
```

La mémoire dure autant que le noyau : un client de test qui fait plusieurs requêtes appelle d'abord `disableReboot()`. La
page des votes en série reste vide avec ce stockage.

Testez surtout votre `SubjectDirectoryInterface` : une contribution devenue privée ou supprimée, lue par son auteur, par un
modérateur et par quelqu'un d'autre.
