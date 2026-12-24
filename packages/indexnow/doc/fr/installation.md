<!-- phil-dev source-sha256=4e788155105afae8d8688c22316f9da4c0e330ff7b97fd41be84506179f792ac -->
# Installation

```sh
composer require phil/indexnow symfony/http-client
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-sodium`, et installe
`phil/publishing`, `phil/url`, `psr/log` et `symfony/http-client-contracts`. `symfony/http-client`, ou toute autre
implémentation des contrats, envoie les requêtes.

## La clé

Chaque hôte pour lequel l'application soumet a sa propre clé : 8 à 128 lettres, chiffres et traits d'union.
`Key::generate()` en donne une de 32 chiffres hexadécimaux :

```sh
php -r 'require "vendor/autoload.php"; echo Phil\Indexnow\Key::generate()->value, "\n";'
```

La clé n'est pas un secret — n'importe qui la lit dans le fichier de clé —, mais elle vit dans les secrets de
l'application ou son environnement, pour qu'une copie du code ne soumette pas au nom du site.

## Construire le service

`IndexNow` prend les sites, un expéditeur et, au besoin, un journal PSR-3 :

```php
use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\Url\Url;

$indexNow = new IndexNow(
    [
        new Site('example.org', new Key($orgKey)),
        new Site('example.com', new Key($comKey, Url::fromString('https://example.com/fr/'.$comKey.'.txt'))),
    ],
    new HttpSubmissionSender($httpClient),
    $logger,
);
```

- **Les sites** nomment chaque hôte et sa clé. Deux sites sur un même hôte sont refusés : un hôte a une clé.
- **L'expéditeur** envoie chaque requête. `HttpSubmissionSender` poste au point d'accès partagé,
  `https://api.indexnow.org/indexnow`, sauf si un autre point d'accès `https` est donné, et attend dix secondes au
  plus.
- **Le journal** reçoit une ligne par requête : l'hôte, le nombre d'adresses et la réponse. Sans lui, rien n'est
  journalisé.

`IndexNow` garde la file en mémoire d'un appel à l'autre : une instance sert toutes les requêtes d'un worker, et le même
processus vide la file quand l'application le décide — voir [Soumettre](submitting.md#quand-vider-la-file).

## Écouter les pages

`IndexNowListener` met en file la page de chaque `PagePublished` et `PageRetired`. Avec l'EventDispatcher de Symfony :

```php
use Phil\Indexnow\IndexNowListener;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;

$dispatcher->addListener(PagePublished::class, $listener = new IndexNowListener($indexNow));
$dispatcher->addListener(PageRetired::class, $listener);
```

## Servir le fichier de clé

Les moteurs lisent le fichier de clé avant de se fier aux adresses. La route de l'application demande `keyFile()`, qui
répond par la clé quand l'hôte et le chemin sont ceux du fichier de clé d'un site, et par null sinon :

```php
$body = $indexNow->keyFile($request->getHost(), $request->getPathInfo());

return null === $body
    ? new Response('', 404)
    : new Response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
```
