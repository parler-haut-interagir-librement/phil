# Installation

```sh
composer require phil/search-console symfony/http-client
```

The package needs PHP 8.5 or later with `ext-ctype`, `ext-json`, `ext-mbstring`, `ext-openssl`, which signs a service
account's assertions, and `ext-sodium`. It reads through `phil/safe-http`, on Symfony's HTTP client; in a Symfony
application, pass the `http_client` service as the transport of a `SafeHttpClient`.

The site owner gives the application one of two things:

- **a service account**: in the Google Cloud console, create a service account, add a JSON key for it, and enable the
  Google Search Console API in its project; then, in Search Console, add the account's address as a user of each
  property, with the restricted permission, which is enough to read;
- **their consent**: the application's own OAuth client, a web application in the Google Cloud console, sends the
  person to Google's consent screen with the `https://www.googleapis.com/auth/webmasters.readonly` scope and offline
  access; the refresh token Google then gives is what the package needs. The consent screen itself is the
  application's.

[Authorization](authorization.md) says how each is passed to the package.
