<!-- phil-dev source-sha256=ce379f7d2ef2e70e7e57c2e7c9b0c55933ef4f2915bb533d60541d3d63ff3df7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/paged-media-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Modifié

- Les notes d'un document imprimé sont numérotées par chapitre, un `header` de niveau 1, plutôt que dans tout le
  document ; une seule liste à la fin du document, `Placement::EndOfDocument`, garde une seule numérotation. Redéfinissez
  le service `NoteResolver` avec `Restart::Document` pour retrouver la numérotation d'avant.
- Ce service est celui que l'autowiring donne à toute l'application : une page à l'écran qui liste ses notes à la fin du
  document appelle `$resolver->withRestart(Restart::Document)`, sinon deux de ses notes portent le même numéro.
- Refuse `phil/footnotes-sidenotes` avant la 0.2.0-alpha quand il est installé, qui n'a pas `withRestart()` ; les
  exigences de développement prennent la même version.

## 0.3.1-alpha - 2026-12-26

### Modifié

- La documentation demande Gotenberg 9.13.0 au moins : avant, un document piégé pouvait faire appeler au serveur des
  adresses de son choix. Mettez votre serveur à jour.
- Les dépendances de développement prennent `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus
  ancienne.
- Les dépendances de développement acceptent `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.3.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `storage.served_by_web_server`, false par défaut, et le second argument de `DirectoryStorage`, `$servedByWebServer` :
  ils acceptent un répertoire de stockage ouvert aux autres utilisateurs, pour un serveur web qui sert les fichiers
  depuis ce répertoire.

### Sécurité

- `DirectoryStorage` refuse un répertoire de stockage qui existe déjà et qui est ouvert à son groupe ou aux autres
  utilisateurs, au lieu d'y garder chaque fichier : les PDF rendus qu'il contenait étaient aussi accessibles que son
  mode le permettait. Le répertoire n'est jamais resserré, car il peut être partagé exprès : resserrez-le à son
  propriétaire (`chmod 0700`), ou mettez `storage.served_by_web_server: true`. Le répertoire de stockage qu'il crée est
  ouvert à son seul propriétaire (mode 0700), ses parents manquants aussi. Un répertoire sous le stockage garde son mode.
  Voir [Le stockage et l'événement](doc/fr/messenger.md#le-stockage-des-fichiers-et-lévénement).

## 0.2.0-alpha - 2026-12-16

`DirectoryStorage` crée ses répertoires et ses fichiers lisibles par leur
propriétaire seul.

### Modifié

- Les dépendances de développement prennent `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- `DirectoryStorage` crée les répertoires dont il a besoin avec le mode 0700 au lieu de 0775, et chaque fichier lisible
  par son propriétaire seul (mode 0600) sous un nom temporaire de son répertoire, renommé à son chemin une fois écrit.
  Avant, les PDF rendus et leurs répertoires prenaient le mode du masque (*umask*), souvent lisible par tous les comptes
  locaux, et un lecteur pouvait voir un fichier à moitié écrit. Un répertoire qui existe déjà garde son mode ; un
  fichier qui ne peut être écrit ne laisse rien. Donnez le stockage au compte qui fait tourner les *workers*, et servez
  les fichiers par l'application. Voir
  [Le stockage et l'événement](doc/fr/messenger.md#le-stockage-des-fichiers-et-lévénement).
- Exige `phil/paged-media` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement demandent la dernière version mineure de chaque dépendance
  (`symfony/http-client-contracts` 3.8).

### Sécurité

- Exige `phil/paged-media` 0.1.2-alpha, qui met un délai d'expiration sur ses appels au coffre et n'accepte plus les
  versions vulnérables de ses propres dépendances ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-18

Une tâche gardée est lisible par son seul propriétaire dès qu'elle existe, et un
répertoire des tâches ouvert est restreint à son propriétaire. Voir [Le stockage des tâches](doc/fr/messenger.md#le-stockage-des-tâches).

### Ajouté

- `jobs.tighten_open_directory`, vrai par défaut, et l'argument correspondant de `DirectoryJobStore` : faux refuse un
  répertoire des tâches ouvert à son groupe ou aux autres utilisateurs au lieu de le restreindre.

### Modifié

- `DirectoryJobStore` restreint à `0700` un répertoire existant ouvert à son groupe ou aux autres utilisateurs avant
  d'y garder une tâche, et le refuse, avec une `StorageFailed` qui nomme le répertoire et son mode, quand il ne peut pas
  être restreint.
- `DirectoryJobStore::keep()` écrit la tâche comme fichier temporaire du répertoire, créé en `0600`, puis le renomme au
  nom de son identifiant ; un échec retire le fichier temporaire.

### Sécurité

- Une tâche était écrite à son chemin final avec le mode par défaut, puis restreinte à `0600` : un autre utilisateur de
  la machine pouvait lire ses documents et ses paramètres pendant son écriture, depuis un répertoire qui lui était
  ouvert. Aucun octet d'une tâche n'est lisible par un autre utilisateur à aucun moment.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `PagedMedia`, le rédacteur natif et Gotenberg derrière un seul service : `render()` et `renderTemplate()`, transmis à
  Gotenberg quand des étapes sont données ; `process()` et `convert()` ; `signature()` et `timestamp()` à partir des
  ports de la configuration ; `finish()`, qui termine une liste avec eux ; `gotenberg()` ; `printHtml()`, HTML et CSS
  par le `PrintEngine` de l'application, pour lequel `phil/paged-media-weasyprint` est suggéré ; `alreadyAnnounced()`,
  le même service qui n'annonce rien, pour le *worker* qui produit une impression mise en file.
- `PrintSubject` et l'événement `PrintStarting`, distribué avant qu'une impression qui nomme son œuvre commence ou soit
  mise en file ; `UnnamedPrintStarting`, distribué à la place avant une impression qui ne nomme aucune œuvre.
- `PrintableHtml`, une page pour le moteur ; `PrintedNotes` et `NotesPage`, un document UJO (Universal JSON Output) dont
  les notes sont résolues et placées par `phil/footnotes-sidenotes`.
- `DocumentTemplate`, `#[AsDocumentTemplate]` et `DocumentTemplates` : des documents du rédacteur natif tirés de
  paramètres, enregistrés par nom.
- `PdfStorage`, `DirectoryStorage`, qui refuse un chemin qui sort de son répertoire, et l'événement `PdfStored`, qui
  donne l'identifiant de la tâche.
- `JobStore`, le *claim check* des messages, `DirectoryJobStore`, un fichier JSON par tâche sous un identifiant
  aléatoire, lisible par son propriétaire seulement, et `JobCodec`, qui écrit une tâche en JSON et refuse celle qu'il
  n'a pas écrite ; `RenderJob`, `PipelineJob`, `ConversionJob` et `StoredStage`.
- `PhilPagedMediaBundle` et la configuration `phil_paged_media` : `gotenberg` (URL, authentification de base, délai
  d'expiration, service de client HTTP), `signing` (la source du certificat `file`, `inline` ou `vault`, vérifiée pour
  ce que chacune exige, l'autorité d'horodatage, et le motif, le lieu, le contact, le nom et le PAdES de chaque
  signature), `storage` et `jobs` (son répertoire, `remove_failed`, `cache_pool` et `lifetime`), et `templates`
  (`enabled`, `font`, `bold_font`).
- `PagedMediaQueue`, qui garde une tâche et distribue le message Messenger `RenderPdf`, `RunPipeline` ou
  `ConvertDocuments`, qui ne porte que l'identifiant de la tâche ; signé et horodaté par la configuration sur demande ;
  et `PagedMediaHandler`, qui garde leurs fichiers, oublie leurs tâches et retente un échec qui peut passer ; et
  `FailedJobPurger`, qui oublie la tâche d'un message en échec définitif, dans un *worker* ou sur le transport
  `sync://`, sauf si `jobs.remove_failed` est faux.
- Les gabarits imprimés de `phil/paged-media` enregistrés comme gabarits de documents, sauf si `templates.enabled` est
  faux : `paged_media.name_badges`, `address_labels`, `product_labels`, `shelf_labels`, `gift_cards`, `download_cards`,
  `calendar` et `large_print`, tirés de paramètres de type JSON lus par chemin, dans les polices TrueType de
  `templates.font` et `templates.bold_font` ou en Helvetica.
- `CacheJobStore`, choisi par `jobs.cache_pool` : les tâches dans un bassin de cache PSR-6 partagé par tous les
  *workers*, gardées `jobs.lifetime` secondes ou selon la valeur par défaut du bassin ; le `claim_check` du transport de
  Messenger 8.2 documenté comme garde-fou.
- `NotConfigured`, `UnknownTemplate`, `InvalidTemplateParameters`, `StorageFailed` (avec l'exception qui l'a causée) et
  `JobUnavailable`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
