<!-- phil-dev source-sha256=31acd5f6a84db97c3fdfb1269e28e833f933f1c816154c80382af2f8d9dfc5c0 -->
# Synchronisation

## Tirer les changements

`CardDavClient::pull()` donne tout ce qui a changé dans un carnet depuis un jeton, ou toutes les fiches sans jeton :

```php
$pull = $client->pull($book, $token);

$pull->cards;     // list<RemoteCard>: the cards changed or added, read whole
$pull->removed;   // list<string>: the paths of the cards removed
$pull->token;     // SyncToken: store it, and give it to the next pull
$pull->complete;  // false when the client stopped at its page limit
```

L'application applique les fiches et les retraits, puis range le jeton, dans cet ordre : si elle échoue entre les deux,
le prochain tirage depuis l'ancien jeton redonne les mêmes changements, et appliquer une fiche deux fois ne nuit pas.

Chaque `RemoteCard` porte son `href`, le chemin de la fiche dans le carnet, qui la nomme dès lors ; son `etag`,
l'étiquette d'entité de cette version, que l'application range pour écrire la fiche plus tard ; et sa `vcard`, le
texte que garde le serveur, que [`VCardReader`](vcard.md) lit.

## Grands carnets et réponses tronquées

Un serveur peut n'envoyer qu'une partie des changements, et marquer sa réponse comme tronquée (RFC 6578, `507` sur le
carnet lui-même). `pull()` redemande alors depuis le jeton de cette page, jusqu'à ce que le serveur envoie le reste ou
que le client ait lu `maxPages` pages, 20 par défaut :

```php
$client = new CardDavClient($httpClient, maxPages: 50);
```

Quand il s'arrête à la limite, `complete` vaut false : les fiches et les retraits obtenus sont justes, et tirer de
nouveau depuis `token` donne le reste. Les fiches changées sont ensuite lues 50 à la fois (`addressbook-multiget`).
Une fiche retirée entre les deux étapes compte parmi les retirées.

Un tirage réunit `maxCards` changements et retraits, 50 000 par défaut, et `maxBytes` octets, 64 Mio par défaut. Une page
qui dépasse l'une de ces limites est laissée au tirage suivant : `complete` vaut false, et `token` est celui de la page
d'avant. Quand la première page à elle seule les dépasse, ou quand les fiches lues les dépassent, `pull()` lève
`CardDavError` : relevez les limites, ou lisez le carnet page par page avec `changes()`, puis ses fiches avec `cards()`,
en enregistrant chaque lot avant le suivant.

## Un jeton expiré

Un serveur oublie les vieux jetons. Il refuse alors le rapport avec `DAV:valid-sync-token`, et `pull()` lance
`InvalidSyncToken`. L'application tire de nouveau sans jeton, ce qui donne toutes les fiches, et compare les chemins à
ceux qu'elle garde : un chemin qu'elle garde et qui n'est pas dans la réponse a été retiré pendant que le jeton était
oublié.

```php
try {
    $pull = $client->pull($book, $token);
} catch (InvalidSyncToken) {
    $pull = $client->pull($book);   // every card; the paths not listed were removed
}
```

## Une étape à la fois

`pull()` est fait de deux appels qu'une application peut faire elle-même :

| Méthode | Donne |
|---|---|
| `changes(AddressBook, ?SyncToken)` | Une `ChangePage` : les chemins changés avec leurs étiquettes d'entité, les chemins retirés, le prochain jeton, et si la réponse était tronquée. |
| `cards(AddressBook, list<string>)` | Les `RemoteCard` d'au plus 50 chemins, telles que le serveur les garde maintenant ; un chemin que le serveur n'a plus est laissé de côté. |

## Erreurs

Chaque méthode lance `CardDavError` quand le serveur ne peut être joint, refuse la requête, ou répond par ce qui ne se
lit pas ; son `operation` et son `status` disent laquelle et comment. Son message ne contient jamais une adresse, un
identifiant ni une fiche.
