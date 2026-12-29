<!-- phil-dev source-sha256=91630fe7251e8604e6169135748759eeaaf30a5b63400be0be8cc506ab7538d8 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `FileInfo`, `Media`, `MediaVersion`, `MediaCollection` | Chaque vérification et chaque borne ; les versions ; les descriptions, les licences, les points focaux ; les tables et les colonnes |
| Les noms envoyés | Les caractères de contrôle et de format refusés, dont les marques bidirectionnelles et les octets nuls ; les noms qui commencent comme une formule refusés, ces signes gardés à l'intérieur d'un nom ; la NFC ; un nom enregistré sous des règles plus anciennes relu ; le slug ASCII de noms accentués, grecs et japonais ; l'original écrit avec le nom envoyé dans un `NamedMediaStorage` |
| `ImageFormat`, `RenderBox`, `UrlSigner` | Chaque règle ; recadrages et ajustements, arrondis, jamais d'agrandissement ; signatures et expiration |
| Les transformations, `Transformers` | Chaque étape, le point focal qui suit, les arrondis, `upscale`, les positions et les arrière-plans, chaque définition refusée |
| `MediaLibrary`, `DoctrineMediaRepository` | Téléversements, remplacements, suppressions qui laissent les autres médias intacts, rendus gardés, collections une page à la fois |
| `FilesystemStorage`, `FlysystemStorage` | Des clés qui restent dans le répertoire ou le système de fichiers ; un fichier remplacé en entier, un lien symbolique effacé sans ce vers quoi il pointe, un fichier ou une clé qui ne peut être écrit ou effacé ; les échecs de Flysystem |
| `GdImageProcessor`, `BinaryEncoder` | Le point focal dans le cadre, la transparence, chaque type de fichier, les transformations en chaîne ; les arguments des encodeurs, le répertoire privé et le nettoyage, par un binaire de remplacement, et `cwebp` et `avifenc` eux-mêmes quand ils sont installés |
| `MediaController`, `MediaExtension` | URL signées et vérifiées, largeurs plus étroites, expiration, `404`, en-têtes de cache, l'`ETag` et son `304` sans lecture du fichier |
| La corbeille | Un média mis dans la corbeille de `phil/trash-bundle` par le gestionnaire de sa documentation, derrière le `HttpCache` de Symfony : son original, ses formats, ses largeurs, son URL qui expire et sa version précédente, servis et gardés avant, tous en `404` aussitôt ; ses fichiers laissés pour une restauration |
| Attaques connues | Les avis de WordPress 7.1.5 et de Statamic rejoués : une signature déplacée sur un autre type, une autre largeur, un autre format, une autre version ou un autre média, une expiration changée, retirée, ajoutée ou écrite avec un signe ou un zéro ; des chemins qui nomment un enveloppeur de flux jamais ouverts ; des images SVG envoyées en `.SVG`, `.svg `, `.png`, ou avec des liens animés, des entités, un `use` d'une URL `data:`, des objets étrangers, des gestionnaires d'événement, des feuilles de style importées, purifiées, et celles qui ne sont pas reconnues comme SVG téléchargées dans un bac à sable ; des noms avec un chemin, des scripts et des pages jamais gardés sous leur extension ni montrés ; noms, descriptions et chaîne de requête échappés dans l'explorateur, le sélecteur et les pièces jointes ; un média d'une collection fermée ni montré ni pris par le champ de sélection |
| `MediaId`, `MediaType`, `DoctrineMediaReferences` | Identifiants refusés ; la colonne lue et écrite ; chaque colonne trouvée, objets intégrables et superclasses mappées compris, comptée, vidée ; chaque comportement d'une suppression |
| `MediaFile` | Chaque violation et son code, les motifs, le média hors de toute collection, les valeurs refusées |
| `ResponsiveImages`, `Img`, `Picture` | Les tailles selon le point focal, le `srcset`, les solutions de repli, les médias qui ne peuvent pas être rendus ou qui n'existent plus |
| `MediaAdminController`, `ExplorerAccess`, `MediaPickerType` | Grille, liste, pages, sélecteur ; téléversements de plusieurs fichiers à la fois, trop gros, refusés ; collections, renommage, déplacement, suppression, un média utilisé ; formulaires venus d'un autre site, sans leur jeton CSRF ou avec un mauvais ; chaque liste et chaque changement refusés sans l'attribut, avec le sujet demandé ; les données et le widget du champ, son sélecteur sur le tableau de bord de la requête ; sur un tableau de bord, le `303` vers sa liste |
| `MediaAdmin` | Le lien du menu et sa collection, les routes du bundle ou du tableau de bord de la requête |
| `MediaField`, `MediaFieldConfigurator` | Les options du champ, le média trouvé à partir de chaque genre de valeur, la collection, le gabarit avec et sans média |
| Le profileur | La trace de chaque opération, les succès de cache, le panneau rendu sur une mise en page de profileur de remplacement |
| `PhilMediaBundle` | Les services, les valeurs par défaut, les réglages refusés, l'étiquette des routes d'administration d'EasyAdmin seulement avec EasyAdminBundle, le mode débogage, les réglages ajoutés en tête pour Doctrine, Twig et AssetMapper |
| `VipsImageProcessor`, `ImageProcessors` | Les commandes données à libvips pour chaque étape, l'alpha et le JPEG, la qualité et les métadonnées, ce qui ne l'atteint jamais, les échecs et le nettoyage, par des doublures de `vips` et `vipsheader` ; libvips lui-même quand il est installé |
| Les aperçus | Un par version, calculé une fois, aucun sans format, pour un fichier qui n'est pas une image matricielle, qui ne peut pas être rendu ou dont l'aperçu est trop grand ; l'aperçu et sa position confiés aux composants, jamais un `style` ; `phil:media:placeholders` sur plusieurs pages et collections, sa limite, son essai à blanc, ses échecs et ses refus |
| `priority` | `loading`, `decoding` et `fetchpriority`, ce qu'une valeur explicite garde ; le lien de préchargement d'un `Img`, de la première source d'un `Picture` et d'un fichier qui ne peut pas être rendu, à côté des liens déjà là, rien sans requête ou sans fournisseur qui évolue |
| `SanitizingSvgPurifier`, `SvgMinifier`, les téléversements SVG | Ce qui est retiré, le texte gardé, chaque cas d'arrondi, les refus ; une image SVG servie purifiée en `image/svg+xml`, une image gardée sans purification purifiée à son premier service, puis relue, de nouveau pour une nouvelle version, une image refusée en `404`, un flux d'octets sans purificateur ; chaque image gardée relue par `Dom\HTMLDocument`, l'analyseur HTML5 de PHP, dans un `div` et après un paragraphe, sans script, sans élément HTML, sans gestionnaire d'événement et sans adresse `javascript:`, quoi que le minificateur ait réécrit |
| La politique « contenu d'usager » | Les en-têtes de l'original et d'un format, ce qui est affiché sous la politique par défaut et sous une politique propre |
| `getMany()` | L'ordre demandé, les doublons et les identifiants inconnus, une requête par 500 |
| Comment un média a été fait | La divulgation de l'IA selon chaque sorte de type de source numérique, les types retirés, schema.org |
| L'orientation | Une même image gardée dans les huit orientations par `jpegtran`, `avifenc` et macOS, en fichiers JPEG, AVIF et HEIC, vue pareille par ImageMagick : rendue droite, entière, réduite et recadrée, chaque pixel d'une image PNG comparé ; sa taille notée, son original public qui ne garde que cette étiquette ; les fichiers coupés ou mal formés tenus pour droits ; les photos gardées avant corrigées une fois. Les commandes données à libvips sont vérifiées sur une doublure |
| `SourceTypeXmp`, `CreationDisclosureSourceType` | Le paquet et les adresses refusées ; chaque type de fichier rendu par GD et par `cwebp` et `avifenc` avec exactement la propriété et sans EXIF, décodé aux mêmes pixels ; EXIF avec une position GPS, XMP, IPTC, commentaires et blocs de texte retirés, le profil ICC gardé ; WebP simple rendu étendu avec son canevas et son alpha ; éléments et références AVIF, décalages déplacés ; fichiers que l'écrivain ne sait pas lire gardés tels quels ; rendus de médias déclarés et non déclarés, clés propres ; `heif-info` et `exiftool` quand ils sont installés |
| Noms stockés | `photo.php.jpg`, `x.html`, `x.phtml`, `x.svg`, `x.PHP`, `x.php.`, `.htaccess` et d'autres téléversés par la médiathèque et l'explorateur, puis remplacés : chacun stocké sous l'extension du type trouvé dans ses octets, `.bin` pour une page, un script ou un type inconnu, jamais sous une extension du nom envoyé ; la liste des extensions stockées |
| La purge | Une suppression qui échoue notée, le média supprimé quand même et les autres paquets sollicités, une qui réussit ne laissant rien, la suppression notée avant que l'enregistrement parte ; le premier échec lancé sans les suppressions ; les nouveaux essais après une heure, puis une heure après chaque échec, le moins récemment essayé d'abord, dans la limite ; un média toujours là qui garde ses fichiers ; une suppression notée de nouveau qui recommence ; `original-public` et ses variantes effacés de la version actuelle de chaque média sur plusieurs pages et collections, et rien d'autre ; un stockage qui ne nomme pas ses fichiers ; `fileNames()` des deux adaptateurs et du profileur ; `phil:media:purge`, sa limite et son code de sortie ; l'horaire, son défaut et son gestionnaire |
| `BinaryKeysListener` | Les clés en `utf8mb4_bin` dans le schéma généré pour MySQL et MariaDB, la collation par défaut sur SQLite, les options qu'un champ a déjà conservées |

La suite `tests/Integration` exécute `BinaryKeysListener` sur un vrai MySQL 8.4 et un vrai PostgreSQL 17 : quatre clés de
collection qui ne diffèrent que par la casse ou l'accent sont quatre collections, chacune trouvée par sa seule clé, et
sur MySQL les clés sont en `utf8mb4_bin` et les tables de la version précédente y arrivent par le diff du schéma. Le
test de chaque serveur lit son URL dans `PHIL_TEST_MYSQL_URL` ou `PHIL_TEST_POSTGRESQL_URL` et est sauté sans elle :

```sh
PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4' \
PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17' \
vendor/bin/phpunit packages/media-bundle/tests/Integration
```

Une suite fonctionnelle démarre un noyau avec FrameworkBundle, DoctrineBundle sur SQLite, Twig et les composants Twig :
une image est téléversée, ses `media_url()` sont rendus par Twig et demandés par le noyau, les composants `Img` et
`Picture` sont rendus, et l'explorateur est listé, utilisé pour renommer (refusé sans jeton, accepté avec un jeton et
son témoin, que la réponse efface) et ouvert comme sélecteur. Dans son environnement `user_content`, le noyau ajoute
`phil/browser-security-bundle` et les aperçus : les fichiers reviennent sous la politique « contenu d'usager », un SVG
purifié et servi en `image/svg+xml`, les composants avec leur aperçu pour le contrôleur `placeholder` et les contrôleurs
propres à l'image gardés ; le test est sauté sans le bundle. Les composants avec `priority` sont rendus aussi.

Un second noyau est un back-office EasyAdmin, avec SecurityBundle, les extras de Twig et un tableau de bord sous
`/admin`, et sans les routes propres de l'explorateur : les routes de l'explorateur greffées sur le tableau de bord, les
liens du menu, une collection créée, un fichier téléversé, renommé et supprimé, chaque lien, formulaire et `303` sur
les routes du tableau de bord, la page dans le bloc principal d'EasyAdmin, le sélecteur d'un formulaire du tableau de
bord qui ouvre l'explorateur de ce tableau de bord, et le rôle et l'origine toujours demandés.

La cible de fuzzing `tests/Fuzz/svg-purifier.php` nourrit le purificateur SVG de ce que personne n'a écrit : elle rend
un élément SVG qui revient identique quand il est purifié de nouveau, ou lance `InvalidMedia`, et rien d'autre.

`tests/js` lance les modules purs des contrôleurs sous l'exécuteur de tests de Node : les tailles de fichiers, le jeton
CSRF soumis en double, l'aperçu et la position qu'accepte le contrôleur `placeholder`, et ce que montre le sélecteur
quand sa liste ne peut pas être lue. Les trois contrôleurs de
l'explorateur sont vérifiés à la main dans un navigateur : basculer la vue la garde après un rechargement ; déposer
trois fichiers montre trois barres de progression, puis la liste qui les contient ; un fichier qui dépasse
`max_upload_bytes` est refusé avant d'être envoyé ; le sélecteur s'ouvre dans une boîte de dialogue, y suit un lien de
collection et remplit le champ. La façon dont le contrôleur `placeholder` peint et retire l'aperçu dans un navigateur
n'a aucun test automatisé.

```sh
vendor/bin/phpunit packages/media-bundle/tests
node --import ./tests/js/register.mjs --test 'tests/js/*.test.mjs'     # from packages/media-bundle
```

## Bancs d'essai

Les bancs d'essai de `tests/Benchmark` mesurent les chemins critiques à plusieurs tailles. Depuis la racine du
monodépôt :

```sh
composer bench -- packages/media-bundle/tests/Benchmark
```

`BatchReadBench` compare un `get()` par média à un seul `getMany()` pour 12, 48 et 200 médias ; `VipsRenderBench`
compare GD et libvips sur une vignette d'une photo de 1920 × 1080 et de 6000 × 4000, et ne mesure rien pour libvips
quand il n'est pas installé ; `OriginalStreamBench` compare le pic de mémoire de `original()`, de `copyOriginalTo()` et
de `readOriginal()` sur un fichier de 16 et de 128 MiB.
