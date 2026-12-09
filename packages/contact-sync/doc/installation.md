# Installation

```sh
composer require phil/contact-sync symfony/http-client
```

The package needs PHP 8.5 or later with `ext-dom`, `ext-libxml` and `ext-mbstring`. It talks to the server through
`Symfony\Contracts\HttpClient\HttpClientInterface`: any implementation does, `symfony/http-client` being the usual one.
In a Symfony application, pass the `http_client` service, or a scoped client of its own.

The application asks the person for two things: the address of the address book, and an application password or a
token. Servers show the address in their settings — Nextcloud under *Contacts › Settings › Copy link*, Fastmail under
*Settings › Privacy & Security › Integrations* — and give application passwords for clients such as this one.
