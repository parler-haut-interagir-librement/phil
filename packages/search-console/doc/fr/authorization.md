<!-- phil-dev source-sha256=04eb2dd4c035f32fbbceb9d89e25aa1a93d3855c1f57dbfba1386b87785f9fac -->
# Autorisation

Chaque requête à Search Console porte un jeton d'accès OAuth 2.0, que donne un `AccessTokenProviderInterface`.

## Le point de jetons

`GoogleTokens` demande un jeton au point de jetons de Google, `https://oauth2.googleapis.com/token`, pour une
autorisation, et le garde jusqu'à une minute avant son expiration — une heure, le plus souvent, et jamais plus d'un
jour. Une instance tient un jeton : un travailleur la garde d'un message à l'autre ; `forget()` l'oublie, après un
`401` par exemple.

```php
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Auth\GoogleTokens;
use Phil\SearchConsole\Auth\RefreshToken;
use Phil\SearchConsole\Auth\ServiceAccount;

$http = new SafeHttpClient(limits: GoogleTokens::limits());

// A service account the site owner added as a user of the property.
$tokens = new GoogleTokens($http, ServiceAccount::fromJson($keyFile), $clock);

// Or the consent of a person, kept as a refresh token.
$tokens = new GoogleTokens($http, new RefreshToken($clientId, $clientSecret, $refreshToken), $clock);
```

L'horloge, une `Psr\Clock\ClockInterface`, est obligatoire : elle dit quand un jeton expire, et un test la fige.

### Un compte de service

`ServiceAccount::fromJson()` lit la clé JSON que donne Google. Chaque demande de jeton porte une assertion signée avec
sa clé (RFC 7523, RS256) : son émetteur est le compte, son destinataire le point de jetons de Google, sa portée
`webmasters.readonly` seulement, et elle vaut une heure. Un compte de Google Workspace peut agir pour l'un de ses
utilisateurs, par délégation à l'échelle du domaine : passez l'adresse de l'utilisateur en second argument.

La clé est refusée, avant toute requête, quand :

- elle n'est pas un objet JSON, ou plus profonde qu'une clé ne l'est ;
- son `type` n'est pas `service_account` ;
- son `client_email` n'est pas une adresse, ou son `private_key_id` n'est pas hexadécimal ;
- son `token_uri` nomme un autre point que celui de Google : son assertion irait ailleurs ;
- sa `private_key` n'est pas une clé privée RSA de 2 048 bits ou plus.

### Le consentement d'une personne

`RefreshToken` tient le client OAuth de l'application — son identifiant et son secret — et le jeton d'actualisation. La
personne peut retirer son consentement en tout temps, depuis son compte Google : Google répond alors `invalid_grant`,
et `TokenRefused::isGrantRevoked()` le dit. L'application redemande le consentement.

## Un jeton de l'application

`StaticAccessToken` passe un jeton que l'application a obtenu par ses propres moyens, pour une tâche courte ou des
tests. Une application qui garde ses jetons ailleurs — actualisés par un autre service, par exemple — implémente
`AccessTokenProviderInterface`.

## Ce qui n'est jamais montré

La clé privée, le secret du client, le jeton d'actualisation et les jetons d'accès ne sont jamais dans un message :
ni une exception ni un affichage de débogage (`var_dump()`, `print_r()`) ne les nomme, et `ServiceAccount` et
`RefreshToken` refusent d'être sérialisés. `TokenRefused` ne garde que le code d'erreur OAuth, pas la description de
Google, qui peut citer la demande. Un jeton, un secret ou un identifiant est en ASCII visible seulement, pour qu'aucun
en-tête ne puisse être scindé par lui.

L'application garde la clé et le jeton d'actualisation là où elle garde ses secrets — le coffre de secrets de Symfony,
une colonne chiffrée — et les donne au paquet quand elle lit.
