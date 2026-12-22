<!-- phil-dev source-sha256=ddc5c326e423efca2189dc87435362dc042b58fda8e9ff7a76a35a3412ccedaf -->
# Référence

| Type | Nature | Rôle |
|---|---|---|
| `PhilReferencesBundle` | `final class`, `AbstractBundle` | Alias `phil_references` ; `COLLECTOR_TAG`, `TARGET_TAG` |
| `Phil\Resource\ResourceReference` | `final readonly class`, de `phil/resource`, une dépendance | Un genre et un identifiant |
| `Domain\ValueObject\Usage` | `final readonly class` | Une source, un champ, une cible, une force |
| `Domain\Enum\ReferenceStrength` | énumération | `Strong`, la valeur par défaut, refuse la suppression de sa cible ; `Weak` la laisse partir |
| `Domain\Exception\ReferencesException` | interface | Tout ce que lève le bundle |
| `Domain\Exception\InvalidReference`, `StillReferenced` | exceptions | Une mauvaise valeur ; une ressource encore utilisée |
| `Domain\Repository\UsageRepository` | interface | Le port |
| `Application\References` | `final readonly class` | Usages, vérification avant suppression, liens rompus |
| `Application\ReferenceCollector`, `ReferenceTarget` | interfaces | Les sources et les cibles de l'application |
| `Application\Link` | `final readonly class` | Un lien qu'a trouvé un collecteur, fort sauf indication contraire |
| `Infrastructure\Doctrine\DbalUsageRepository` | dépôt | Le port sur Doctrine DBAL |
| `Infrastructure\Doctrine\UsageTable`, `UsageSchemaListener` | schéma | `phil_reference_usage` dans le schéma de l'ORM |
| `Infrastructure\Doctrine\ReferenceTrackingListener` | écouteur Doctrine | Usages à chaque *flush* ; suppression refusée |
| `Infrastructure\Doctrine\Contract\StoredSources`, `FreshStoredSources` | interface, lecteur | Une source mise à jour, telle que la base la contient |
| `Infrastructure\Console\CheckReferencesCommand` | commande console | `phil:references:check` |
