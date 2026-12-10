# Authorization

Each request to Search Console carries an OAuth 2.0 access token, which an `AccessTokenProviderInterface` gives.

## The token endpoint

`GoogleTokens` asks Google's token endpoint, `https://oauth2.googleapis.com/token`, for a token, for a grant, and keeps
it until a minute before it expires — an hour, most often, and never more than a day. One instance holds one token: a
worker keeps it between messages; `forget()` drops it, after a `401` say.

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

The clock, a `Psr\Clock\ClockInterface`, is required: it says when a token expires, and a test freezes it.

### A service account

`ServiceAccount::fromJson()` reads the JSON key Google gives. Each token request carries an assertion signed with its
key (RFC 7523, RS256): its issuer is the account, its audience Google's token endpoint, its scope
`webmasters.readonly` only, and it is valid one hour. A Google Workspace account may act for one of its users, by
domain-wide delegation: pass the user's address as the second argument.

The key is refused, before any request, when:

- it is no JSON object, or deeper than a key is;
- its `type` is not `service_account`;
- its `client_email` is no address, or its `private_key_id` is not hexadecimal;
- its `token_uri` names another endpoint than Google's: its assertion would go elsewhere;
- its `private_key` is not an RSA private key of 2,048 bits or more.

### A person's consent

`RefreshToken` holds the application's OAuth client — its id and secret — and the refresh token. The person may
withdraw their consent at any time, from their Google account: Google then answers `invalid_grant`, and
`TokenRefused::isGrantRevoked()` says so. The application asks for consent again.

## A token of the application's own

`StaticAccessToken` passes a token the application got by its own means, for a short task or tests. An application
that keeps its tokens elsewhere — refreshed by another service, say — implements `AccessTokenProviderInterface`.

## What is never shown

The private key, the client secret, the refresh token and the access tokens are never in a message: neither an
exception nor a debug dump (`var_dump()`, `print_r()`) names them, and `ServiceAccount` and `RefreshToken` refuse to be
serialized. `TokenRefused` keeps only the OAuth error code, not Google's description, which may quote the request. A
token, a secret or an id is visible ASCII only, so that no header can be split by it.

The application keeps the key and the refresh token where it keeps its secrets — Symfony's secrets vault, an
encrypted column — and gives them to the package when it reads.
