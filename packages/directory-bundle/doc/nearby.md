# Listings by distance

With `nearby: true`, a genre has a page of its listings that have a position, `podcasts/nearby`, linked from its list.

```yaml
phil_directory:
    genres:
        shop: { path: shops, title: Shops, nearby: true }
```

## Around the visitor

A button, "Around me", asks the browser where the visitor is, when they press it and never before. The browser then
sorts the listings, hides those past the distance chosen and writes each distance. **The position never leaves the
browser**: the page already holds every listing with its position, and nothing is sent to the server.

The work is that of the controller `distance-sort` of `phil/geo-bundle`; the controller `nearby` of this bundle gives it
the distance chosen and says what was found in a live region, for screen readers. Both are declared in an
`assets/package.json`. An application with `symfony/stimulus-bundle` turns them on:

```json
{
    "controllers": {
        "@phil/geo-bundle": { "distance-sort": { "enabled": true, "fetch": "eager" } },
        "@phil/directory-bundle": { "nearby": { "enabled": true, "fetch": "eager" } }
    }
}
```

Without the script, the button does not show and the page is the whole list.

A site whose `Permissions-Policy` header forbids `geolocation` allows it on its own pages: `geolocation=(self)`.

## From a city

When the application has a geocoder ([`phil/geo-bundle`](https://github.com/parler-haut-interagir-librement/geo-bundle)),
the page also asks for a city. The server finds it, sorts the listings and hides those too far: this needs no script. The
name of the city goes to the provider of the geocoder, which the page says. The form is posted and its answer never
stored, so that neither the address of the page nor a cache keeps the city. A provider that fails, or a city it does not
know, leaves the whole list, with a message on the field.

Anyone may send this form: an application whose provider counts its requests limits how many a visitor sends.

## Bounds

The distance is 10, 25, 50, 100 or 250 km, as the crow flies. The page holds 1000 listings at most, and says so past
that.

The position of a listing is public, here as on its page: a listing whose exact place is private has a position rounded
before it is written.
