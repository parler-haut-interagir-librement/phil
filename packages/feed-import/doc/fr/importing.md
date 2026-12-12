<!-- phil-dev source-sha256=b397e35049b219d991f12c87f32798c0a0cff2e7cee0b219b7b83f577fc1053f -->
# Importer

`FeedImporter` relit une source et donne les brouillons de ce qui est nouveau ou modifié depuis sa dernière lecture. Il
ne garde rien lui-même : l'état de chaque source est derrière `State\SourceStateStore`, pour qu'un même importateur
serve pareillement chaque requête d'un worker.

```php
$importer = new FeedImporter($fetcher, $states, $html, $clock, $reader, $policy, $rules);
$outcome = $importer->refresh($source);       // one source, now
$outcomes = $importer->refreshDue($sources);  // the sources the refresh policy says are due
$outcome = $importer->receive($source, $body); // a feed a WebSub hub pushed
```

## Sources

`Source\FeedSource::of(string $id, Url|string $url)` nomme un fil : son identifiant, sous lequel son état est gardé — 1
à 255 octets, aucun caractère de contrôle —, et son adresse, une adresse `http` ou `https` publique au sens de
`phil/url`. `feed://…` est lu comme `https://…`, et `feed:https://…` comme l'adresse qu'il enveloppe. Tout le reste
lance `Exception\InvalidSource`, dont le message montre l'adresse par sa seule origine.

## Lecture

`Source\HttpFeedFetcher` lit le fil par `phil/safe-http` : aucun réseau privé, chaque redirection vérifiée, le temps et
les octets bornés. `HttpFeedFetcher::create()` lui donne son propre client : 10 secondes pour se connecter et attendre,
30 pour toute la lecture, les octets du lecteur, 3 redirections, l'agent utilisateur `PhilFeedImport/0.1`. Son
`resolve` fixe l'adresse d'un nom d'hôte, comme le `--resolve` de curl ; cette adresse est toujours vérifiée contre les
réseaux privés.

- La lecture est **conditionnelle** : l'`ETag` et le `Last-Modified` de la dernière réponse sont renvoyés comme
  `If-None-Match` et `If-Modified-Since`, et un `304 Not Modified` ne change que les dates de l'état. Un validateur
  vide, de plus de 1 024 octets ou qui contient un caractère de contrôle n'est pas gardé.
- L'adresse qui a répondu, après les redirections, est la base des adresses relatives du fil.
- Un échec lance `Exception\SourceUnavailable`, d'un `Source\FailureKind` : `Unreachable`, `Status` (avec le statut),
  `Refused` (un réseau privé ou trop de redirections), `TooLarge`, `Invalid`. Son message montre l'adresse par sa seule
  origine, `/…` tenant lieu du reste, puisqu'un fil privé garde son jeton dans son chemin ou sa requête.
- Un `429` ou un `503` avec un `Retry-After` en secondes transmet ce délai, comme `retryAfter` ; un `Retry-After` donné
  sous forme de date n'est pas lu.

## Entrées nouvelles et modifiées

Un fil est une fenêtre sur ses dernières entrées, pas un tout :

- une entrée est **nouvelle** quand sa clé n'a jamais été vue pour la source ; **modifiée** quand elle l'a été, avec une
  autre empreinte (voir [Lire des fils](reading.md#ce-que-donne-une-entrée)) ;
- une entrée qui quitte le fil n'est pas supprimée, et une entrée déjà vue n'est jamais importée deux fois ;
- une entrée donnée deux fois dans le même fil compte une fois, la première ;
- `ImportOutcome::$added` contient les nouvelles entrées **de la plus ancienne à la plus récente**, pour qu'un espace
  se lise dans l'ordre : la plus récente d'abord, celles sans date après elles, les plus récentes gardées, puis la liste
  renversée ; `ImportOutcome::$changed` contient les entrées modifiées dans l'ordre du fil.

Les clés vues sont gardées dans l'état avec leurs empreintes, celles de la dernière lecture d'abord,
`ImportRules::$maxSeen` au plus.

## Les règles

`ImportRules` borne ce qu'une lecture apporte, pour qu'un fil suivi pour la première fois, ou un fil qui republie ses
archives, n'inonde pas un espace :

| Règle | Par défaut | Plage |
|---|---|---|
| `maxNew` — les nouvelles entrées les plus récentes gardées ; les autres sont marquées vues et comptées dans `ImportOutcome::$skipped` | 50 | 1 à 1 000 |
| `maxAgeDays` — une nouvelle entrée datée de plus loin est marquée vue et sautée ; une entrée sans date est gardée | aucune | 1 à 36 500 |
| `maxSeen` — les clés retenues par source | 2 000 | 100 à 10 000 |

Une entrée oubliée au-delà de `maxSeen` et encore dans le fil reviendrait comme nouvelle : la borne reste bien au-dessus
de la longueur d'un fil.

## Le HTML d'un brouillon

`Html\EntryHtml` rend le résumé et le contenu de chaque brouillon sûrs à afficher, en gardant où mènent ses liens et ses
images :

1. le fragment est analysé comme un navigateur l'analyse, par l'analyseur HTML5 de PHP ;
2. chaque `href` et chaque `src` est rendu absolu par rapport à la base de l'entrée — une adresse relative mènerait
   sinon dans le site de l'application —, et celui qu'on ne peut pas résoudre est retiré ; `srcset` est retiré ;
3. les images suivent l'`Html\ImagePolicy` : `Link`, par défaut, change chaque image en un lien vers son adresse, de
   texte le `alt` de l'image ou l'adresse — aucun navigateur de lecteur n'appelle l'autre site avant que le lecteur
   suive le lien ; `Keep` les garde, le purificateur décidant encore de quels hôtes une image peut venir ; `Drop` les
   retire, leur `alt` gardé comme texte ;
4. le résultat passe ensuite par le `HtmlPurifier` de `phil/markup` à son niveau, `forum` par défaut : paragraphes,
   liens, listes, citations, code et images, rien qui s'exécute, charge un cadre ou soumet.

Un HTML qui en sort vide est null. `EntryDraft::bodyHtml()` donne le contenu, ou le résumé quand le fil ne donne que lui.
Une entrée dont le purificateur refuse le HTML comme trop gros est laissée de côté comme une `RejectedEntry` de raison
`too-large`, et tout de même marquée vue.

## Échecs et politique de rafraîchissement

Une source qui échoue garde les entrées qu'elle avait vues. Son état note le `State\SourceFailure` — genre, message,
date, statut —, les échecs d'affilée, et le moment avant lequel la source a demandé de ne pas être relue, tiré de
`retryAfter`, borné à sept jours. Un fil que le lecteur refuse est un échec de genre `Invalid`, ou `TooLarge` au-delà de
ses octets.

`State\RefreshPolicy` dit quand `refreshDue()` relit une source, puisqu'un importateur lit les serveurs des autres :

| Cas | Délai après la dernière vérification |
|---|---|
| jamais vérifiée | due maintenant |
| qui fonctionne | `interval` (1 heure), ou le `ttl` du fil s'il est plus long, jusqu'à sept jours ; doublé pour chaque lecture d'affilée qui n'a rien trouvé de nouveau — un `304` compte —, jusqu'à `idle` (1 jour) |
| qui échoue | `retry` (5 minutes), doublé pour chaque échec d'affilée après le premier, jusqu'à `backoff` (1 jour) |
| priée d'attendre | pas avant le moment de son `Retry-After` |

Chaque délai est entre 60 secondes et sept jours ; `idle` vaut au moins `interval`, et `backoff` au moins `retry`. Une
lecture qui trouve une entrée nouvelle ou modifiée ramène l'intervalle.

## WebSub

Un fil qui annonce un concentrateur WebSub et sa propre adresse donne `ImportOutcome::$webSub`, un `WebSubHint` avec le
`hub` et le `topic`. L'application s'abonne, vérifie les requêtes du concentrateur et la signature de chaque livraison,
puis passe le corps à `FeedImporter::receive()`, qui l'importe comme une lecture, sans requête, en gardant les
validateurs de la dernière lecture. Un corps qui n'est pas un fil lance `Exception\UnreadableFeed`, pour que
l'application réponde par une erreur ; rien n'est noté comme un échec.

## Ce que l'importateur ne fait jamais

- Il ne récupère jamais la page derrière le lien d'une entrée, ni aucune image ni pièce jointe : il importe ce que
  l'auteur a publié dans le fil, et renvoie au reste par un lien, pour que l'œuvre reste attribuée à son auteur.
- Il ne stocke jamais rien lui-même, et n'envoie rien aux sites qu'il lit que ses requêtes.
