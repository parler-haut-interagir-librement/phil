<!-- phil-dev source-sha256=f0eadb7a7e0b5e2cf60cd562d924f409b70ee3ea1c651a1fbe3e9fc26c0ab3b0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/paged-media` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Modifié

- La documentation demande Gotenberg 9.13.0 au moins : avant, un document piégé pouvait faire appeler au serveur des
  adresses de son choix. Mettez votre serveur à jour.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- `Gotenberg\Result::saveTo()` ne remplace un fichier qu'une fois le résultat entier. Un transfert coupé laissait un PDF
  tronqué à la place de l'ancien fichier, et un disque plein le faisait sans erreur : l'ancien fichier reste maintenant
  tel quel, rien ne traîne à côté, et `ServiceUnavailable` ou `InvalidRequest` est levée.

## 0.2.1-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.0-alpha - 2026-12-16

`Result::saveTo()` remplace le fichier à son chemin par un nouveau, lisible par
son propriétaire seul.

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- `Result::saveTo()` crée le fichier lisible et modifiable par son propriétaire seul (mode 0600) sous un nom temporaire
  de son répertoire, puis le renomme à son chemin avant son premier octet : un fichier déjà à ce chemin est remplacé, un
  lien symbolique n'y est plus suivi. Avant, un nouveau fichier naissait avec le mode du masque (*umask*), souvent
  lisible par tous les comptes locaux, et un fichier du répertoire temporaire du système pouvait être lu par eux pendant
  que la réponse de Gotenberg y était écrite. Un fichier qui ne peut être créé ne laisse rien, ni dans son répertoire ni
  dans celui du système.
- Exige `symfony/mime` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/mime` `CVE-2026-149604` (élevé),
  `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608`.

## 0.1.3-alpha - 2026-12-08

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.
- Le client Gotenberg écrit ses requêtes `multipart/form-data` avec `symfony/mime`, désormais requis, au lieu de son
  propre encodeur : chaque champ porte maintenant `Content-Type: text/plain; charset=utf-8` et chaque partie
  `Content-Transfer-Encoding: 8bit`, que Gotenberg ignore, et la frontière est celle que tire Symfony Mime. Un fichier
  sur disque est toujours lu par morceaux pendant l'envoi de la requête, jamais en entier en mémoire.

## 0.1.2-alpha - 2026-12-01

### Modifié

- L'identifiant de trace de la requête d'un `GotenbergFailure` est `$traceId`, le nom du troisième paramètre de son
  constructeur et du dernier de `GotenbergFailure::fromStatus()` : `$trace` déclarait de nouveau le `$trace` privé
  d'`Exception`, qui garde la pile d'appels que `getTrace()` renvoie.

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-25

### Ajouté

- `VaultCertificateSource::TIMEOUT` et `MAX_DURATION`, et ses deux derniers arguments, facultatifs : le temps que
  l'appel au coffre peut prendre, 5 et 10 secondes par défaut.

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`symfony/http-client-contracts`
  3.8).

### Sécurité

- `VaultCertificateSource` interrogeait le coffre sans délai d'attente : un coffre injoignable retenait un *worker*
  jusqu'à `default_socket_timeout`, 60 secondes. L'appel attend un octet 5 secondes au plus et dure 10 secondes au plus
  par défaut.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `Document`, le moteur d'écriture PDF natif : des pages de toute taille, `text()`, `textRight()`, `line()`,
  `rectangle()`, `image()`, `wrap()`, des flux compressés, et un dictionnaire d'information tiré de `Metadata` ; les
  mêmes appels donnent les mêmes octets.
- Des champs de formulaire dans le moteur natif, placés par `Document::field()` : `TextField` (sur une ligne ou sur
  plusieurs, une longueur maximale), `CheckBox`, `RadioGroup` de `RadioButton` et `ChoiceField` (liste déroulante,
  modifiable ou non, ou liste), chacun obligatoire ou en lecture seule, avec une infobulle et ses couleurs ; chaque
  apparence dessinée quand le champ est placé, pour qu'aucun lecteur n'en génère ; `render(flattenForm: true)` les
  dessine dans leurs pages au lieu de les garder remplissables ; une police TrueType dans laquelle un champ écrit est
  intégrée entière tant que le formulaire est interactif, et `TrueTypeFont::characters()` liste ce qu'une police
  imprime ; en PDF/A-2u, les champs qui écrivent dans une police standard sont refusés.
- Des gabarits d'imprimés sous `Template`, dessinés à partir de données sur le moteur natif : `NameBadges` de
  `Badge`, `AddressLabels`, `ProductLabels`, `ShelfLabels`, `GiftCards`, `DownloadCards` (une carte par code),
  `Calendar` de `CalendarMonth` (un mois par page, les semaines à partir du premier jour demandé) et `LargePrint` de
  `LargePrintBlock` (18 points ou plus, les titres gardés avec leur texte, les numéros de page) ; `LabelSheet`, avec
  `letter30()`, `letter10()`, `letter6()`, `a4x21()`, `a4x8()`, `single()` et `of()`, et `TemplateFonts` ; un texte
  rapetissé pour tenir, puis coupé par des points de suspension.
- `PageSize` : `of()`, `ofMillimetres()`, `letter()`, `a4()`, `a5()`, `landscape()`.
- `Css\PageRule`, la règle `@page` d'un moteur de média paginé à partir d'un `PageSize`, d'une à quatre marges, d'un
  fond perdu d'un pouce au plus et de `PrinterMarks` (traits de coupe, croix ou les deux), en points ; la même règle
  donne le même texte.
- `Color` : `gray()`, `rgb()`, `hex()`, `black()`.
- PDF/A-2u : `Conformance::PdfA2u` donné à `Document` ajoute les métadonnées XMP, une intention de sortie sRGB
  construite par la bibliothèque et l'identifiant de fichier, et refuse les polices standard, un caractère qui manque à
  la police et les images CMJN.
- `StandardFont` : Helvetica et Helvetica Bold en Windows-1252, chacune avec ses propres largeurs.
- `TrueTypeFont` : la lecture des contours TrueType, la mesure, et l'intégration réduite aux glyphes utilisés avec
  leurs composantes composites, ou entière quand la licence de la police interdit le sous-ensemble ; une police dont la
  licence interdit l'intégration est refusée.
- `Image` : le JPEG gardé tel quel, CMJN et CMJN Adobe inversé compris ; le PNG gardé compressé, ou décodé en couleur
  et en alpha quand il est transparent, au plus `Image::MOST_TRANSPARENT_PIXELS` (36 millions) pixels, décompressé
  sans dépasser sa taille déclarée.
- `Gotenberg\Gotenberg`, un client de Gotenberg 9 sur Symfony HttpClient : `pipe()` exécute une liste d'étapes sur
  `/forms/pdf/pipe`, `run()` une étape sur sa propre route, `convert()` la conversion LibreOffice, puis les étapes ;
  `version()` ; l'authentification de base et un délai d'attente.
- `Files`, `InputFile` (à partir d'un chemin lu par morceaux, de la mémoire, d'un `Document` ; `path()` dit lequel) et
  `Download` : les envois, les archives ZIP et `downloadFrom` ; le même fichier nommé deux fois est envoyé une fois,
  deux fichiers du même nom sont refusés. L'adresse d'un téléchargement et celle d'une autorité d'horodatage sont des
  adresses publiques, lues par `phil/url` ; l'URL de Gotenberg et celle d'un *webhook* sont des adresses de service du
  réseau de l'application, lues par l'analyseur d'URL WHATWG, sans identifiants de connexion.
- `RequestOptions` (nom du fichier de sortie, trace), `Webhook` et `WebhookEvent`, et `Result`, lu en entier ou
  transmis en flux vers un fichier, avec `Result::$residual` et `$rolledBack` tirés des en-têtes de remédiation.
- Les 28 étapes sous `Gotenberg\Stage`, chacune vérifiant ses options à sa construction : merge, split, select,
  delete, insert, rotate, stamp-text, stamp-image, stamp-pdf, set-metadata, set-bookmarks, set-form, flatten-form,
  flatten-transparency, convert-colors, redact, autotag, attach, detach, optimize, encrypt, decrypt, remediate, sign,
  timestamp, render, extract-text et extract-attachments ; `Pages` pour les sélections de pages.
- `Pipeline`, qui refuse avant l'envoi une liste dans un ordre que Gotenberg refuse : `decrypt` d'abord, les étapes
  terminales à la fin, `remediate`, `encrypt`, `sign` et `timestamp` une fois, les étapes qui peuvent suivre chacune,
  et les combinaisons que Gotenberg interdit.
- `Profile` et `Remediate` : de PDF/A-1a à PDF/A-4f, PDF/UA-1 et PDF/UA-2, Factur-X avec son XML de facture et son
  niveau, et les paires d'un profil PDF/A et d'un profil PDF/UA.
- La signature par des ports : `CertificateSource` avec `FileCertificateSource`, `InlineCertificateSource` et
  `VaultCertificateSource` (HashiCorp Vault ou OpenBao, clé-valeur version 2), et `TimestampAuthority` avec
  `TimestampAuthorityUrl` pour les horodatages RFC 3161 ; `Sign` avec PAdES.
- `LibreOfficeOptions` avec les options natives de la conversion, dont `nativePdfa`, `nativePdfua` et les filigranes,
  et les combinaisons qu'il refuse.
- Les routes de lecture : `info()`, `metadata()`, `bookmarks()`, `attachments()`, `form()` et `validate()`, vers
  `PdfInfo`, `DocumentInformation`, `Bookmark`, `Attachment`, `FormField` et `ValidationReport` avec ses `Violation`.
- `PagedMediaException`, implémentée par `InvalidDocument`, `InvalidFont` et `InvalidImage` ; les exceptions du client
  sous `GotenbergException` : `InvalidStage`, `InvalidPipeline` et `InvalidRequest` avant l'envoi ; `RequestRefused`,
  `AccessDenied`, `RouteUnavailable`, `ServiceUnavailable`, `ConversionFailed` et `UnexpectedResponse` selon le
  statut, à réessayer ou non ; `CertificateUnavailable`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
