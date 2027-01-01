<!-- phil-dev source-sha256=d64e8b722090168f9f6b556a4412e2532ac2d2279ea228df7546445b5205a295 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
node --import ./tests/js/register.mjs --test tests/js
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit` | La saisie lue comme PHP lit un formulaire, l'accès, les bornes, les vérifications, le panneau, la configuration et les traductions. |
| `tests/Functional` | Le bundle dans une application qui modifie des articles avec un formulaire, une entité et des voters : qui peut voir l'aperçu, avec le droit de modifier et avec le droit de lire, et que rien n'est enregistré. La cible de la [page d'utilisation](usage.md) s'exécute telle qu'elle est écrite. |
| `tests/js` | Ce que le panneau envoie, comment il lit les réponses, pourquoi un aperçu est vide, et le chemin de l'aperçu au formulaire. |
| `tests/Browser` | Le panneau dans Chrome, avec Turbo lui-même : la page remplacée sur place, les clics, les scripts qui ne s'exécutent pas, la fenêtre, un cadre que le navigateur refuse, une session qui se termine, et axe-core en clair, en sombre et en couleurs forcées. |

La suite du navigateur demande un chromedriver, les paquets npm de la suite du navigateur de `phil/ux-kit-bundle`, et le
Turbo de son propre fichier de verrouillage. Elle est ignorée sans eux :

```sh
npm ci --ignore-scripts --prefix tests/Browser
vendor/bin/phpunit --no-configuration tests/Browser
```

`PHIL_TURBO_JS` nomme une autre version à essayer, 8.0.13 ou plus récente, sous forme de module : celle qu'AssetMapper
télécharge dans `assets/vendor/@hotwired/turbo/`, par exemple.

La suite passe avec Turbo 8.0.23 dans Chrome. L'aperçu, les clics, la fenêtre et les cadres refusés ont été essayés une
fois dans Firefox 162, sans suite. Safari n'est pas encore essayé. Aucun test n'a besoin d'un serveur
de base de données.

## Tester une application

Testez chaque `PreviewTarget` pour ce qu'elle ne doit pas faire : affichez un article avec une saisie, appelez
`flush()`, puis relisez l'article dans la base de données. Demandez ensuite son aperçu au nom de quelqu'un qui ne peut
pas le modifier : la réponse est `404`.

```php
$client->loginUser($reader);
$client->request('POST', '/admin/_preview/render/article/page/1', server: ['HTTP_X_PHIL_LIVE_PREVIEW' => '1'], content: '{"fields":[["article[title]","Typed"]]}');

self::assertResponseStatusCodeSame(404);
```
