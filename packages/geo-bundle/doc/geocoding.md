# Geocoding

```yaml
phil_geo:
    geocoding:
        providers: [nrcan, nominatim, google_maps]   # asked in this order
        nominatim:
            user_agent: 'Example (contact@example.com)'
            base_url: 'https://nominatim.openstreetmap.org'
            limit: 5
        google_maps:
            api_key: '%env(GOOGLE_MAPS_KEY)%'
        nrcan:
            limit: 5
        photon:
            base_url: 'https://photon.komoot.io'
            languages: [de, en, fr]
        opencage:
            api_key: '%env(OPENCAGE_KEY)%'
        here:
            api_key: '%env(HERE_KEY)%'
        mapbox:
            access_token: '%env(MAPBOX_TOKEN)%'
            permanent: false        # true: answers that may be kept, billed
        azure_maps:
            subscription_key: '%env(AZURE_MAPS_KEY)%'
        adresses_quebec:
            limit: 5
        cache:
            pool: cache.app
            lifetime: 604800
    http:
        client: http_client
        timeout: 3.0
        max_duration: 5.0
    ip_locator:
        maxmind:
            database: '%kernel.project_dir%/var/geoip/GeoLite2-City.mmdb'
            locale: fr
            account_id: '%env(MAXMIND_ACCOUNT_ID)%'
            license_key: '%env(MAXMIND_LICENSE_KEY)%'
        ipstack:
            access_key: '%env(IPSTACK_KEY)%'
```

| Option | Default | Role |
|---|---|---|
| `http.client` | `http_client` | The service id of the HTTP client of the geocoders, of ipstack and of the MaxMind updater |
| `http.timeout` | `3.0` | The longest wait for a byte of an answer, in seconds, above zero and at most 120 |
| `http.max_duration` | `5.0` | The longest call of a geocoder or of ipstack, in seconds, no shorter than `http.timeout`; the download of the MaxMind database waits 30 seconds at most for a byte and has no other bound |
| `geocoding.providers` | none | `nominatim`, `google_maps`, `nrcan`, `photon`, `opencage`, `here`, `mapbox`, `azure_maps`, `adresses_quebec`; none, and no `Geocoder` is registered |
| `geocoding.nominatim.user_agent` | | Required with Nominatim: the site and how to reach it |
| `geocoding.nominatim.base_url` | the public server | Another server, one's own |
| `geocoding.nominatim.limit` | `5` | The most places an address gives, 1 to 40 |
| `geocoding.google_maps.api_key` | | Required with Google Maps |
| `geocoding.google_maps.base_url` | the Geocoding API | |
| `geocoding.nrcan.base_url` | the service of Natural Resources Canada | |
| `geocoding.nrcan.limit` | `5` | The most places an address gives, 1 to 40 |
| `geocoding.photon.base_url` | the public server | One's own server |
| `geocoding.photon.limit` | `5` | The most places an address gives, 1 to 40 |
| `geocoding.photon.languages` | `[de, en, fr]` | The languages the server knows; a locale in another is not sent |
| `geocoding.opencage.api_key` | | Required with OpenCage |
| `geocoding.opencage.base_url`, `limit` | its API, `5` | The most places an address gives, 1 to 100 |
| `geocoding.here.api_key` | | Required with HERE |
| `geocoding.here.geocode_url`, `reverse_url`, `limit` | its API, `5` | The most places, 1 to 100 |
| `geocoding.mapbox.access_token` | | Required with Mapbox |
| `geocoding.mapbox.base_url`, `limit` | the v6 API, `5` | The most places an address gives, 1 to 10 |
| `geocoding.mapbox.permanent` | `false` | Answers that may be kept, which Mapbox bills; temporary ones may not be cached |
| `geocoding.azure_maps.subscription_key` | | Required with Azure Maps |
| `geocoding.azure_maps.base_url`, `limit`, `api_version` | its API, `5`, `2026-01-01` | The most places an address gives, 1 to 20 |
| `geocoding.adresses_quebec.base_url`, `limit` | the service of the Gouvernement du Québec, `5` | The most places an address gives, 1 to 40 |
| `geocoding.cache.pool` | none | A cache pool that keeps the answers |
| `geocoding.cache.lifetime` | `604800` | Seconds an answer is kept, a week |
| `ip_locator.maxmind.database` | none | The path of a MaxMind city database: registers it as the `IpLocator`, before ipstack |
| `ip_locator.maxmind.locale` | `en` | The language of the names, English when the database has none in it |
| `ip_locator.maxmind.account_id`, `license_key` | none | The MaxMind account `phil:geo:maxmind:update` downloads with: both or neither, and only with a `database`; together they register the command |
| `ip_locator.maxmind.edition` | `GeoLite2-City` | The edition downloaded: `GeoIP2-City` on a paid account |
| `ip_locator.maxmind.download_url` | MaxMind's | |
| `ip_locator.maxmind.lock.factory` | none | The service id of the Symfony Lock factory `phil:geo:maxmind:update` runs under, such as `lock.factory`; none, a flock file beside the database |
| `ip_locator.maxmind.lock.ttl` | `3600` | Seconds the lock lives at most in a store whose locks expire, at least 1: longer than the slowest download. The flock file ignores it |
| `ip_locator.ipstack.access_key` | none | Registers the ipstack locator |
| `ip_locator.ipstack.base_url` | `https://api.ipstack.com` | `http://api.ipstack.com` on a plan that answers over plain HTTP only, which sends the visitor's IP address and the access key in clear |

One provider is the `Geocoder`; several are a `ChainGeocoder`, asked in their order; with a pool, the whole is a
`CachedGeocoder`. Each adapter takes the client `http.client`, the `http_client` service of FrameworkBundle by
default, with the timeouts of `http`. A pool keeps every provider's
answers, so the configuration refuses a pool when the providers include Mapbox without `permanent`: its terms forbid
keeping its temporary answers. Keep a lifetime under thirty days with HERE ([the terms of each](../../geo/doc/geocoding.md)).

| Id | |
|---|---|
| `phil_geo.geocoder.{provider}` — `nominatim`, `google_maps`, `nrcan`, `photon`, `opencage`, `here`, `mapbox`, `azure_maps`, `adresses_quebec` | each provider listed |
| `phil_geo.geocoder.chain` | with several providers |
| `phil_geo.geocoder.cached` | with a pool |
| `Phil\Geo\Geocoding\Geocoder` | alias of the last of them |
| `phil_geo.ip_locator.ipstack` | with an access key; aliased as `Phil\Geo\Geocoding\IpLocator` when no MaxMind database is named |
| `phil_geo.maxmind.database`, alias `Phil\Geo\Geocoding\MaxMind\Database` | with a MaxMind database |
| `phil_geo.ip_locator.maxmind`, alias `Phil\Geo\Geocoding\IpLocator` | with a MaxMind database |
| `phil_geo.maxmind.updater`, `phil_geo.maxmind.update_command` | with a MaxMind database, `account_id` and `license_key` |

The MaxMind database comes first: an address looked up on the server never leaves it. The file is the
application's — kept up to date by `phil:geo:maxmind:update` or by `geoipupdate` —, and the path need not exist when
the container is built: it is opened on the first lookup. Reading it needs no HTTP client: without `account_id` and
`license_key`, nothing that downloads is registered, and the application may go without `symfony/http-client`.
ipstack's locator is registered with its access key even beside a database, for whoever asks for it by its id.

```php
public function __construct(private Geocoder $geocoder) {}

$places = $this->geocoder->geocode($address, $request->getLocale());
```

The places, the failures and the providers are `phil/geo`'s: see its geocoding document.

## Mirrors of a self-hosted server

A Nominatim or Photon server of one's own often runs on several hosts. A scoped client of Symfony's HTTP client
names them: `base_uri` is the first one asked, and `retry_failed.base_uris` lists the others, tried in turn, one per
retry, when a request fails. The geocoder takes that client as `http.client`, and a `base_url` that is a path:

```yaml
framework:
    http_client:
        scoped_clients:
            geocoding.client:
                base_uri: 'https://geo-a.example.org'
                retry_failed:
                    max_retries: 2
                    delay: 200
                    base_uris: ['https://geo-b.example.org', 'https://geo-c.example.org']

phil_geo:
    http:
        client: geocoding.client
    geocoding:
        providers: [nominatim]
        nominatim:
            user_agent: 'Example (contact@example.com)'
            base_url: '/nominatim'      # a path: the client puts the host in front of it
```

The client resolves the path against the host of each attempt: `https://geo-a.example.org/nominatim/search`, then
`https://geo-b.example.org/nominatim/search`. A `base_url` that is a whole address keeps its host on every retry, so a
mirror is never asked. Each attempt has the timeouts of `http`: one lookup may hold a worker for `max_retries + 1`
times `http.max_duration`, plus the delays between the attempts.

`http.client` serves every provider, ipstack and the MaxMind updater. A public provider listed beside the self-hosted
one goes through the same client with an address of its own: its failures are retried too, on its own host, and each
retry is a request its quota counts.

## The visitor's country

With an IP locator configured, `Phil\GeoBundle\Infrastructure\Http\VisitorCountry` gives the ISO 3166-1 alpha-2
code of the visitor's country, to choose a currency, a language or the rules that apply; `geo_visitor_country()` gives
it in Twig.

```php
public function __construct(private VisitorCountry $country) {}

$code = $this->country->current();   // 'CA', or null
$code = $this->country->of($request);
```

- The address is `Request::getClientIp()`: behind a proxy, set Symfony's trusted proxies, or every visitor has the
  proxy's country. A header a client could send, such as `CF-IPCountry`, is never read.
- The address is kept nowhere; the code is kept on the request, under the `_phil_geo_visitor_country` attribute, so
  that a page asks the locator once.
- The answer is null for an unknown, private or reserved address, and when the locator fails: a country is a hint,
  never a reason to refuse a page. Locating the address is a processing of personal data: say so in the privacy
  notice, and prefer the MaxMind database on the server, which sends the address nowhere, to ipstack.

## Keeping the MaxMind database up to date

```sh
bin/console phil:geo:maxmind:update           # downloads only when MaxMind has a newer database
bin/console phil:geo:maxmind:update --force   # downloads it anyway
```

The command is registered with a MaxMind database, `account_id`, `license_key` and `symfony/console`; it asks
MaxMind through the `http_client` service. It asks MaxMind for the SHA-256 of the
latest archive of the edition, with the account and the licence key; when it is the checksum kept beside the
database, in `GeoLite2-City.mmdb.sha256`, nothing is downloaded. Otherwise it:

1. downloads the archive next to the database, under a name of its own, as it arrives;
2. checks it against that checksum;
3. reads `GeoLite2-City.mmdb` out of it, block by block, never the whole archive in memory;
4. opens it, to make sure it is a MaxMind database of the edition asked for;
5. writes the checksum to a file of its own, then renames the database over the old one, in one step, and the checksum
   after it. Stopped between the two, the next update only downloads the archive again.

Any failure — an account refused, an archive that does not match, a file that is not the edition — leaves the
database in place and its temporary files removed, and the command fails with the reason. One update runs at a time:
it holds a Symfony Lock named after the path of the database, and a second run — a cron and a forced update — fails
at once without touching the first one's files. Without `lock.factory`, the lock is a flock file beside the database,
`sf.phil_geo.maxmind-` and a hash; hosts that update one database on shared storage, where flock may not hold, name a
factory whose store they share, such as `lock.factory` on Redis or the database; there the lock expires after
`lock.ttl` seconds, so that a host that dies holding it does not block the updates for good. The command needs
`symfony/lock`: a MaxMind account without it is refused. Run it daily, as MaxMind publishes GeoLite2 twice a week:

```text
0 4 * * * cd /var/www/site && bin/console phil:geo:maxmind:update --no-interaction
```

A web request opens the database on its first lookup, so it reads the new file at once. A long-running worker — a
Messenger consumer, FrankenPHP in worker mode — keeps the file it opened until it restarts.

