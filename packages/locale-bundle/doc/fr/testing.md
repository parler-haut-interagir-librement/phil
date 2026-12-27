<!-- phil-dev source-sha256=eee7440469c5d3ea8a60dbb9f69ff4157ab8f050ce024264ec76e35600ea870e -->
# Tests

## Les tests du paquet

Le bundle n'a pas encore de test : son code est en avance sur ses tests, et rien ici n'a tourné dans une vraie
application. Sa première version publiée viendra avec eux.

## Tester une application

Un test choisit sa langue comme un navigateur : par l'adresse de la page, par l'en-tête `Accept-Language`, ou par le
témoin `phil_locale`.

```php
$client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-CA']);
self::assertSelectorExists('html[lang="fr"]');
```

Le formulaire du sélecteur a besoin de l'en-tête qu'écrit un navigateur :

```php
$client->request('POST', '/locale/choose', ['locale' => 'en', '_target' => '/'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
self::assertResponseRedirects('/');
```
