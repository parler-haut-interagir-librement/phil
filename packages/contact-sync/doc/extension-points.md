# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Send the requests through another client, a proxy, a retry or a recorder | Pass any `Symfony\Contracts\HttpClient\HttpClientInterface` to `CardDavClient` |
| Read more or fewer pages of changes in one pull | Pass `maxPages` to `CardDavClient` |
| Pull a larger book, or one whose cards hold large photos | Pass `maxCards` and `maxBytes` to `CardDavClient` |
| Store the cards, the token and the entity tags | The application's own: the client keeps no state |
| Settle a conflict | The application's own: `Conflict` gives both versions |
| Map more of a vCard | Read `VCardReading::kept`, the lines the card does not map |
