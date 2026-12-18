# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/geo` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `Privacy\CellGrid` and `Privacy\Cell`: a fixed grid of cells 10 m to 1,000 km wide; `blur()` gives the middle of
  the cell a position falls in, the same for every position of the cell.
- `Privacy\PrivacyZone` and `Privacy\PrivacyZones`: circles of 100 m to 50 km around places to hide, a home most often;
  `hides()` and `visible()` leave out the positions inside. `PrivacyZone::around()` moves the middle off the place by up
  to half the radius, drawn from an HMAC of the place under a key derived from the application's secret (16 bytes at
  least), so that positions stopping at the edge never draw the place.
- `Radius`: the places within a distance of a point, nearest first, through its bounding box (`$box`) then the exact
  distance; at most half the Earth's circumference.
- `Coordinates::moved()`: the point reached on a bearing after a distance, along a great circle.
- `InvalidCoordinates::bearing()`, `cell()`, `radius()`, `zone()`, `secret()`, `zones()` and `item()`.
- The documentation of privacy, in English and in French.

## 0.1.2-alpha - 2026-12-08

### Security

- `InvalidPlace::ip()` takes no argument and its message leaves the address out, `The text is not an IP address.`:
  what a client sends for its address is most often its address, personal data that a log keeps. The message of
  `InvalidDatabase` for a search tree that does not end no longer names the address looked up either.

## 0.1.1-alpha - 2026-11-25

### Added

- `Geocoding\Timeouts` (`timeout`, 3 seconds, and `maxDuration`, 5 seconds, by default; above zero and at most 120
  seconds), taken last by every HTTP adapter and set on its client by `withOptions()`; `InvalidPlace::timeouts()`.

### Changed

- The test of a database that cannot be read leaves out the file without permissions when the tests run as a user who
  reads it anyway, such as root in a container.
- The development requirements ask for the latest minor of each dependency (`symfony/cache-contracts` 3.8,
  `symfony/http-client-contracts` 3.8).

### Security

- The HTTP adapters sent their requests without a timeout: a slow provider held a worker until
  `default_socket_timeout`, 60 seconds. Every call waits 3 seconds at most for a byte and lasts 5 at most by default.
- `IpstackLocator` sent a private or reserved address to ipstack, such as a proxy's own behind a proxy the
  application did not trust; it and `MaxMindLocator` answer `null` for one without looking it up.

## 0.1.0-alpha - 2026-11-11

### Added

- `Coordinates`, `Distance`, `BoundingBox`; `GeoException` and `InvalidCoordinates`.
- `SchemaOrg`: the schema.org form of the library's value, to embed in JSON-LD.
- Geocoding: the ports `Geocoding\Geocoder` and `Geocoding\IpLocator`, `Geocoding\Place`, `GeocodingFailed` and
  `InvalidPlace`, whose message shows a refused IP address cut to 64 bytes, control characters escaped. A
  `GeocodingFailed` from an unreadable answer gives the HTTP status or the kind of failure only,
  never the HTTP client's message, which names the request URL with its key and the address asked about.
- The adapters, on `symfony/http-client-contracts` and `symfony/cache-contracts`, suggested: `NominatimGeocoder`;
  `PhotonGeocoder`, Photon on OpenStreetMap data, without a key — the public server or one's own —, a locale sent
  only in a language the server knows; `GoogleMapsGeocoder`; `NrcanGeocoder`, the geolocation service of Natural
  Resources Canada, in English or in French, without a key; `OpenCageGeocoder`, `HereGeocoder`, `MapboxGeocoder`
  (temporary or permanent answers), `AzureMapsGeocoder`; `AdressesQuebecGeocoder`, the address register of Québec
  without a key; `IpstackLocator`, which asks `https://api.ipstack.com` by default, plain HTTP being a base URL chosen
  knowingly; `ChainGeocoder` and `CachedGeocoder`. A provider's country that is not two letters is a
  `GeocodingFailed`, which a `ChainGeocoder` passes over. The keys of `GoogleMapsGeocoder` and `IpstackLocator` are
  `#[SensitiveParameter]`.
- MaxMind databases read on the server: `Geocoding\MaxMind\Database` and `Metadata`, from the MaxMind DB format
  specification, the file read in blocks of 4 KB of which up to 64 (256 KB) are kept; `MaxMindLocator`, an
  `IpLocator` on a city database, where a country that is not two letters is a `GeocodingFailed`;
  `InvalidDatabase`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
