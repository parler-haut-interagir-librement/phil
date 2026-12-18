<!-- phil-dev source-sha256=baad0650fab2b723447f76c96cddb0ef9057de204075abc156d1905a7331000f -->
# Référence

| Type | Nature | Rôle |
|---|---|---|
| `Url` | `final readonly class` | Une adresse Web absolue, normalisée |
| `UrlType` | interface, pour les enums | Un genre d'adresse et sa règle |
| `KnownUrlType` | enum adossée à une chaîne, `UrlType` | Les genres internationaux |
| `TypedUrl` | `final readonly class` | Une adresse et son genre, vérifiés |
| `UrlTypes` | `final class` | La détection du genre d'une adresse parmi des ensembles d'enums |
| `ServiceUrl` | `final readonly class` | L'adresse d'un service sur un hôte déclaré : un nom sans domaine ou une adresse IP ; `fromString()`, `resolve()`, `origin()` |
| `ServiceHosts` | `final readonly class` | Les hôtes des services qu'une application déclare, normalisés ; `declares()`, `all()` |
| `ShownAddress` | `final class` | Une adresse telle qu'un message ou un journal la montre : sa seule origine, `/…` pour le reste ; `of()`, `in()` |
| `TrustedRedirects` | `final readonly class` | Où un formulaire peut envoyer son visiteur : l'origine de la page et celles de confiance ; `target()`, `targetOr()`, `trusts()` |
| `TrackingParameters` | `final readonly class` | Les paramètres de pistage que retire `withoutTracking()` : `utm_*` et les identifiants de clic ; `shared()`, `with()`, `tracks()` |
| `Campaign` | `final readonly class` | Les cinq paramètres `utm_*` que `withCampaign()` ajoute aux liens du site lui-même |
| `PublicSuffixList` | `final readonly class` | La liste des suffixes publics que tient une application ; `publicSuffix()`, `registrableDomain()`, `sameSite()` |
| `CookielessVideo` | `final readonly class` | Le lecteur sans témoins d'une vidéo YouTube ou Vimeo ; `fromUrl()` |
| `Exception\UrlException` | interface | Chaque exception de la bibliothèque |
| `Exception\InvalidUrl` | `final class`, `InvalidArgumentException` | Une adresse refusée, ou qui n'est pas de son genre |
