# Testing

## The package's tests

The bundle has no test yet: its code is written further than its tests, and nothing here was run against a real
application. Its first published version will come with them.

## Testing an application

A test chooses its language as a browser does: by the address of the page, by the header `Accept-Language`, or by the
cookie `phil_locale`.

```php
$client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-CA']);
self::assertSelectorExists('html[lang="fr"]');
```

The switcher's form needs the header a browser writes:

```php
$client->request('POST', '/locale/choose', ['locale' => 'en', '_target' => '/'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
self::assertResponseRedirects('/');
```
