<!-- phil-dev source-sha256=cad9d1d4e501e7200af0dfbd1ad963258812c24ab7c965bdf378e839a0754a98 -->
# Référence

| Type | Nature | Rôle |
|---|---|---|
| `PhilSearchBundle` | `final class`, `AbstractBundle` | Alias `phil_search` ; `PROVIDER_TAG`, `SYNONYM_PROVIDER_TAG` ; `LOUPE_INDEX` et `LOUPE_FACTORY`, les classes qu'enregistre `adapter: loupe`, et `LOUPE_LOCK_TTL`, la valeur par défaut de `loupe.lock.ttl` ; `SYNONYM_STORE` et `FILE_SYNONYM_STORE`, celles de `phil/search-synonyms` |
| `Domain\ValueObject\Document`, `Index`, `SearchQuery`, `SearchResult`, `FacetValue` | valeurs | Un document ; un nom d'index ; une requête, ses filtres, ses facettes, sa langue et ses termes ; une page de résultats et ses facettes ; une valeur de facette et son compte |
| `Domain\ValueObject\Phrase`, `SynonymRule` | valeurs | La façon de comparer les mots ; une règle de synonymes, d'équivalence ou à sens unique |
| `Domain\ValueObject\Day` | valeur | Un jour dans le fuseau d'une personne : sa date du calendrier, les quarts d'heure en UTC qu'il couvre |
| `Domain\Exception\SearchException`, `InvalidSearch` | exceptions | Tout ce que lève le bundle |
| `Application\Search` | `final readonly class` | Indexer, retirer, oublier, chercher, reconstruire ; `addressesOf()`, la place d'une ressource dans les index ; `hiddenAt()`, où elle ne doit plus être trouvée |
| `Application\SearchIndex`, `DocumentProvider` | interfaces | L'index — indexer, retirer, vider, reconstruire, chercher — ; les documents de l'application |
| `Application\Contract\SynonymProvider`, `RejectedForms`, `SynonymAwareIndex` | interfaces | Les synonymes d'une langue ; les formes qu'un vocabulaire rejette ; un index qui garde lui-même des synonymes |
| `Application\Contract\VisibleDocuments` | interface | Un fournisseur qui dit, à chaque recherche, quels documents trouvés la personne peut encore voir |
| `Application\SynonymExpander` | `final class`, `kernel.reset` | Les synonymes de chaque fournisseur appliqués à une requête ; la liste que reçoit un moteur |
| `Application\RejectedFormSynonyms` | `final readonly class` | Les formes rejetées sous forme de synonymes à sens unique |
| `Application\SearchRequest` | `final readonly class` | Ce qu'un visiteur a demandé à une page de résultats ; les chaînes de requête qui retirent des filtres ; le code de la page, 404 pour une combinaison vide ou répétée |
| `Application\SearchActionSchema` | `final class` | La recherche du site sous forme de `WebSite` schema.org avec sa `SearchAction` |
| `Infrastructure\Doctrine\DbalSearchIndex`, `SearchTable`, `SearchSchemaListener` | adaptateur | Une table de la base de données |
| `Infrastructure\Doctrine\IndexOnFlushListener` | écouteur Doctrine, `kernel.reset` | Les entités indexées après chaque `flush`, avec `index_entities: direct` |
| `Infrastructure\Outbox\OutboxIndexingListener` | écouteur Doctrine, `kernel.reset` | Les changements de chaque `flush` notés dans l'outbox, dans sa transaction, avec `index_entities: outbox` |
| `Infrastructure\Outbox\SearchOutboxCodec` | `EventCodec` de `phil/outbox`, étiqueté `phil_outbox.codec` | Reconstruit les enregistrements de `phil_search.index_entity` et de `phil_search.remove_document` |
| `Infrastructure\Outbox\IndexEntity`, `RemoveDocument` | `final readonly class` | Une entité à indexer de nouveau, par sa classe et son identifiant ; un document à retirer, par son index et son identifiant |
| `Infrastructure\Outbox\OutboxIndexer` | écouteur d'événements | Indexe ou retire ce que le relais de l'outbox envoie |
| `Infrastructure\Meilisearch\MeilisearchIndex`, `SearchFailed` | adaptateur | L'API HTTP de Meilisearch ; `REBUILD_SUFFIX` |
| `Infrastructure\Console\ReindexCommand`, `SynonymsCommand` | commandes de console | `phil:search:reindex`, `phil:search:synonyms` |
| `Infrastructure\SearchSynonyms\SynonymStoreProvider` | adaptateur | Le magasin de `phil/search-synonyms` sous forme de `SynonymProvider` |
| `Infrastructure\Twig\Components\SearchFiltersComponent` | composant Twig | `PhilSearchFilters` |
| `Infrastructure\Twig\KitComponents`, `Infrastructure\DependencyInjection\KitSubdirectoryPass` | services | Les noms des recettes du kit |
| `assets/src/filters_controller.js` | contrôleur Stimulus | `phil--search-bundle--filters` |
