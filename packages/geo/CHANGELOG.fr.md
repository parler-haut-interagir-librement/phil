<!-- phil-dev source-sha256=84eb92088baa43cc9a5ecdfe9c72126e3f05548da836b0ee3f5ec65a11e01b74 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/geo` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `Privacy\CellGrid` et `Privacy\Cell` : une grille fixe de cellules de 10 m à 1 000 km ; `blur()` donne le milieu de
  la cellule où tombe une position, le même pour toutes les positions de la cellule.
- `Privacy\PrivacyZone` et `Privacy\PrivacyZones` : des cercles de 100 m à 50 km autour de lieux à cacher, un domicile
  le plus souvent ; `hides()` et `visible()` écartent les positions qui y sont. `PrivacyZone::around()` déplace le
  milieu du lieu d'au plus la moitié du rayon, tiré d'un HMAC du lieu sous une clé dérivée du secret de l'application
  (16 octets au moins), pour que des positions arrêtées au bord ne dessinent jamais le lieu.
- `Radius` : les lieux à une distance d'un point au plus, les plus proches d'abord, par son rectangle englobant (`$box`)
  puis la distance exacte ; au plus la moitié de la circonférence de la Terre.
- `Coordinates::moved()` : le point atteint selon un cap après une distance, sur un grand cercle.
- `InvalidCoordinates::bearing()`, `cell()`, `radius()`, `zone()`, `secret()`, `zones()` et `item()`.
- La documentation de la confidentialité, en anglais et en français.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- `InvalidPlace::ip()` ne prend plus d'argument et son message laisse l'adresse de côté,
  `The text is not an IP address.` : ce qu'un client envoie pour son adresse est le plus souvent son adresse, une
  donnée personnelle qu'un journal garde. Le message d'`InvalidDatabase` pour un arbre de recherche sans fin ne nomme
  plus l'adresse cherchée non plus.

## 0.1.1-alpha - 2026-11-25

### Ajouté

- `Geocoding\Timeouts` (`timeout`, 3 secondes, et `maxDuration`, 5 secondes, par défaut ; au-dessus de zéro et 120
  secondes au plus), pris en dernier par chaque adaptateur HTTP et réglé sur son client par `withOptions()` ;
  `InvalidPlace::timeouts()`.

### Modifié

- Le test d'une base de données illisible laisse de côté le fichier sans permissions quand les tests s'exécutent sous un
  utilisateur qui le lit quand même, comme root dans un conteneur.
- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`symfony/cache-contracts` 3.8,
  `symfony/http-client-contracts` 3.8).

### Sécurité

- Les adaptateurs HTTP envoyaient leurs requêtes sans délai d'attente : un fournisseur lent retenait un worker jusqu'à
  `default_socket_timeout`, 60 secondes. Chaque appel attend un octet 3 secondes au plus et dure 5 secondes au plus par
  défaut.
- `IpstackLocator` envoyait à ipstack une adresse privée ou réservée, comme celle d'un mandataire derrière un mandataire
  auquel l'application ne se fiait pas ; lui et `MaxMindLocator` répondent `null` pour une telle adresse sans la
  chercher.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Coordinates`, `Distance`, `BoundingBox` ; `GeoException` et `InvalidCoordinates`.
- `SchemaOrg` : la forme schema.org de la valeur de la bibliothèque, à intégrer dans du JSON-LD.
- Le géocodage : les ports `Geocoding\Geocoder` et `Geocoding\IpLocator`, `Geocoding\Place`, `GeocodingFailed` et
  `InvalidPlace`, dont le message montre une adresse IP refusée coupée à 64 octets, les caractères de contrôle échappés.
  Une `GeocodingFailed` due à une réponse illisible ne donne que le statut HTTP ou la sorte d'échec, jamais le message
  du client HTTP, qui nomme l'URL de la requête avec sa clé et l'adresse demandée.
- Les adaptateurs, sur `symfony/http-client-contracts` et `symfony/cache-contracts`, suggérés : `NominatimGeocoder` ;
  `PhotonGeocoder`, Photon sur les données d'OpenStreetMap, sans clé — le serveur public ou le vôtre —, une locale
  envoyée seulement dans une langue que le serveur connaît ; `GoogleMapsGeocoder` ; `NrcanGeocoder`, le service de
  géolocalisation de Ressources naturelles Canada, en anglais ou en français, sans clé ; `OpenCageGeocoder`,
  `HereGeocoder`, `MapboxGeocoder` (réponses temporaires ou permanentes), `AzureMapsGeocoder` ;
  `AdressesQuebecGeocoder`, le registre des adresses du Québec, sans clé ; `IpstackLocator`, qui interroge
  `https://api.ipstack.com` par défaut, le HTTP en clair étant une URL de base choisie en connaissance de cause ;
  `ChainGeocoder` et `CachedGeocoder`. Un pays de fournisseur qui n'est pas en deux lettres est une `GeocodingFailed`,
  qu'un `ChainGeocoder` passe. Les clés de `GoogleMapsGeocoder` et d'`IpstackLocator` sont `#[SensitiveParameter]`.
- Les bases de données MaxMind lues sur le serveur : `Geocoding\MaxMind\Database` et `Metadata`, d'après la
  spécification du format MaxMind DB, le fichier lu par blocs de 4 Ko dont jusqu'à 64 (256 Ko) sont gardés ;
  `MaxMindLocator`, un `IpLocator` sur une base de villes, où un pays qui n'est pas en deux lettres est une
  `GeocodingFailed` ; `InvalidDatabase`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
