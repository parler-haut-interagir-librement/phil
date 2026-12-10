<!-- phil-dev source-sha256=1ed68c790420cd6446172734bb023b064a5038ae61fa69eb82b7cd5408bc36b5 -->
# Référence

| Type | Genre | Rôle |
|---|---|---|
| `PhilGeoBundle` | `final class`, `AbstractBundle` | Alias `phil_geo` ; ajoute le mappage de `Coordinates` à l'ORM, enregistre le type de formulaire et l'extension Twig |
| `PhilGeoBundle::LOCK_FACTORY` | `const string` | La fabrique de verrous de `symfony/lock`, qu'un compte MaxMind exige ; le constructeur en prend une autre classe, pour les tests |
| `PhilGeoBundle::DOCTRINE_MAPPING` | `const string` | `phil_geo.doctrine_mapping`, le paramètre défini quand l'ORM est configuré et que `doctrine_mapping` est activé |
| `Infrastructure\Doctrine\CoordinatesMappingDriver` | `final readonly class`, `MappingDriver` de Doctrine | Associe `Coordinates` avec les attributs de `CoordinatesEmbeddable` |
| `Infrastructure\Doctrine\CoordinatesEmbeddable` | `final class`, `#[ORM\Embeddable]`, interne | Les attributs de `Coordinates` : deux colonnes `float`, `latitude` et `longitude` |
| `Infrastructure\Form\CoordinatesType` | type de formulaire | Une position en deux champs |
| `Infrastructure\Form\CoordinatesTransformer` | transformateur de données | Entre `Coordinates` et les deux champs |
| `Infrastructure\Twig\GeoExtension` | extension Twig | `geo_distance()`, `format_distance`, `geo_attributes()`, `geo_schema()` |
| `Infrastructure\DependencyInjection\GeocodingServices` | `final class` | Enregistre les géocodeurs, la chaîne, le cache et le localisateur IP de la configuration |
| `Infrastructure\MaxMind\DatabaseUpdater` | `final readonly class` | Télécharge la plus récente base MaxMind, la vérifie, la met en place ; une exécution à la fois, sous un verrou de Symfony Lock nommé d'après la base (`LOCK_PREFIX`), un fichier flock à côté d'elle sans fabrique propre, qui vit au plus `LOCK_TTL` secondes dans un stockage dont les verrous expirent |
| `Infrastructure\MaxMind\UpdateFailed` | `final class`, `RuntimeException` | Une mise à jour qui a échoué ; la base en place est gardée |
| `Infrastructure\Console\UpdateMaxMindDatabaseCommand` | commande de console | `phil:geo:maxmind:update`, `--force` |
| `assets/src/distance.js` | module JavaScript | `distance()`, `sortByDistance()`, `formatDistance()`, `positionOf()` |
| `assets/src/distance_sort_controller.js` | contrôleur Stimulus | `distance-sort` |
