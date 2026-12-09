<!-- phil-dev source-sha256=96b7d5ce94905bdfcb576f9fd3ccab33ddd4b315967ee37ae67b37271ad95331 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder l'état de chaque source | Implémentez `State\SourceStateStore` : `load(string $sourceId): ?SourceState` et `save(SourceState $state)`. Une table de base de données indexée par l'identifiant de la source suffit ; `SourceState` est une valeur faite de scalaires, de dates, d'un `FetchValidators` et d'un `SourceFailure`, et son `seen` un tableau de chaînes indexé par des chaînes. |
| Lire les fils autrement | Implémentez `Source\FeedFetcher` : donnez un `Fetched` — `Fetched::body()` avec l'adresse qui a répondu, ou `Fetched::notModified()` — ou lancez `SourceUnavailable`. Un cache, un test ou un autre protocole est un autre lecteur de fils. |
| Purifier selon une autre politique | Passez à `Html\EntryHtml` un autre `Phil\Markup\HtmlPurifier`, un autre `Level` ou une autre `ImagePolicy` : `SanitizerPurifier::defaultPolicies($mediaHosts)` ne garde que les images des hôtes donnés. |
| Espacer les lectures autrement | Passez à `FeedImporter` une `State\RefreshPolicy` avec d'autres délais. |
| Borner ce qu'une lecture apporte | Passez à `FeedImporter` d'autres `ImportRules`. |
| Lire des fils plus grands ou plus petits | Passez à `Feed\FeedReader` d'autres `ReaderLimits`, et donnez les mêmes à `HttpFeedFetcher::create()` pour que le client lise autant d'octets. |

## Écrire les brouillons dans le contenu de l'application

La bibliothèque donne des brouillons ; l'application les écrit. Un adaptateur lit chaque `ImportOutcome` et, pour
chaque `EntryDraft` de `added`, crée son contenu — un message d'un espace, un article, un lien — indexé par le
`sourceId` et la `key` du brouillon, pour qu'un brouillon ne soit jamais écrit deux fois même si une lecture est
rejouée ; pour chaque brouillon de `changed`, il met ce contenu à jour, ou le laisse quand un éditeur l'a modifié
depuis. Il montre le `link` du brouillon comme source du contenu, pour que les lecteurs rejoignent l'original et que
l'œuvre reste attribuée à son auteur, et son `bodyHtml()`, déjà purifié, comme corps.

Une application Symfony lance `refreshDue()` depuis un message planifié, une source par message quand les sources sont
nombreuses, et passe à `receive()` les corps qu'un concentrateur WebSub livre, une fois leur signature vérifiée.
