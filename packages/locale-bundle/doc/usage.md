# Usage

## How a language is found

The sources are asked in the order of the configuration. Each gives the languages it was asked for, the preferred one
first, and the first language the site can answer wins. When no source has one, the page is in the default locale.

| Asked | Served | Answered |
|---|---|---|
| `fr-BE` | `fr`, `en` | `fr`: the parent of `fr-BE` |
| `pt-AO` | `pt_PT`, `en` | `pt_PT`: CLDR makes it the parent of Angola's Portuguese |
| `pt-BR` | `pt_PT`, `en` | nothing, so the next language asked for |
| `pt-BR` | `pt_PT` with `accepts: [pt]` | `pt_PT` |
| `fr` | `fr_CA`, `en` | `fr_CA`: no region was asked for |
| `fr-FR` | `fr_CA`, `en` | nothing: add `accepts: [fr]` to `fr_CA` |
| `zh-TW` | `zh` | nothing: the script differs |
| `es-419` | `es_MX`, `en` | `es_MX`: Latin America names no country |

Symfony follows the answer: `app.request.locale`, the translator and the `_locale` of the addresses the router
generates. In PHP, the request holds the rest:

```php
use Phil\LocaleBundle\Infrastructure\Http\LocaleListener;

$resolved = LocaleListener::resolved($request);
$resolved->locale->value;       // 'fr', the language of the texts
$resolved->formatting->value;   // 'fr_CA', the locale of the dates and numbers
$resolved->source;              // 'choice', or 'default' when no source answered
$resolved->isUnserved;          // whether the visitor asked for languages, none of which the site has
```

The account is known only once the firewall has run. Until then, a page has the language the other sources give, which
is also the one of an error raised before the firewall.

## Dates and numbers

`formats` lists the locales a language may write its dates, numbers and prices in. The bundle takes the first whose
region the visitor asked for, in any language: a browser set to `en-CA` reads a French page with the formats of `fr_CA`.
The browser is asked only when `accept_language` is among the sources and there is more than one format.

With `set_php_locale`, this locale becomes PHP's default, which the filters of twig/intl-extra and the number and date
fields of Symfony's forms read. Code that switches the locale for a while, such as an email sent in another language,
puts back the language of the texts: give the locale yourself where it matters. So does the body of a
`StreamedResponse`, which is written once Symfony gave its services their default language back.

```twig
{{ event.startsAt|format_datetime(locale: phil_formatting_locale()) }}
```

## The switcher

```twig
<html lang="{{ phil_language_tag() }}">
```

`{{ phil_locale_switcher() }}` writes a navigation with every language, each written in itself and marked with `lang`.
The current one is not a link. A language with an address of its own is a link to the same page, with its query. When
every language shares one address, it is a button that posts the choice and comes back to the page. A language the page
does not exist in, because its route names another one and has no address in it, is left out.

A link does not record anything: the address says the language. `{{ phil_locale_switcher(remember: true) }}` posts every
choice, so that it is kept for the pages whose address does not.

To write the markup yourself, read `phil_locale_links()`: each link has `locale`, `name`, `tag`, `url`, which is `null`
when the language has no address, and `isCurrent`.

The names of the navigations and the sentence of the offer below are translated into English and French. For another
language your site serves, add the keys `switcher.label`, `offer.label` and `offer.text` to the domain `phil_locale` of
your translations.

## A visitor whose language is not served

A browser may name one language only, as Chrome is about to. When the site does not have it, the page is in the default
locale, and nothing says that there are others. `{{ phil_locale_offer() }}` asks, at the top of the page: a notice with
a line per language, a short sentence written in that language and a button, which posts the choice, keeps it and comes
back to the page. A language whose `offer.text` is not translated has its button alone. It writes nothing for the other
visitors: those who asked for no language, those whose address or earlier choice says one, and the robots of the search
engines, which ask for none.

## Search engines

`{{ phil_locale_alternates() }}`, in the `<head>`, writes a `<link rel="alternate" hreflang="…">` for each version of
the page, itself included, with its whole address. Every version writes the same list: Google ignores one the others do
not confirm. A language the page does not exist in, by a port that answers `null`, is left out, and a page read in a
language it does not exist in lists nothing.

With `x_default`, the list also names the address without a language, as [Configuration](configuration.md) shows; write
the function on that page too.

The query is left out, since it often only follows a visitor. Name the parameters that make a page of its own:
`{{ phil_locale_alternates(['page']) }}`.

## Caches

`Vary` names the headers that were read to find the language: `Cookie` for a choice, `Cookie` and `Authorization` for an
account, `Accept-Language` for the browser. A page whose route or host says the language varies on none of them, unless
its language has several `formats` and `accept_language` is among the sources.

When no source before `account` answers, the account is asked: a lazy firewall then authenticates the visitor. The page
of someone signed in with a session becomes private, as Symfony does when a page reads the user. That of a visitor who
is not signed in stays as you made it, and starts no session.

## What is kept of a visitor

Nothing, until they use the switcher. A choice posted writes the cookie `phil_locale`, which holds the locale alone,
and, for an account, a row of `phil_locale_account`: the account's identifier and the locale. With
`phil/privacy-bundle`, an access request gives this language and an erasure deletes it. An identifier no row can hold,
longer than 191 characters or with a null character, is not kept. The row is found when the identifier of the request is
the one the account is kept under, the Symfony user's by default: implement `CurrentAccount` when they differ, for
instance when users sign in with an email address, which would also be left behind when it changes.

The form is accepted only from the site itself, by the headers `Sec-Fetch-Site` or `Origin` the browser writes,
without a CSRF token that would start a session for every visitor. The page it comes back to is one of the site, or
the home page.
