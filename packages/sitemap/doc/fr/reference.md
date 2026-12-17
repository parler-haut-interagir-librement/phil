<!-- phil-dev source-sha256=a36249d78b7ecd111a8094bc77da440d8a535f6a9f9dd22f6a5e27b1cdc083cc -->
# Référence

## Pages

| Type | Genre | Rôle |
|---|---|---|
| `Url` | `final readonly class` | Une page : `loc`, `lastmod`, `changefreq`, `priority`, `alternates`, `images` ; `withImages($images)` ne garde que les images données |
| `ChangeFrequency` | enum | `always`, `hourly`, `daily`, `weekly`, `monthly`, `yearly`, `never` |
| `Alternate` | `final readonly class` | La même page dans une autre langue : `hreflang` et `href` |
| `Image` | `final readonly class` | Une image que la page montre, par son adresse |
| `InvalidSitemap` | `InvalidArgumentException` | Ce qu'un plan de site ne peut pas contenir |

| Règle | |
|---|---|
| Une adresse — page, variante, image, fichier | absolue, HTTP ou HTTPS, au plus 2048 caractères, lue par phil/url comme un navigateur la lit ; sans nom d'utilisateur ni mot de passe, sans adresse IP, sans hôte d'un seul nom ; `localhost` et `.localhost` seulement avec `allowLocalhost: true` ; gardée sous sa forme canonique |
| Une priorité | de 0,0 à 1,0, par pas de 0,1, écrite avec une décimale |
| Les images d'une page | au plus 1000 |
| Un `hreflang` | une langue, peut-être suivie d'une écriture ou d'une région — `fr`, `fr-CA`, `zh-Hant-TW` — ou `x-default` ; `fr_CA` s'écrit `fr-CA` |

Les moteurs de recherche s'attendent à ce que les variantes d'une page listent toutes les langues de la page, la
sienne comprise.

`Url::$loc`, `Alternate::$href` et `Image::$loc` contiennent l'adresse telle que phil/url l'écrit :
`HTTPS://Example.COM/a/../b` donne `https://example.com/b`, `https://bücher.example/` donne
`https://xn--bcher-kva.example/`. Une adresse avec un nom d'utilisateur est refusée, puisque
`https://example.com@evil.example/` mène à evil.example ; tout comme une adresse dont l'hôte est une adresse IP ou un
seul nom, qu'aucun moteur de recherche n'atteint, `localhost` et les noms sous `.localhost` compris. Sur un poste de
développement et en test, passez `allowLocalhost: true` à `Url`, `Alternate`, `Image` et `XmlWriter::index()` : ils
prennent alors `http://localhost:8000/` et `http://app.localhost/`, jamais `http://127.0.0.1/`.

`lastmod` est le moment où le contenu de la page a changé pour la dernière fois d'une façon qu'un lecteur
remarquerait. Google ne le lit que s'il se montre exact avec le temps, et ignore `changefreq` et `priority`, gardés pour
les autres moteurs : donnez la date que garde la page — son `updatedAt` —, jamais l'heure où le plan de site est
construit, qui bougerait à chaque visite du robot. Il s'écrit au format W3C Datetime avec le décalage de sa date : une
page modifiée à 9 h 15 à Toronto en hiver donne `2026-01-15T09:15:00-05:00`.

`withImages($images)` donne la même page avec seulement les images données — celles qu'un site peut encore lister quand
un dossier devient privé —, sous la même limite de 1000.

## Sections et fichiers

| Type | Genre | Rôle |
|---|---|---|
| `UrlContainer` | interface | `add(Url, string $section)` |
| `UrlProvider` | interface | `provide(UrlContainer, ?string $section)` : ajoute les pages d'une partie d'un site |
| `Sitemap` | `final class`, un `UrlContainer` | Les pages par section ; `sections()`, `files()`, `checkSection()`, `sectionNamed()` et `sectionOfFile()` |

Une section compte de 1 à 64 lettres minuscules, chiffres, traits d'union ou soulignés. Elle commence par une lettre
ou un chiffre, et ne se termine pas par un souligné suivi de chiffres (`news_1`), qui nomment les parties numérotées
d'une section. Un `Sitemap` construit pour une section ne garde que les pages de celle-ci ; un fournisseur à qui on
demande une section peut éviter les autres pour ne pas les charger.

`files($perFile, $maxBytes)` donne son nom à chaque fichier : celui de la section — `news` — quand ses pages tiennent
dans un fichier, des parties numérotées — `news_0`, `news_1` — sinon. Un fichier contient au plus 50 000 pages
(`Sitemap::MAX_PER_FILE`) et 52 428 800 octets de XML non compressé (`Sitemap::MAX_BYTES`, les 50 Mo du protocole) ;
des limites plus petites peuvent être données. Un fichier est fermé avant la page qui lui ferait dépasser l'une ou
l'autre : les octets sont ceux qu'écrit `XmlWriter::urlset()`, si bien que les longues adresses, les accents encodés,
les variantes et les images les atteignent bien avant les pages. Une page plus lourde à elle seule que `$maxBytes` a
quand même un fichier, seule. `Sitemap::sectionOfFile($name)` retrouve la section à partir du nom d'un fichier : `news` pour `news` et
pour `news_1`. `Sitemap::sectionNamed($key)` donne à un fournisseur la section d'une clé à lui qui peut se terminer
par un souligné et des chiffres — un type de contenu, un genre — : ce souligné devient un trait d'union,
`news_2026` donne `news-2026`.

## XML

`XmlWriter::urlset($urls)` écrit un fichier : `XmlWriter::URLSET_START`, puis chaque page telle que l'écrit
`XmlWriter::url($url)` — son `<loc>`, puis ce qu'elle sait de `<lastmod>`, `<changefreq>` et `<priority>`, un
`<xhtml:link rel="alternate">` par variante et un `<image:image>` par image —, puis `XmlWriter::URLSET_END`.
`XmlWriter::index($files)` écrit le `sitemapindex` : l'adresse de chaque fichier et le `<lastmod>` le plus récent de
ses pages, quand l'une en a un. Le texte est échappé pour le XML.
