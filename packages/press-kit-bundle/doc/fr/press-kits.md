<!-- phil-dev source-sha256=ea7eb32f6331fe351b8e97b42ffa695e52780245f95794033b1224a9914801ce -->
# Trousses de presse

## Une trousse et ses parties

Une `PressKit` est trouvée par sa clé, le dernier segment de son adresse : lettres minuscules, chiffres et traits
d'union intérieurs, 64 caractères au plus. Ses parties suivent la structure que presskit() a rendue courante :

| Partie | Type | Bornes |
|---|---|---|
| Nom | texte | 200 caractères |
| Fiche | liste de `Fact` : un libellé et sa valeur | 80 et 500 caractères |
| Description, historique | texte de plusieurs lignes | 10 000 caractères chacun |
| Caractéristiques, prix | listes de textes | 300 et 200 caractères |
| Logos | liste de `Logo` : un média, sa `LogoVariant` — `light`, `dark`, `monochrome`, `icon` — et un libellé facultatif, comme `SVG` | 80 caractères |
| Règles d'usage des logos | texte de plusieurs lignes | 5 000 caractères |
| Photos | liste de `Photo` : un média et une légende facultative | 300 caractères |
| Équipe | liste de `Biography` : nom, rôle facultatif, texte, portrait facultatif | 120, 120 et 5 000 caractères |
| Communiqués | liste de `PressRelease`, chacun avec sa propre clé | voir plus bas |
| Ce qu'en dit la presse | liste de `Quote` : texte, source, adresse facultative | 1 000 et 200 caractères |
| Liens | liste de `Link` : un libellé et une adresse HTTPS ou un chemin du site | 120 caractères |
| Relations de presse | un nom et une adresse courriel | 120 et 254 caractères |
| Langue | l'étiquette de la langue des textes, comme `fr` ou `fr-CA` ; facultative | |

Chaque liste contient cent éléments au plus. Les textes sont épurés de leurs espaces de début et de fin ; un texte
d'une ligne refuse les sauts de ligne et les caractères de contrôle, un texte de plusieurs lignes garde ses sauts de
ligne en `\n`. Un média est l'identifiant d'un média de `phil/media-bundle`, un UUID en minuscules. Tout le reste est
refusé par `InvalidPressKit`.

```php
use Phil\PressKitBundle\Domain\Logo;
use Phil\PressKitBundle\Domain\LogoVariant;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;

$kit = new PressKit(
    key: 'lantern',
    name: 'Lantern',
    published: true,
    logos: [new Logo($svg->id, LogoVariant::Dark, 'SVG'), new Logo($png->id, LogoVariant::Dark, 'PNG, 2000 px')],
    releases: [new PressRelease('launch', 'Lantern is out', $date, $text, embargo: $date)],
    language: 'en',
);
$store->save($kit);
```

Une trousse est immuable : pour la changer, construisez la nouvelle — `PressKit::fromArray()` sur `toArray()` est le
plus court chemin — et gardez-la sous la même clé.

## Publication et embargo

`PressKits::shown()` ne donne une trousse qu'une fois publiée, avec ses communiqués hors embargo, le plus récent
d'abord, ceux d'une même date par clé ; la trousse qu'elle contient n'a aucun autre communiqué. Un `PressRelease` garde
sa date avec le décalage reçu, pour que le jour montré n'en soit jamais un autre, et son embargo en UTC, à la seconde ;
`isOut()` est vrai sans embargo, ou à partir de son instant. Avant, le communiqué n'est ni montré, ni listé, ni mis dans
l'archive, et `PressKits::release()` ne le donne pas.

## L'archive

`PressKitArchive::write()` écrit toute la trousse dans un fichier ZIP :

| Entrée | Ce qu'elle contient |
|---|---|
| `press-kit.md` | La trousse en Markdown, ses intertitres ceux de l'option `archive.headings` ; elle finit par le crédit et la licence de chaque fichier |
| `releases/<date>-<clé>.md` | Chaque communiqué hors embargo |
| `logos/<n>-<variante>-<fichier>` | Chaque logo, numéroté dans l'ordre de la page |
| `photos/<n>-<fichier>` | Chaque photo |
| `team/<n>-<fichier>` | Le portrait de la n-ième personne |

Les médias sont lus par `KitFiles`. Au-delà de `archive.max_bytes`, `ArchiveFailed` est levée et rien n'est écrit : les
tailles que connaît la médiathèque sont additionnées avant toute lecture, puis celles des fichiers servis, puisqu'une
image peut être convertie. Un média disparu est laissé de côté. Les noms de fichiers ne gardent que leurs lettres,
chiffres, points, traits d'union et soulignés.

Un seul fichier à la fois est gardé en mémoire : PHP a besoin de la taille du média le plus lourd, quelques fois pour
une image dont les métadonnées sont retirées. L'archive prend jusqu'à deux fois `archive.max_bytes` dans le dossier
temporaire, et elle est refaite à chaque requête à laquelle aucun cache ne répond : donnez une limite de débit à la
route `phil_press_kit_archive`.

## Les pages publiques

| Route | Chemin sous le préfixe | Répond |
|---|---|---|
| `phil_press_kit_page` | `/{key}` | La page de la trousse, rendue par le gabarit de l'option `template` |
| `phil_press_kit_archive` | `/{key}/press-kit.zip` | L'archive, téléchargée |
| `phil_press_kit_file` | `/{key}/media/{medium}` | Le fichier d'un média que la trousse nomme |

Une trousse non publiée, une clé inconnue et un média que la trousse ne nomme pas répondent tous 404. Un fichier est
servi comme `MediaLibrary::publicOriginal()` le donne — une image dépouillée de ses métadonnées —, avec
`X-Content-Type-Options: nosniff` et une politique de sécurité du contenu qui n'exécute rien ; une image PNG, JPEG,
WebP, AVIF ou GIF s'affiche dans le navigateur, un SVG ou tout autre fichier est téléchargé. La page elle-même donne
des liens vers les fichiers, chacun suivi du crédit et de la licence que son média porte dans `phil/media-bundle` :
sans ses métadonnées, un fichier ne les dit plus. Un navigateur ou un mandataire peut garder les pages cinq minutes.

### La langue de la page

Les intertitres et les libellés sont dans la langue de la requête. Les textes de la trousse sont marqués de sa propre
langue, `lang`, quand elle la dit : un lecteur d'écran lit en français une trousse française sur une page anglaise.

### Données structurées

`kit.html.twig` décrit les communiqués qu'il montre comme des éléments `NewsArticle` de schema.org, dans un seul
`<script type="application/ld+json">` placé après eux : titre, date, lieu, résumé en `description`, texte en
`articleBody`, la langue de la trousse ou sinon de la requête, et la trousse comme auteur et comme éditeur. Chaque article est le fragment
`#release-<key>` de la page où il se lit, sans sa chaîne de requête. Un communiqué sous embargo n'y est jamais. Le JSON
échappe `<`, `>`, `&` et les guillemets : aucun texte d'un communiqué ne peut fermer l'élément.
`ShownPressKit::newsArticles()` donne le même JSON à un gabarit de l'application.

## L'effacement d'une personne

`PressKits::erasePerson()` retire les biographies d'une personne, son nom comparé sans la casse et sans les espaces
autour, de chaque trousse, et donne le nombre de trousses changées. Le portrait reste un média de `phil/media-bundle`,
à effacer là s'il le faut.
