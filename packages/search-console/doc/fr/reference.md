<!-- phil-dev source-sha256=dc1f977fe776f86b966da9b74ca217b0a661464d48ab39a7b53131e22310b33b -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `SearchConsoleClient` | Lit les propriétés, l'analyse de recherche, les plans de site, et l'inspection d'une adresse |
| `Property` | Une propriété de domaine ou un préfixe d'adresse, et les adresses qu'elle couvre |
| `Site` | Une propriété du compte, avec son `PermissionLevel` |
| `PermissionLevel` | Propriétaire, utilisateur complet, utilisateur restreint ou non vérifié ; si le compte peut lire |
| `SearchAnalyticsQuery` | Les jours, dimensions, type de recherche, filtres, façon de compter, état des données et page d'un rapport |
| `DateRange` | Des jours dans le fuseau de Search Console, les deux bouts compris |
| `Dimension` | Requête, page, pays, appareil, apparence dans les résultats, date ou heure |
| `Filter`, `FilterOperator` | Une condition sur une dimension : égalité, contenu ou expression régulière RE2 |
| `SearchType` | Web, images, vidéos, actualités, Discover ou Google Actualités |
| `Aggregation` | Compter par propriété, par page, par panneau News Showcase, ou au choix de Google |
| `DataState` | Les jours définitifs seulement, ou les derniers aussi, par jour ou par heure |
| `SearchAnalyticsReport` | Une page de lignes, la façon dont Google les a comptées, et le premier jour ou la première heure non définitif |
| `Row` | Les clés d'une ligne par dimension, clics, impressions, taux de clics, position, et si elle est provisoire |
| `Sitemap`, `SitemapContent` | Un plan de site soumis, son état, et ce qu'il liste de chaque sorte |
| `UrlInspection` | Ce que l'index sait d'une adresse |
| `CrawlBlock` | La règle qui tient une page à l'écart : robots.txt, une balise meta ou un en-tête, expliquée |
| `Contract\AccessTokenProviderInterface` | Donne le jeton d'accès de chaque requête |
| `Contract\TokenGrantInterface` | Les champs d'une demande de jeton |
| `Auth\GoogleTokens` | Des jetons du point de jetons de Google, gardés jusqu'à presque leur expiration |
| `Auth\ServiceAccount` | Un compte de service lu de sa clé JSON, qui signe ses assertions |
| `Auth\RefreshToken` | Le consentement d'une personne, comme client OAuth et jeton d'actualisation |
| `Auth\StaticAccessToken` | Un jeton que l'application a obtenu par ses propres moyens |
| `Exception\SearchConsoleException` | Chaque exception du paquet |
| `Exception\InvalidQuery`, `Exception\InvalidCredentials` | Des valeurs refusées avant toute requête |
| `Exception\TokenRefused`, `Exception\RequestFailed` | Des erreurs que Google a répondues |
| `Exception\Unreachable`, `Exception\UnreadableAnswer` | Aucune réponse, ou une que le paquet ne peut pas lire |
