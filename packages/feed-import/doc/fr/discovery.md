<!-- phil-dev source-sha256=4f48b319e5dcb652b1ae7939fd64344429d4f08ad9615db864971ba67ca2889e -->
# Découverte

Une personne connaît rarement l'adresse d'un fil : elle donne l'adresse d'un site. `Discovery\FeedLocator::locate()`
lit cette adresse et liste les fils qui se trouvent derrière, pour qu'elle choisisse.

```php
$feeds = FeedLocator::create()->locate('https://news.example.org/');

foreach ($feeds as $feed) {
    // $feed->url, $feed->title, $feed->format
}
```

- Quand l'adresse répond par une page HTML ou XHTML, les fils qu'elle annonce sont listés, par
  `Discovery\FeedDiscovery::in()`.
- Quand elle répond par un fil que le lecteur accepte, ce fil est le seul listé, à l'adresse qui a répondu après ses
  redirections, avec son titre et son format.
- Sinon, aucun n'est listé.

L'adresse est lue par `phil/safe-http`, comme tout fil : `create()` donne 10 secondes pour se connecter et attendre, 20
pour toute la lecture, les octets du lecteur et 3 redirections. Une adresse qui n'est pas une adresse web publique
lance `Exception\InvalidSource` ; une réponse qu'on ne peut pas lire, `Exception\SourceUnavailable`, dont le message
montre l'adresse par sa seule origine.

## Les fils qu'une page annonce

`FeedDiscovery::in(string $html, Url $page)` analyse la page, sans jamais l'exécuter, et liste ses éléments
`<link rel="alternate">` de type `application/rss+xml`, `application/atom+xml` ou `application/rdf+xml`, où qu'ils soient
dans la page, dans son ordre :

- chaque adresse est résolue par rapport au `<base href>` de la page, puis à l'adresse de la page elle-même, et n'est
  gardée que si c'est une adresse web publique ;
- chaque adresse est listée une fois, `MAX_FEEDS` (20) au plus ;
- le titre est le `title` du lien sur une ligne, coupé à `TITLE_CHARS` (200) caractères, ou null ;
- le format est celui que déclare le type de média.

Un `rel` qui contient `alternate` parmi d'autres valeurs compte ; un `rel="feed"` seul, ou un lien d'un autre type, ne
compte pas.
