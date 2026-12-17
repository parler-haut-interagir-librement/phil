<!-- phil-dev source-sha256=170bc4bcd1520f1b7fe271f18123f6c32b5efb30349546799bed22f2ddd6b525 -->
# phil/search-console

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/search-console/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/search-console)

**Lire Google Search Console pour tout site : clics et positions par requête, page, pays ou jour, journées provisoires
marquées, plans de site, et état d'indexation d'une adresse.**

phil/search-console lit l'API de Search Console pour les propriétés qu'un compte peut lire, quel que soit le site : une
propriété de domaine, `sc-domain:example.com`, ou un préfixe d'adresse, `https://example.com/blog/`. Il donne l'analyse
de recherche — clics, impressions, taux de clics et position moyenne, regroupés par requête, page, pays, appareil,
apparence dans les résultats, jour ou heure —, les plans de site soumis et ce que Google y a trouvé, et ce que l'index
sait d'une adresse : son verdict, si robots.txt ou un `noindex` l'en tient à l'écart, et quelle adresse canonique
Google a choisie.

Google garde seize mois de chiffres, donne 25 000 lignes par page, et laisse de côté les requêtes les plus rares par
respect de la vie privée. Le paquet lit page après page, marque provisoires les lignes des journées que Google n'a pas
fermées, pour qu'une application qui les copie chaque jour les remplace à sa copie suivante, et garde chaque clé telle
que Google la donne : une adresse de page n'est pas normalisée, une requête n'est pas ramenée en minuscules, une requête
masquée n'est pas devinée.

Il ne fait que lire. Il demande la portée `webmasters.readonly`, ne soumet aucun plan de site, n'ajoute aucune
propriété et n'offre aucune inspection en masse, que les quotas de Google ne permettraient pas. Il s'autorise comme
compte de service de Google Cloud, que le propriétaire du site ajoute comme utilisateur de la propriété, ou avec le
jeton d'actualisation d'une personne qui a permis à l'application de lire son Search Console ; les clés et les jetons ne
sont jamais montrés. Chaque requête passe par phil/safe-http vers les propres hôtes de Google, dans des limites de temps
et de taille.

C'est une bibliothèque PHP. Elle ne garde rien : l'application range les lignes, et planifie les copies.

## État

| Partie | État |
|---|---|
| `SearchConsoleClient` : propriétés, analyse de recherche par page ou toutes les lignes, plans de site, inspection d'une adresse | Implémenté et testé |
| `SearchAnalyticsQuery`, `Filter`, `DateRange`, `Property` : requêtes vérifiées avant leur envoi | Implémenté et testé |
| Journées et heures provisoires marquées sur chaque ligne | Implémenté et testé |
| `GoogleTokens` avec `ServiceAccount` ou `RefreshToken` ; `StaticAccessToken` | Implémenté et testé |
| Réponses lues champ par champ, `UnreadableAnswer` sinon | Implémenté, testé et fuzzé |
| Bing Webmaster Tools derrière les mêmes objets | Non prévu pour 0.1 |
| L'écran de consentement OAuth, le rangement des jetons, la planification des copies | Non prévu : à l'application, ou à un bundle |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Autorisation](doc/fr/authorization.md) | Un compte de service ou le consentement d'une personne, les jetons, et ce qui n'est jamais montré. |
| [Analyse de recherche](doc/fr/search-analytics.md) | Les requêtes, les filtres, les pages de lignes, les journées provisoires, et la copie quotidienne des chiffres. |
| [Plans de site et inspection](doc/fr/sitemaps-and-inspection.md) | Les plans de site d'une propriété, et ce que l'index sait d'une adresse. |
| [Erreurs et limites](doc/fr/errors.md) | Les exceptions, ce qui vaut la peine d'être réessayé, et les limites de chaque requête. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/search-console symfony/http-client
```

```php
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Auth\GoogleTokens;
use Phil\SearchConsole\Auth\ServiceAccount;
use Phil\SearchConsole\DataState;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\SearchAnalyticsQuery;
use Phil\SearchConsole\SearchConsoleClient;

$tokens = new GoogleTokens(new SafeHttpClient(limits: GoogleTokens::limits()), ServiceAccount::fromJson($keyFile));
$client = new SearchConsoleClient(new SafeHttpClient(limits: SearchConsoleClient::limits()), $tokens);

$query = new SearchAnalyticsQuery(DateRange::lastDays(28, new DateTimeImmutable()), [Dimension::Date, Dimension::Query], dataState: DataState::All);

foreach ($client->rows(Property::of('sc-domain:example.com'), $query) as $row) {
    // $row->key(Dimension::Query), $row->clicks, $row->impressions, $row->ctr, $row->position, $row->provisional
}
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-ctype`, `ext-json`, `ext-mbstring`, `ext-openssl` et `ext-sodium` ;
`phil/safe-http` 0.3, `phil/url` 0.1, `psr/clock` 1, et le client HTTP de Symfony, par lequel lit phil/safe-http.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
