<!-- phil-dev source-sha256=e59b474b95d349221c23545a6a6b7ea5cc957a0ca18a0af7878af9bc4cfa9ccd -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/media-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.9.0-alpha.

### Ajouté

- `phil_media.read_only` nomme le stockage d'un autre site dont les originaux sont lus, jamais écrits ni effacés, pour
  un site d'essai qui tourne sur une copie de la base publique : avec un stockage partagé, y supprimer un média effaçait
  l'original public.
- `MediaLibrary::replace()` retourne ce qui a été déclaré du fichier précédent et tient toujours — titre, texte de
  remplacement, crédit, licence, mention d'IA —, à relire : il le gardait sans rien dire. `Media::declared()` donne la
  même `list<DeclaredField>` à tout moment.

### Modifié

- `DerivedFilesDeletionRepository` gagne `left()`, à ajouter à une implémentation à vous.
- La clé d'une image rendue porte l'empreinte de son format : un code qui lit lui-même `formats/` doit suivre.
- Les dépendances de développement prennent `phil/browser-security-bundle` 0.3.5, qui fait jouer les fichiers M4A, FLAC
  et AAC.

### Corrigé

- Changer la taille, les transformations ou la qualité d'un format refait ses images : celles déjà rendues restaient
  pour toujours. Leur adresse change aussi, avec une marque à la fin, comme quand le point focal bouge ; les adresses
  déjà données marchent encore. Chaque image est rendue une fois de plus après la mise à jour, à sa première demande.
- `phil:media:purge` compte chaque suppression encore à faire, avec la date de la plus ancienne, et répond `1` tant
  qu'il y en a une : avec `--limit`, ou dans l'heure qui suit un échec, elle n'en annonçait aucune et finissait en
  succès. Elle ne dit plus `[OK]` après un échec.
- Les fichiers audio et vidéo se lisent dans la page : sans phil/browser-security-bundle, ils partaient tous en pièce
  jointe, et avec lui, les WAV, M4A et FLAC aussi, sous les noms que PHP donne à leurs types. Un navigateur qui a déjà
  gardé une telle réponse peut la garder un an ; `MediaLibrary::replace()` avec le même fichier donne de nouvelles
  adresses.
- Un fichier qui n'est pas une image est servi en flux, et par morceaux quand le navigateur le demande (`Range`,
  `206`) : le fichier entier était gardé en mémoire à chaque demande, et avancer dans une piste ou une vidéo échouait
  dans Safari. Le `HttpCache` de Symfony ne garde plus ces fichiers ; un CDN, oui. Un écouteur qui lit `getContent()` de
  ces réponses reçoit `false`.
- Un stockage en panne répond `503` avec `Retry-After`, gardé par aucun cache, au lieu du `404` d'un fichier absent. Les
  stockages lancent `MediaStorageFailed`, une `InvalidMedia`, et un fichier présent mais illisible est aussi une panne.
- Un fichier au long nom en caractères chinois ou japonais est gardé : chacun peut devenir plusieurs lettres
  en ASCII, si bien que le nom sur le disque dépassait ce qu'un disque et la colonne acceptent. Il est coupé à
  200 caractères ; le nom montré et téléchargé reste entier.
- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.8.1-alpha - 2026-12-29

### Corrigé

- Les réponses de l'explorateur qui sont, selon `Accept`, en JSON ou en page, ou en JSON ou par une redirection, portent
  `Vary: Accept`, pour qu'un cache garde les deux formes à part.
- Le sélecteur affiche un message quand sa liste ne peut pas être lue. Il montrait la page d'erreur, ou la page de
  connexion d'une session terminée, comme si c'était la liste, et rien du tout quand le réseau échouait.

## 0.8.0-alpha - 2026-12-26

Lancez `bin/console phil:media:orientation` une fois après la mise à jour : elle corrige les photos gardées avant elle.

### Ajouté

- `phil:media:orientation` (`OrientationCommand`), `MediaLibrary::orientation()` et `MediaLibrary::straighten()` : les
  photos gardées couchées voient leur largeur, leur hauteur, leur aperçu minuscule et leur point focal corrigés, et leurs
  rendus supprimés, pour être rendus droits. La commande nomme les médias dont le point focal est à regarder ;
  `--dry-run` ne fait que compter les photos. `Domain\Media\Orientation`, `Media::turn()` et
  `Media::forgetPreview()` viennent avec elle.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Une photo est rendue droite : l'orientation qu'un téléphone écrit dans l'EXIF d'une image JPEG, PNG ou WebP, et dans
  les propriétés `irot` et `imir` d'une image AVIF, était ignorée par GD, et par libvips sauf pour l'AVIF. Une photo
  prise le téléphone debout était donc rendue couchée, comme ses recadrages et son point focal.
- La largeur et la hauteur notées au téléversement sont celles de l'image droite, pour les images HEIC et TIFF aussi :
  elles étaient échangées pour une photo tournée d'un quart de tour.
- L'original servi au public garde son orientation, seule étiquette EXIF réécrite : sans elle, un navigateur montrait
  couchée la photo épurée.
- L'`ETag` des fichiers servis change une fois, pour qu'un cache partagé laisse tomber les rendus couchés.

### Sécurité

- **Rupture.** `MediaLibrary` ne prend aucun fichier plus gros que `max_file_bytes`, par défaut `admin.max_upload_bytes`,
  32 Mio : seul l'explorateur avait une borne, et un fichier d'une autre source, comme un livre, une image importée ou un
  enregistrement, était lu en entier en mémoire quelle que soit sa taille. Relevez `max_file_bytes` pour de plus longs
  enregistrements. Un fichier qui grossit pendant sa lecture est refusé aussi. Sans le bundle, le dernier argument de
  `MediaLibrary`, `maxBytes`, est nul : aucune borne.
- `DoctrineMediaReferences::detach()` refuse une référence qui n'est pas une colonne d'un média, avant toute requête : ses
  noms vont tels quels dans la requête. La librairie ne lui donne que ceux qu'a trouvés `of()`.

## 0.7.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/svg-sanitizer` 0.2, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Un test tient l'explorateur à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne. Les
  dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Corrigé

- Le délai avant de réessayer les fichiers dérivés d'un média supprimé dure le temps prévu autour d'un changement
  d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.7.0-alpha - 2026-12-18

Sa migration crée la table `phil_media_derived_deletion`.

### Ajouté

- `Application\MediaPurge` et la commande `phil:media:purge` : les fichiers dérivés de médias supprimés restés en
  arrière sont supprimés de nouveau, et les copies de l'original gardées pour le public avant 0.7, `original-public` et
  `original-public-<hash>`, sont effacées de la version actuelle de chaque média ; rien d'autre n'est effacé. Avec
  Symfony Scheduler et Messenger installés, l'horaire `phil_media` envoie `PurgeMedia` une fois par jour à 3 h 30 UTC
  (`purge.schedule` : `enabled`, `every`, `time`). `symfony/messenger` et `symfony/scheduler` sont suggérés.
- `Domain\Model\DerivedFilesDeletion`, le port `Domain\Repository\DerivedFilesDeletionRepository` et son adaptateur
  `DoctrineDerivedFilesDeletionRepository`, sur la table `phil_media_derived_deletion` : les suppressions de fichiers
  dérivés encore dues. `MediaLibrary` prend le port comme dernier argument, `derivedDeletions`.
- `Application\Contract\ListingMediaStorage`, implémenté par `FilesystemStorage`, `FlysystemStorage` et
  `TraceableMediaStorage` : les noms des fichiers d'un dossier. Un stockage propre à l'application peut l'implémenter ;
  sans lui, la purge n'efface aucun original public périmé.

- `MediaLibrary::renderingFormat()` : le format que suit un rendu, sa largeur, son type de fichier et son média
  vérifiés avant toute lecture, comme `rendered()` les vérifie.
- `Application\Contract\DerivedFiles` : les fichiers qu'un autre paquet tire d'un média et conserve lui-même.
  `MediaLibrary::delete()` les supprime par chaque service étiqueté `phil_media.derived_files`, autoconfiguré depuis
  l'interface, après l'enregistrement du média ; `MediaLibrary` les prend comme argument `derivedFiles`.
- `Application\Contract\DeclaredDataMining` (question 39) : si la fouille de textes et de données d'un média est
  réservée, comme l'adresse d'un terme PLUS et ses autres contraintes. Avec un service derrière, dont l'application
  fait un alias, le paquet XMP de chaque rendu et de l'original public porte `plus:DataMining`, et
  `plus:OtherConstraints` quand elles sont données, à côté de `Iptc4xmpExt:DigitalSourceType` ; un média qui réserve
  seulement sa fouille porte la réserve seule. `MediaLibrary` le prend comme dernier argument, `dataMining`.
- `SourceTypeXmp::packet()` prend un terme de fouille de données et ses contraintes après le type de source, qui peut
  être `null` ; `SourceTypeXmp::embed()` écrit un paquet dans une image.
- `ImageFormat::steps()` : les étapes qui redessinent une image d'une taille, chacune avec l'image dont elle part,
  refusées par `InvalidMedia` quand l'une dessinerait plus de pixels qu'une limite.

### Modifié

- Les dépendances de développement prennent `phil/resource` 0.1, pour les tests des gestionnaires qui mettent les médias
  à la corbeille.

### Sécurité

- Un média supprimé, remplacé ou mis dans la corbeille de `phil/trash-bundle` est coupé aussitôt de toutes ses URL,
  derrière un cache partagé aussi : chaque réponse porte `s-maxage=0` et un `ETag` de son chemin, de son point focal et du type de source
  déclaré, si bien qu'un CDN ou
  le `HttpCache` de Symfony redemande chaque fois, et reçoit un `304` sans que le fichier soit lu, ou un `404` une fois
  le média parti. Avant, le `public, max-age=31536000, immutable` d'une réponse laissait un cache partagé servir
  l'original, chaque format et chaque largeur, les URL qui expirent et les versions précédentes un an après le départ
  du média. Un navigateur garde sa copie un an, comme avant.
- L'expiration d'une URL signée n'est lue que telle que le signataire l'écrit, des chiffres sans signe ni zéro de
  tête : `+17` et `017` répondaient comme `17`, d'autres URL, et d'autres clés de cache, de la même signature (Statamic
  `GHSA-mxf6-2mcv-p5f2`, une signature de Glide qui ne couvrait pas ce qu'elle servait). Une expiration qui n'est pas
  un nombre répond `404` au lieu de `400`.
- `MediaLibrary::upload()` et `replace()` refusent un chemin qui nomme un enveloppeur de flux (`http://`, `ftp://`,
  `phar://`, `data:`, tout enveloppeur enregistré) avant que l'enveloppeur soit interrogé : un chemin donné par un
  appelant depuis une requête faisait interroger et lire par la médiathèque une URL du réseau du serveur (Statamic
  `GHSA-cwpp-325q-2cvp`, `GHSA-v5c4-wcpj-x73m`, `GHSA-pf9c-ch8r-2958`, `GHSA-j2q4-vcj5-v3h3`, la SSRF de Glide).
- `MediaPickerType` interroge l'accès de l'explorateur sur le média choisi : un identifiant écrit à la main dans le
  champ caché enregistrait un média d'une collection fermée à l'utilisateur, et le widget montrait son nom et une URL
  signée de sa vignette (Statamic `GHSA-2497-6pwj-pwg7` et `GHSA-gwmx-9gcj-332h`). Un tel identifiant est maintenant
  un échec de transformation, `This is not a medium.`, et un tel média n'est pas montré ; le média que
  l'enregistrement tenait déjà est gardé et montré. Le bundle branche `ExplorerAccess` sur le type ; sans la sécurité
  de Symfony, le champ ne prend que le média qu'il tenait.
- Les attaques des avis de WordPress 7.1.5 (2026-11-11) et de Statamic contre une médiathèque sont rejouées par les
  tests : noms et descriptions de médias et chaîne de requête de l'explorateur écrits comme du balisage, images SVG
  en `.SVG`, en `.svg `, sous une autre extension ou avec des constructions qui ont échappé à d'autres purificateurs,
  noms avec un chemin, scripts et pages téléversés, téléversement sous le nom d'un autre média.
- Un format dont les étapes dessineraient un canevas plus grand que `max_pixels` est refusé avant que l'image soit
  décodée, par `GdImageProcessor` comme par `VipsImageProcessor` : avant, seule l'image elle-même était bornée, et un
  mince filet d'image élargi avec `upscale` (1 × 5000 pixels élargis à 8000, soit 8000 × 40 000 000 pixels) ou posé
  sur un grand canevas `expand` faisait allouer des gigaoctets au traitement. Son adresse répond `404`, comme pour une
  image trop grande.
- L'original servi au public retire les segments de métadonnées d'une image JPEG où qu'ils soient, entre ses balayages
  aussi : avant, l'épurateur recopiait tel quel tout ce qui suivait le premier balayage, et un `APP1` (EXIF, XMP), un
  `APP13` (IPTC) ou un commentaire placé après lui parvenait à quiconque détenait une adresse signée. Les octets codés
  par entropie sont suivis jusqu'au marqueur suivant, octets de bourrage et marqueurs de reprise gardés. Ce qu'une
  version antérieure gardait pour le public, sous la clé `original-public`, est supprimé la première fois que
  l'original est demandé, jamais servi ; le fichier épuré est gardé sous `original-stripped`.
- L'explorateur de fichiers ne nomme que les collections ouvertes à l'utilisateur, dans son menu et dans les
  destinations d'un déplacement, et les médias hors de toute collection seulement quand la racine l'est : avant, un
  utilisateur admis dans une collection voyait le nom et la clé de toutes les autres, celles qu'un *voter* lui refusait
  comprises.
- La réponse à une adresse signée qui expire porte `must-revalidate` à côté de son `max-age` : avant, un cache pouvait
  la servir périmée après l'expiration, sur une erreur de l'origine par exemple (le `stale-if-error` du `HttpCache` de
  Symfony), à quiconque détenait encore l'adresse expirée.
- Supprimer un média supprime ce que d'autres paquets en ont tiré, par `DerivedFiles` : les versions et la forme
  d'onde que `phil/audio-bundle` conserve sous `audio/` restaient dans le stockage après la suppression de leur média.
  La suppression est notée avant que l'enregistrement parte et retirée une fois faite ; un paquet qui échoue est signalé
  au journal, les autres sont sollicités quand même, et la purge réessaie une heure plus tard : un échec, ou un
  processus arrêté entre l'enregistrement et les fichiers dérivés, ne laisse aucun orphelin pour de bon. Une
  `MediaLibrary` sans `derivedDeletions` lance le premier échec une fois chaque paquet sollicité.
- Les copies de l'original qu'une version antérieure gardait pour le public, `original-public`, sont effacées par la
  purge de chaque média, sous tout type de source pour lequel elles ont été gardées : avant, seule celle du type de
  source actuel était supprimée, et seulement à la prochaine demande de l'original.
- Refuse `symfony/form` et `symfony/validator` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/validator` `CVE-2026-151738` (élevé).
- Un tableau CSV, des sous-titres SubRip, un module WebAssembly et une vidéo QuickTime sont toujours téléchargés, en
  `application/octet-stream` avec `Content-Disposition: attachment`, que leur nom finisse par `.csv`, `.srt`, `.wasm`
  ou `.mov` ou que leurs octets soient de type `text/csv`, `application/x-subrip`, `text/x-subrip`, `application/wasm`
  ou `video/quicktime` : avant, un fichier CSV ou des sous-titres lus comme `text/plain` s'affichaient dans le
  navigateur sous la politique de `phil/browser-security-bundle`, tout comme une image renommée avec l'une de ces
  extensions.
- Le type d'un fichier téléversé est trouvé par `FileinfoMimeTypeGuesser` de `symfony/mime`, désormais requis, au
  lieu d'un appel direct à `ext-fileinfo` ; un chemin qui est un dossier ou un fichier illisible est refusé par
  `InvalidMedia`, comme l'était un fichier absent.

## 0.6.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core` et
  `symfony/serializer` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/serializer` `CVE-2026-149609` (élevé),
  `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.

## 0.6.0-alpha - 2026-12-15

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant la 5.11.2 quand il est installé : la version de sécurité du 2026-12-15
  corrige les avis sur les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui
  passent outre `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui
  lisent des champs restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22
  avis du 2026-12-15, tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ;
  `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`,
  `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`,
  `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`,
  `GHSA-wp2c-2c4w-fhmv` et `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et
  `GHSA-84qg-g3px-fp77` (faibles).
- Un original est stocké sous l'extension du type trouvé dans ses octets, jamais sous celle du nom sous lequel il a été
  envoyé : `photo.php.jpg` est stocké `photo.jpg` quand c'est un JPEG et `photo.bin` quand c'est un script, et
  `x.html`, `x.phtml`, `x.svg`, `x.PHP` ou `x.php.` ne gardent jamais leur extension. Le nom est gardé jusqu'à son
  premier point, sans les autres. Un type absent de `FileInfo::STORED_EXTENSIONS` — une page, un script, un document SVG
  ou XML, tout type inconnu — est stocké en `.bin`. Un stockage servi par un serveur web, un compartiment public ou un
  répertoire mal configuré, ne garde plus de fichier qu'il exécuterait ou qu'un navigateur ouvrirait comme une page. Le
  nom montré dans l'explorateur et donné au navigateur reste celui envoyé ; les fichiers déjà stockés gardent leur clé.
- Un nom de fichier est refusé avec `InvalidMedia` quand il contient un caractère de contrôle ou de format — un octet
  nul qui le coupe, un saut de ligne qui forge une ligne de journal, une espace de largeur nulle, une marque
  bidirectionnelle comme U+202E qui affiche `invoice`, U+202E, `fdp.exe` comme `invoiceexe.pdf` — ou quand il commence
  par `=`, `+`, `-` ou `@`, qu'un tableur exécute comme une formule une fois le nom listé dans un export (OWASP,
  injection CSV). Il est gardé sous sa forme Unicode composée (NFC). Les règles valent pour un téléversement, un
  remplacement et un renommage ; un nom enregistré avant elles est relu tel quel, par `FileInfo::recorded()`.
- Le fichier est servi sous le nom sous lequel il a été envoyé, dans `filename*`, avec son slug ASCII dans `filename`,
  tels que les écrit `HeaderUtils::makeDisposition()`, au lieu d'un nom construit à la main et protégé par
  `addcslashes()`.

### Ajouté

- `NamedMediaStorage`, facultatif, étend `MediaStorage` : un stockage à qui l'on donne le nom sous lequel chaque
  original a été envoyé, que sa clé ne porte plus ; `MediaLibrary::upload()` et `replace()` écrivent un original par
  `writeOriginal()` quand le stockage l'implémente.
- `FileInfo::recorded()`, un fichier relu tel qu'il a été enregistré, sous les règles de son nom d'alors.
- L'explorateur de fichiers greffé sur chaque tableau de bord d'un back-office EasyAdmin quand EasyAdminBundle est
  enregistré : `MediaAdminController` porte `#[AdminRoute]`, et le bundle ne lui ajoute l'étiquette
  `ea.admin_route_controller` qu'alors. La liste, les pièces jointes d'un PDF et chaque formulaire répondent sous des
  routes nommées d'après celle du tableau de bord (`admin_media_index` sous le tableau de bord `admin`), dans
  `@PhilMedia/easyadmin/layout.html.twig`, la page de contenu d'EasyAdmin dont la page est le bloc principal ; leurs
  liens, formulaires et redirections restent sur le même tableau de bord. L'attribut d'accès, la vérification de
  l'origine et le jeton CSRF sans état sont demandés comme sur les routes propres de l'explorateur, qui restent telles
  quelles, sans EasyAdmin.
- `MediaAdmin::dashboardRoute()`, `MediaAdmin::routes()`, `MediaAdmin::ROUTES` et `MediaAdmin::LAYOUT` ; les
  constantes de chaque route de l'explorateur sur `MediaAdminController`, et `MediaAdminController::ID`, l'exigence de
  l'identifiant d'un média, partagée avec `config/admin_routes.php`.

### Modifié

- Le nom sûr d'un fichier est le slug ASCII de chaque partie entre ses points, par l'`AsciiSlugger` de Symfony :
  `été.jpg` donne `ete.jpg` et `Été 2026 (final).PNG` donne `Ete-2026-final.PNG`, là où une lettre hors ASCII devenait
  un tiret (`-t-2026-final-.PNG`). La clé d'un nouvel original garde les lettres de son nom ; les fichiers déjà stockés
  gardent la leur.
- `FileInfo::STORED_EXTENSIONS` contient d'autres types courants qui n'exécutent rien : PowerPoint 97, les dessins
  OpenDocument, RTF, EPUB, iCalendar, d'autres types audio (WAV, FLAC, AAC, M4A, WebM, AIFF, MIDI) et vidéo (M4V, AVI,
  Matroska, MPEG, Ogg, 3GP), et les archives gzip, tar, bzip2, xz, Zstandard, 7-Zip et RAR. Une archive Java, un
  document à macros, une page, un script, un document SVG ou XML restent en `.bin`.
- Exige `symfony/string` et `symfony/translation-contracts`, dont son `AsciiSlugger` a besoin.
- `MediaAdmin::menuItem()` mène à l'explorateur du tableau de bord qui rend le menu, par `MenuItem::linkTo()` sur
  l'action `index`, la collection en paramètre de requête ; il rend un `ControllerMenuItem` au lieu d'un
  `RouteMenuItem`. Un menu qui mène encore à `phil_media_admin` par `MenuItem::linkToRoute()` ouvre toujours sa
  collection.
- Les gabarits de l'explorateur mènent à ses pages par la variable `routes`, les routes du tableau de bord de la
  requête ou celles du bundle ; une surcharge de l'application s'en sert aussi.
- `phil_media.admin.layout` n'est plus que la mise en page hors d'un tableau de bord.
- Sur une page d'un tableau de bord EasyAdmin, le sélecteur de `MediaPickerType`, et donc de `MediaField`, ouvre
  l'explorateur greffé sur ce tableau de bord au lieu de `phil_media_admin` : un CRUD avec un `MediaField` n'a plus
  besoin des routes propres de l'explorateur. `MediaPickerType` prend la pile de requêtes en troisième argument,
  facultatif.
- L'alias de la branche `main` est `0.6.x-dev`, la version mineure qu'ouvrent ces changements.

## 0.5.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-image`, `symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles
  les composants répondent ; les versions antérieures ne sont plus acceptées.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

### Ajouté

- Un journal PSR-3, le dernier argument de `MediaLibrary`, le service `logger` dans le bundle : une copie ratée de
  `copyOriginalTo()` qui ne peut être supprimée non plus devient un avertissement avec le média et le chemin, et c'est
  toujours l'échec de la copie qui est levé. `psr/log` passe des dépendances de développement aux dépendances.

### Modifié

- L'alias de la branche `main` est `0.5.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets qui
  exigent la 0.5 s'installent à côté de la branche principale.

## 0.4.0-alpha - 2026-12-08

### Ajouté

- Le fournisseur `phil-media://default` de `symfony/ux-image` 3.8, expérimental, câblé quand le paquet est installé :
  `ux_picture()`, `ux_image()`, `ux_image_url()` et les composants `<twig:ux:image>` et `<twig:ux:picture>` rendent les
  formats de la bibliothèque à leurs URL signées, qui expirent avec `url_ttl`. Une largeur demandée est ramenée à la
  plus étroite largeur déclarée qui l'égale ou la dépasse, ou au format lui-même, jamais à une taille que choisit la
  page ; le format seul décide de la hauteur, du recadrage et de la qualité ; WebP, AVIF, JPEG et PNG ont chacun leur
  URL. Une source qui n'est pas une de `media_source()`, ou un format qui n'est pas déclaré, lève
  l'`InvalidArgumentException` de Symfony UX Image.
- `media_source(media, format)` dans Twig : `{id}/{version}/{format}`, la source d'une image matricielle pour
  Symfony UX Image.
- `MediaExtension::signed()` : l'URL signée d'une version d'un média connu par son identifiant, comme la donne
  `media_url()`.
- `MediaLibrary::publicOriginal()` : le fichier de la version courante tel qu'il est servi au public, une image
  dépouillée de ses métadonnées, gardé à côté des formats de sa version. Voir [L'original servi au public](doc/fr/library.md#loriginal-servi-au-public).
- `MediaLibrary::pdfAttachments()` et `PdfAttachments` : les fichiers qu'un document PDF porte en lui, les doublons
  d'un nom marqués, et si la liste est complète ; la route `phil_media_admin_attachments`, `GET /{id}/attachments`, les
  liste dans l'explorateur de fichiers, avec un lien depuis chaque PDF, comme page ou comme JSON. Voir
  [Les pièces jointes d'un PDF](doc/fr/admin.md#les-pièces-jointes-dun-pdf).

### Modifié

- Les dépendances de développement comprennent `symfony/ux-image` 3.8 et `twig/html-extra` 3.31.1 ;
  `symfony/ux-image` est suggéré.
- `FilesystemStorage` écrit et efface par `symfony/filesystem`, désormais exigé : un fichier est écrit dans un fichier
  temporaire puis renommé, si bien qu'un lecteur voit l'ancien fichier ou le nouveau et jamais la moitié de l'un, et un
  fichier qui ne peut être écrit, ou un préfixe qui ne peut être effacé, est une `InvalidMedia` portant l'`IOException`
  de Symfony. Les répertoires de travail de `BinaryEncoder` et de `VipsImageProcessor` sont retirés de la même façon,
  tout comme le fichier d'un `MediaLibrary::copyOriginalTo()` raté.

### Sécurité

- `/{id}/{version}/original` servait le fichier tel qu'il avait été téléversé, EXIF avec sa position GPS et sa
  vignette IFD1, XMP et IPTC compris. Il sert une image qui en est dépouillée sans la décoder de nouveau — JPEG, PNG,
  WebP, AVIF et GIF —, son type de source numérique déclaré étant la seule métadonnée qu'elle garde ; une image que le
  dépouilleur ne peut suivre est convertie en entier par le format `original`, et une image GIF qu'il ne peut suivre
  répond `404`.
- Un document PDF pouvait être publié sans que personne voie les fichiers qu'il porte : l'explorateur de fichiers les
  liste, un nom porté deux fois compris, et dit quand un document chiffré ou indécodable ne peut être lu en entier.
- `FilesystemStorage::deletePrefix()` sur un lien symbolique vers un répertoire effaçait les fichiers du répertoire vers
  lequel il pointe, puis échouait sur le lien : il ne retire que le lien.

## 0.3.0-alpha - 2026-12-01

### Ajouté

- Une propriété typée `MediaId` est associée à `phil_media`, pour que son `#[ORM\Column]` ne nomme aucun type : le
  bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné après celui de
  l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde.

### Modifié

- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.

### Corrigé

- L'explorateur et le sélecteur des médias lisent `?page=` dans `PageQuery` avec `#[MapQueryString]` et
  `skip_invalid_attributes` : une valeur qui n'est pas un nombre entier (`?page=abc`, `?page[]=2`) montre la première
  page au lieu de répondre 400, une page sous 1 la première, et une page au-delà de 100 000 la 100 000e, pour que le
  décalage de la requête reste borné.

## 0.2.2-alpha - 2026-11-25

### Ajouté

- Un test différentiel HTML5 du purificateur SVG : chaque image gardée, assainie puis réduite, est analysée de nouveau
  par `Dom\HTMLDocument` dans un `div` et après un paragraphe, et ne contient aucun script, aucun élément HTML, aucun
  gestionnaire d'événement et aucune adresse `javascript:`.

### Modifié

- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Les dépendances de développement comprennent `ergebnis/phpunit-slow-test-detector`, dont un test de l'écrivain AVIF
  porte l'attribut `MaximumDuration`, pour que la vérification des dépendances passe une fois le paquet installé seul.
- Les dépendances de développement prennent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme le lien de menu de l'explorateur, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Corrigé

- `MediaAdmin::menuItem()` nommé avec une collection ouvre l'explorateur sur cette collection : la liste lit la
  `collection` des `routeParams` que transmet EasyAdmin quand la chaîne de requête n'en nomme aucune, puisque EasyAdmin
  ne la remet ni comme paramètre de requête ni, depuis 5.10.4, comme argument.

### Sécurité

- Entre en conflit avec `easycorp/easyadmin-bundle` avant 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.2.1-alpha - 2026-11-24

### Ajouté

- Les rendus d'un média qui déclare comment il a été fait portent ce type de source numérique dans leur XMP,
  `Iptc4xmpExt:DigitalSourceType`, et aucune autre métadonnée, pour que le marquage des médias générés et retouchés
  survive au retrait d'EXIF, du GPS et du XMP de l'original : un segment `APP1` en JPEG, un bloc `iTXt` en PNG, un bloc
  `XMP` en WebP et un élément de métadonnées en AVIF, écrits par `Application\Xmp\SourceTypeXmp` après l'encodage, quel
  que soit le processeur. Un média qui ne déclare rien garde des rendus sans métadonnées.
- `Application\Contract\DeclaredSourceType`, le port des types déclarés, et son adaptateur
  `Infrastructure\CreationDisclosure\CreationDisclosureSourceType`, câblé quand `phil/creation-disclosure` est
  installé ; l'argument facultatif `$sourceTypes` de `MediaLibrary`. Un rendu marqué est gardé sous une clé à lui, si
  bien que déclarer un type rend les formats de nouveau.

### Modifié

- Les dépendances de développement acceptent `phil/browser-security-bundle` 0.2, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `league/flysystem` 3.36, `symfony/service-contracts` 3.8) et de chaque dépendance de développement
  (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, `easycorp/easyadmin-bundle` 5.10,
  …).

### Sécurité

- Les signatures des adresses des médias étaient le HMAC sous le secret lui-même, `%kernel.secret%` par défaut, avec
  lequel d'autres bundles calculaient leurs propres empreintes. `UrlSigner` dérive sa clé par HKDF-SHA256 sous
  `phil_media.url_signature` (`UrlSigner::USAGE`). Une adresse signée avant la mise à jour cesse de fonctionner :
  signez-la de nouveau.

## 0.2.0-alpha - 2026-11-18

Les clés des médias, des versions et des collections se comparent octet par octet sur MySQL et
MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `id`, `collection` et `storage_key` de `phil_media`, `id`, `media` et `storage_key` de
  `phil_media_version`, et `id` et `collection_key` de `phil_media_collection` prennent le jeu de caractères `utf8mb4`
  et la collation `utf8mb4_bin` dans le schéma que génère l'ORM, par `Infrastructure\Doctrine\BinaryKeysListener`.
  PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, la collection `Press` était trouvée pour
  `press`.

## 0.1.1-alpha - 2026-11-15

### Ajouté

- `MediaLibrary::readOriginal()`, le fichier de la version courante comme flux lisible que l'appelant ferme, et
  `MediaLibrary::copyOriginalTo()`, qui le copie vers un chemin local par morceaux de taille bornée, refuse un chemin
  avec un enveloppeur de flux et retire une copie qui échoue : un gros fichier, une vidéo, n'est jamais tenu en entier
  en mémoire.
- `StreamingMediaStorage`, une interface facultative à côté de `MediaStorage` dont `readStream()` lit un fichier comme
  flux, implémentée par `FilesystemStorage`, `FlysystemStorage` et `TraceableMediaStorage` ; un stockage qui
  n'implémente que `MediaStorage` est lu en entier, puis remis comme flux. Le panneau du profileur liste chaque flux
  avec la taille qu'il rapporte.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Media`, `MediaVersion`, `MediaCollection`, `FileInfo`, `MediaId`, `AiDisclosure`, `MediaException`, `InvalidMedia`,
  qui porte l'échec sous-jacent, et `MediaInUse` ; `Media::rename()` renomme le fichier courant.
- `Media::disclose()` et `Media::digitalSourceType()` : comment un média a été fait, comme type de source numérique
  IPTC de `phil/creation-disclosure`, dont découle sa divulgation d'IA ; `Media::preview()` et `Media::placeholder()`,
  le minuscule aperçu de la version courante, vidé par une nouvelle version ; les colonnes `digital_source_type` et
  `placeholder`.
- `MediaLibrary`, `ImageFormat`, `RenderBox`, `UrlSigner`, `MediaStorage`, `ImageProcessor` et `MediaRepository`, avec
  `collections()` et `getMany()`, plusieurs médias en une requête, 500 identifiants au plus par requête ;
  `MediaLibrary` reçoit une `ClockInterface` obligatoire, `MediaLibrary::replace()` efface les rendus de la version
  précédente, `MediaLibrary::focus()` enregistre un nouveau point focal et efface les rendus autour du précédent, et
  `MediaLibrary::rendered()` rend un format, une de ses largeurs plus étroites, ou le fichier lui-même converti, à la
  première demande ; `MediaLibrary::placeholder()` calcule une fois le minuscule aperçu WebP de chaque version d'une
  image matricielle, au téléversement et au remplacement, quand un format d'aperçu est donné, et
  `MediaLibrary::hasPlaceholders()` dit si c'est le cas ; une image SVG est purifiée par `SvgPurifier` avant d'être
  gardée, quand on en donne un, et `MediaLibrary::purifiedSvg()` la purifie de nouveau la première fois qu'elle est
  servie, et garde le résultat à côté des formats de sa version.
- Les transformations `Thumbnail`, `Crop`, `Resize`, `Widen`, `Heighten` et `Expand` derrière `Transformer`, lues de
  leur configuration par `Transformers`, chacune portant le point focal par `Geometry` et `Step` ;
  `ImageFormat::transforming()`, `ImageFormat::original()`, `atWidth()` et `apply()`.
- `MediaReferences`, `MediaReference` et `DeleteBehaviour` : `MediaLibrary::delete()` refuse avec `MediaInUse`, vide ou
  laisse les enregistrements qui montrent le média, et `MediaLibrary::usages()` les liste.
- `MediaSchema` : le média comme `ImageObject` ou `MediaObject` schema.org, son type de source numérique déclaré, ou sa
  divulgation d'IA comme le type le plus proche.
- `FilesystemStorage` ; `FlysystemStorage`, sur n'importe quel système de fichiers Flysystem ; `GdImageProcessor`, qui
  refuse une image plus grande que `max_pixels` avant de la décoder et tire chaque rendu de l'original ;
  `BinaryEncoder`, qui confie WebP et AVIF à `cwebp` et `avifenc` ; `VipsImageProcessor`, qui rend avec libvips par
  `vips` et `vipsheader`, selon les mêmes étapes, seules les images matricielles sous la limite de pixels lui étant
  confiées, et `ImageProcessors`, qui choisit GD ou libvips ; `SanitizingSvgPurifier`, sur `phil/svg-sanitizer`, et
  `SvgMinifier`, qui retire les commentaires, `metadata` et les blancs et arrondit les coordonnées ;
  `DoctrineMediaRepository`.
- `MediaType`, le type de colonne Doctrine `phil_media`, et `DoctrineMediaReferences`, qui trouve les colonnes
  `phil_media` des entités associées et applique le comportement de suppression de chacune.
- `PhilMediaBundle`, alias d'extension `phil_media`, clés `storage_dir`, `filesystem`, `secret`, `url_ttl`,
  `max_pixels`, `formats` (une boîte, ou `transformers`, avec `quality` et `widths`), `original`, `encoders`,
  `processor`, `vips_binary`, `placeholder`, `svg`, `delete_behaviour` et `admin` (avec `attribute`, le rôle ou
  l'attribut de voteur qui ouvre l'explorateur) ; il câble le service `clock` du conteneur, déclare le format
  `admin_thumbnail`, et ajoute en tête le type de colonne, le thème de formulaire, le jeton CSRF de l'explorateur parmi
  les jetons sans état de FrameworkBundle et le chemin AssetMapper quand leurs composants sont installés ;
  `CsrfProtectionPass`, qui arrête le conteneur avec un message quand `framework.csrf_protection` est faux.
- `MediaFile` et `MediaFileValidator` : un média qui existe, dans les collections permises, des types de média
  permis.
- `MediaController` et ses routes, avec une `ClockInterface` obligatoire, qui ne montrent dans le navigateur que les
  types listés dans `MediaController::INLINE_TYPES`, envoient tout autre fichier comme pièce jointe
  `application/octet-stream`, interdisent la détection du type, mettent en bac à sable chaque réponse sauf un PDF,
  gardent une URL qui n'expire pas plus tard qu'elle ne dure, et servent les largeurs plus étroites d'un format à
  `{format}@{width}.{type}` ; une image SVG purifiée de nouveau la première fois qu'elle est servie, comme pièce jointe
  `image/svg+xml`, quand la bibliothèque a un purificateur SVG ; avec `phil/browser-security-bundle`, chaque réponse
  sous sa politique de contenu des utilisateurs, qui décide de ce qui est montré en ligne.
- `MediaExtension`, avec une `ClockInterface` obligatoire, `media_url()`, dont l'expiration est arrondie vers le haut
  à un pas pour que les pages partagent une URL, et `media_schema()`.
- `ResponsiveImages`, `ImageCandidates` et les composants Twig `PhilMedia:Img` et `PhilMedia:Picture` : largeur et
  hauteur, `loading="lazy"`, `decoding="async"`, un `srcset` sur les largeurs plus étroites du format, des sources AVIF
  et WebP et un repli PNG ou JPEG ; `priority`, qui charge tout de suite avec `fetchpriority="high"`, laisse le décodage
  au navigateur et, avec `symfony/web-link`, précharge l'image ou la première source ; et le minuscule aperçu du média
  avec son point focal dans des valeurs `data-` pour le contrôleur Stimulus `placeholder`, qui le peint par le CSSOM,
  sans attribut `style`, à moins que `placeholder` soit faux.
- `PlaceholdersCommand`, `phil:media:placeholders` : un minuscule aperçu pour chaque image matricielle gardée sans
  aperçu, collection par collection, une page à la fois, avec `--limit` et `--dry-run`.
- `MediaAdminController` et `config/admin_routes.php` : l'explorateur de fichiers, en grille ou en liste, une page à la
  fois, avec le téléversement de plusieurs fichiers, les collections, le renommage, le déplacement et la suppression ;
  la même liste comme sélecteur. `ExplorerAccess` : chaque liste et chaque changement accordés par la sécurité de
  l'application sur la collection ou le média, et un déplacement sur sa destination aussi,
  chaque formulaire vérifié pour l'origine de ce site et le jeton CSRF sans état de Symfony `phil_media_explorer`.
  `MediaPickerType` et son thème de formulaire. Les contrôleurs Stimulus `explorer`, `upload`, `picker` et
  `placeholder` dans `assets/`, associés pour AssetMapper, les deux premiers envoyant un nouveau jeton CSRF avec chaque
  formulaire ; les modules du jeton soumis en double et de l'aperçu, et leurs tests sous l'exécuteur de tests de Node.
- `MediaField` et `MediaFieldConfigurator` : un média dans un contrôleur CRUD EasyAdmin, le sélecteur dans son
  formulaire ; câblés seulement avec EasyAdmin. `MediaAdmin::menuItem()`, le lien d'un menu EasyAdmin vers
  l'explorateur de fichiers, et `MediaAdminController::INDEX_ROUTE`.
- `MediaDataCollector`, `MediaTrace`, `MediaReport`, `TraceableMediaStorage` et `TraceableImageProcessor` : le panneau
  des médias du profileur, en débogage.
- La cible de fuzzing du purificateur SVG ; les bancs d'essai `BatchReadBench` et `VipsRenderBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
