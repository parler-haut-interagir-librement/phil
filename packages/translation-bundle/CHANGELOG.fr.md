<!-- phil-dev source-sha256=cfb54b15689532062f61997a07818923139e19b7c01d926f88a7c7d438c1f81e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/translation-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Modifié

- Accepte `phil/translation-memory` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3 : les prix, les
  devises et les pourcentages qui diffèrent de la source sont signalés avec les autres contrôles.

### Corrigé

- Une traduction dont l'origine dépasse 255 caractères, ce qu'un fichier TMX importé peut contenir, est refusée par un
  `InvalidRecord` avant la base.

## 0.4.0-alpha - 2026-12-29

Le [guide de mise à niveau](UPGRADE.fr.md) dit ce qu'une application en fait.

### Ajouté

- `Translations::translate()`, `suggest()` et `clear()` prennent aussi un `ShownSegment`, comme `review()`.
- `LockingSegmentRepository` : un stockage qui retient une ligne pendant qu'elle est changée. `DoctrineSegmentRepository`
  en est un. Un stockage à vous qui n'en est pas un fonctionne comme avant, et deux décisions prises au même moment
  peuvent être acceptées toutes les deux.

### Modifié

- La table `phil_translation_segment` a une nouvelle colonne, `proposed` : générez et exécutez une migration.
- Exige `phil/translation-memory` 0.3, dont les correspondances perdent du score quand leur traduction n'a pas été
  révisée. Avec le stockage `memory`, une suggestion apprise d'un segment non révisé s'affiche 5 points plus bas ; le
  stockage Doctrine ne garde pas encore la fiabilité d'une unité, et ses scores sont inchangés.

### Corrigé

- Une proposition de la mémoire, d'une machine ou d'une personne, jamais acceptée, était publiée comme traduite quand sa
  source changeait puis revenait à son premier texte. Elle redevient `suggested`.
- Une décision est comparée à la ligne telle qu'elle est dans la base, retenue jusqu'à ce qu'elle soit écrite. Elle
  l'était à ce que la requête avait lu avant : un texte enregistré entre-temps par quelqu'un d'autre pouvait être marqué
  révisé sans avoir été lu, ou perdu.
- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/translation.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.
- Un tableau large défile dans son propre cadre, que le clavier atteint, au lieu d'élargir la page.

## 0.3.0-alpha - 2026-12-26

Le [guide de mise à niveau](UPGRADE.fr.md) dit ce qu'une application en fait.

### Ajouté

- Les conflits d'une importation XLIFF se règlent à l'écran : le rapport montre les deux textes de chacun, avec un choix
  explicite, envoyé à la nouvelle route `phil_translation_resolve`. Dans le code, `Translations::pending()` et
  `Translations::resolve()`, avec l'énumération `ConflictChoice`.
- `Translations::review()` et `Translations::confirm()` prennent un `ShownSegment`, ce que la personne a lu ; quand la
  source ou la cible enregistrée est une autre, elles lancent `SegmentChanged` et ne changent rien.

### Modifié

- Les formulaires des segments portent `shown_source` et `shown_target`, que « Review » et « Still right » exigent. Une
  application qui remplace `translate.html.twig` les ajoute.
- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

### Corrigé

- « Review » et « Still right » approuvaient la cible enregistrée, quoi que l'écran ait montré : un texte tapé et pas
  enregistré était perdu et l'ancien marqué comme révisé, et une cible ou une source changée par quelqu'un d'autre était
  approuvée sans avoir été lue. Ils répondent maintenant `409`, n'approuvent rien, et montrent de nouveau la page avec le
  texte tapé.
- Importer un ancien fichier XLIFF remettait ses cibles par-dessus les corrections faites depuis l'exportation, même
  révisées, et la mémoire de traduction les apprenait. La version du site reste maintenant, la mémoire n'apprend rien, et
  l'unité est un conflit.

### Sécurité

- Exige au moins `phil/translation-memory` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Un fichier XLIFF ou TBX téléversé de 10 Mio pouvait contenir des millions de nœuds XML, et prendre des gigaoctets de
  mémoire une fois son arbre construit. Les deux écrans d'importation refusent maintenant plus de 1 000 000 de nœuds
  (`Translations::MAX_FILE_NODES`) avec `422`, avant que l'arbre soit construit (audit P-89).

## 0.2.6-alpha - 2026-12-22

### Modifié

- Exige `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.2.5-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.2.4-alpha - 2026-12-15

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

### Modifié

- Accepte `phil/ujo` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

## 0.2.3-alpha - 2026-12-11

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

## 0.2.2-alpha - 2026-12-08

### Corrigé

- Les moments des segments, des commentaires et de la mémoire de traduction sont stockés en UTC
  (`datetime_utc_immutable`) et relus comme le même instant : avec `datetime_immutable`, l'heure murale était gardée et
  relue dans le fuseau horaire par défaut de PHP, si bien qu'un moment pris en UTC revenait décalé de plusieurs heures
  partout où ce fuseau n'est pas l'UTC. La colonne reste un `DATETIME` ; les lignes écrites auparavant, par une
  application dont le fuseau n'est pas l'UTC, contiennent son heure locale et sont maintenant lues comme de l'UTC.

## 0.2.1-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31)
  et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4, `easycorp/easyadmin-bundle` 5.10).
- Les dépendances de développement exigent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Entre en conflit avec `easycorp/easyadmin-bundle` sous la 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut pas installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.2.0-alpha - 2026-11-18

Les clés des segments, de la mémoire, des termes et des commentaires se comparent octet par octet sur MySQL et
MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/storage.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, les clés de `phil_translation_segment`, `phil_translation_memory`, `phil_translation_term` et
  `phil_translation_comment` — documents, langues, clés de segment, empreintes, termes et identifiants des traducteurs,
  des réviseurs et des auteurs — prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` dans le schéma
  que génère l'ORM, par `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL et SQLite gardent leur valeur par
  défaut, qui compare déjà les octets.
- `doctrine/dbal` est exigé, déjà exigé par `doctrine/orm` : `BinaryKeysListener` lit la plateforme de la connexion.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, le segment `Title` d'un document était le
  segment `title`, le glossaire ne pouvait pas contenir `Apple` et `apple` comme deux termes, enregistrer l'un remplaçait
  l'autre, et le travail de la traductrice `Ann` était listé pour `ann`.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Domain\Model\SegmentRecord`, `MemoryRecord` et `TermRecord` : les lignes des tables `phil_translation_segment`,
  `phil_translation_memory` et `phil_translation_term`, clés par document, langue cible et clé de segment ; par langues
  et empreinte de la source ; par langues et terme. Une ligne de segment garde qui a écrit et révisé sa cible, si une
  machine l'a proposée, et les drapeaux de ses contrôles de qualité ; une ligne de terme garde les formes fléchies du
  terme et de ses traductions. `InvalidRecord` pour une référence de document, un terme, une personne ou des drapeaux
  hors limites, ou pour une ligne à laquelle on donne un autre segment ou un autre terme.
- `Domain\Model\CommentRecord` : les commentaires sur les segments, dans la table `phil_translation_comment`, de 1 à
  4000 caractères, signés par un identifiant.
- `Domain\Repository\SegmentRepository`, `TermRepository` et `Contract\CommentRepository`, les ports des stockages.
- `Application\SourceDocuments`, `SourceDocument` et `TranslationPolicy` — qui peut traduire, réviser et modifier les
  glossaires —, les ports de l'application derrière l'écran ; `NotFound` pour un segment, un document, un terme ou un
  commentaire que les stockages ne contiennent pas.
- `Application\Contract\Translators` : l'identifiant de l'utilisateur courant et la mention publique de chaque
  traducteur.
- `Application\Contract\MachineTranslator` et `MachineTranslationFailed` : la traduction automatique derrière des
  adaptateurs nommés d'après leur service, désactivée par défaut.
- `Application\Translations` : un document préparé — coupé, synchronisé, les correspondances exactes de la mémoire
  proposées aux nouveaux segments —, ou sa préparation prévisualisée et exportée en XLIFF sans rien stocker ; un segment
  traduit, proposé, révisé, confirmé ou vidé, chacun signé par l'utilisateur courant, les cibles utilisables apprises
  par la mémoire ; les correspondances, les termes du glossaire et les problèmes d'un segment ; les contrôles de qualité
  d'un segment, écartés par des drapeaux gardés avec sa ligne ; la progression ; l'exportation et l'importation XLIFF ;
  les traductions automatiques proposées par lots de 50 et marquées comme sortie machine ; la mention publique des
  traducteurs d'un document ; le document traduit, lu par la chaîne d'une variante régionale — `fr-CA`, `fr`, la
  source —, et sa lecture brute à partir des segments propres à la langue.
- `Translations::import()` fusionne une unité marquée `final` ou `signed-off` comme révisée seulement avec
  `canReview: true`, que l'écran passe à partir de `TranslationPolicy::canReview()` ; par défaut, il la fusionne comme
  traduite.
- Avec une `TranslationPolicy`, la mémoire ne propose et ne préremplit que les unités apprises d'un document que
  l'utilisateur courant peut traduire, ou d'aucun document.
- L'écran répond à un échec du traducteur automatique par un message qui lui est propre, jamais par ce que le service a
  répondu.
- `Application\Glossaries` : des termes ajoutés et retirés, le glossaire d'une paire de langues avec les formes d'un
  infléchisseur, l'exportation et l'importation TBX.
- `Application\Comments` et `Credit` : des commentaires ajoutés, listés par segment et retirés ; une personne
  remerciée et ses comptes.
- `Application\Progress` : les segments d'un document comptés par état, la part utilisable.
- Des stockages Doctrine des segments, des termes et de la mémoire — la mémoire cherchée par empreinte et par
  longueur —, et des stockages en mémoire.
- La configuration `phil_translation` : stockage, gestionnaire d'entités, granularité, préremplissage, score minimal,
  nombre de suggestions, les services de l'application, la mise en page, les variantes régionales, les traducteurs,
  l'infléchisseur et la traduction automatique ; le mappage Doctrine des lignes, le jeton CSRF de l'écran
  parmi les jetons sans état de FrameworkBundle et son contrôleur Stimulus pour AssetMapper ajoutés au début ;
  `CsrfProtectionPass`, qui arrête le conteneur avec un message quand `framework.csrf_protection` est faux.
- `Infrastructure\Http\TranslationController` et ses routes : la page d'un document dans une langue cible, un
  formulaire par segment, l'exportation et l'importation XLIFF avec un rapport ; la page et l'exportation, des requêtes
  `GET`, ne stockent rien ; les formulaires d'un autre site refusés par `SameOriginGuard`, selon l'origine de la requête
  et la vérification CSRF sans état de Symfony du jeton `phil_translation` ; les gabarits Twig
  `@PhilTranslation/translate.html.twig` et une mise en page qui leur est propre. La page montre les contrôles de
  qualité avec un bouton qui écarte chacun, la cible dont hérite une variante régionale, la marque de sortie machine et
  les commentaires de chaque segment ; des routes pour commenter et pour demander des traductions automatiques.
- `Infrastructure\Http\GlossaryController` et ses routes : le glossaire d'une paire de langues modifié à l'écran par
  `Glossaries`, exporté et importé en TBX ; `@PhilTranslation/glossary.html.twig`.
- `Infrastructure\Twig\CreditsExtension` et `@PhilTranslation/credits.html.twig` : la fonction Twig
  `phil_translation_credits()` et la mention publique des traducteurs d'un document.
- `Infrastructure\EasyAdmin\TranslationAdmin` : les liens de menu d'une administration EasyAdmin vers les pages du
  glossaire.
- Le contrôleur Stimulus `csrf` : un nouveau jeton CSRF dans chaque formulaire de l'écran au moment de l'envoi, dans son
  champ et dans un témoin ; le module du jeton à double soumission et ses tests sous l'exécuteur de tests de Node.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
