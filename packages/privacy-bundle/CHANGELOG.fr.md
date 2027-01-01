<!-- phil-dev source-sha256=acdfdc0a6dd77b0c40159839f696ddc4547ddbed3af851401849835e78555d69 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/privacy-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/legal-notices` 0.3, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.1 et 0.2.
- La documentation du consentement traite des fragments ESI et des caches partagés.

### Corrigé

- Un passage de conservation journalise chaque règle dès qu'elle finit. Un passage interrompu, par une règle en échec ou
  un verrou perdu, ne laissait aucune trace de ce qu'il avait déjà purgé. Une règle en échec laisse un avertissement
  avec son nom et la classe de l'erreur.
- Le `README.txt` d'un export compte les rubriques de chaque fichier qui contiennent quelque chose, et le dit. Il les
  appelait des entrées, et une liste vide comptait pour une.
- Le titre de la page des préférences dit qu'une demande est déjà en cours, comme son alerte. Un lecteur d'écran lit le
  titre d'abord.

### Sécurité

- Une suppression de compte qui échoue n'empêche plus les autres d'être exécutées. Toute erreur autre qu'un effacement
  incomplet, comme un exporteur qui lève, arrêtait `phil:privacy:deletions`, et le balayage de Messenger sans transport ;
  les deux ne lisaient que les 100 demandes les plus anciennes, si bien que 100 demandes en échec retenaient pour
  toujours les suivantes. Les deux lisent maintenant tout ce qui est échu, continuent après un échec, remettent alors
  les services à neuf, et le signalent à la fin par l'identifiant de la demande et la classe de l'erreur.
- Les exports expirés sont supprimés d'abord, par le balayage et par `phil:privacy:deletions`. Ils l'étaient en
  dernier : une suppression en échec, ou un transport en panne, gardait les données d'autres personnes au-delà du délai
  promis. Une purge qui échoue ne retient pas les suppressions, et se signale avec elles.
- `phil:privacy:anonymize` récrit les colonnes binaires de PostgreSQL. Un `bytea` était sauté sans un mot, même sous la
  règle `null` : la copie gardait les données personnelles que son rapport disait effacées, et une table à clé binaire
  n'était pas récrite. Une valeur qu'aucun anonymiseur ne lit arrête maintenant l'exécution, et rien n'est écrit.
- La limite par client des demandes sans compte compte un client IPv6 par son réseau /64. Chaque adresse était comptée à
  part : une seule connexion, qui en détient des milliards, pouvait faire envoyer des courriels par le formulaire sans
  limite à elle.

## 0.7.0-alpha - 2026-12-26

### Ajouté

- `StreamingExportArchive`, une `ExportArchive` qui écrit et lit un export morceau par morceau, par `write()` et
  `read()`. `EncryptedExportArchive` l'implémente : elle scelle des blocs de 64 Kio par le flux secret de libsodium,
  liés à la référence, et authentifie le fichier entier avant d'en donner le premier morceau. Les exports scellés par
  une version antérieure s'ouvrent encore. Votre propre archive qui n'implémente qu'`ExportArchive` fonctionne comme
  avant.
- `SubjectExport::sections()`, `ExportPackage::stream()`, `ZipFile::file()` et `ZipFile::end()` : l'archive d'une
  réponse d'accès, un module à la fois.

### Modifié

- L'export écrit avant l'effacement d'un compte va à l'archive à mesure que chaque module répond : il prend la mémoire
  du plus gros module, et non celle de tous les modules et de l'archive ensemble.
- Le `README.txt` d'une archive d'export en est le dernier fichier : il compte ce que contiennent les autres.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Les suppressions de compte atteignent leur effacement : `EncryptedExportArchive` prend comme référence l'identifiant
  d'une demande, un UUID. Il n'acceptait que les 32 caractères des identifiants écrits avant la 0.5.0 : l'export de
  chaque suppression échouait et personne n'était effacé. **Lancez la migration** qu'écrit
  `doctrine:migrations:diff` : `export_reference` de `phil_privacy_account_deletion` contient 36 caractères, et
  `idempotency_key` de `phil_privacy_erasure_step` 101.
- Le SQL des tables, dans la documentation, a des identifiants de 36 caractères.
- Un export n'est lisible que par son propriétaire dès son premier octet : `EncryptedExportArchive` l'écrit dans un
  fichier temporaire en `0600`, le vérifie, puis lui donne son nom. Le fichier, chiffré, avait un instant le mode du
  processus avant d'être restreint. Une écriture tronquée est refusée et ne laisse rien.
- Une purge retire les fichiers temporaires du répertoire des exports vieux d'un jour ou plus, laissés par un
  processus tué pendant qu'il écrivait.

## 0.6.4-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/outbox-bundle` 0.3, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.

### Corrigé

- Le bail d'une étape d'effacement dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.6.3-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Refuse `symfony/mailer` et `symfony/mime` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution
  quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/mailer` `CVE-2026-149610` et `CVE-2026-151733` ;
  `symfony/mime` `CVE-2026-149604` (élevé), `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et
  `CVE-2026-149608`.

## 0.6.2-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core`,
  `symfony/security-http` et `symfony/workflow` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent
  les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation`
  `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/security-http`
  `CVE-2026-149632` (élevé), `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739` ; `symfony/workflow`
  `CVE-2026-151742`.
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.6.1-alpha - 2026-12-15

### Sécurité

- `phil:privacy:incident-notice --output` crée le fichier du brouillon lisible et modifiable par son propriétaire
  seulement (`0600`) dès le départ, quel que soit l'umask, puis y met le brouillon d'un seul coup ; un fichier apparu
  entre la vérification et la création est refusé aussi. Avant, le brouillon était publié avec le mode que donne
  l'umask, `0644` le plus souvent, et ne passait à `0600` qu'ensuite, un instant où un autre compte local pouvait le
  lire (P-67 de l'audit du 2026-12-13).

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.6.0-alpha - 2026-12-11

Pour mettre à jour : rien, sauf si le registre des anonymisations est activé ; sa table vient alors avec le prochain
`doctrine:migrations:diff`. `PrivacySchedule` prend une troisième fréquence, facultative.

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- Le registre des anonymisations du *Règlement sur l'anonymisation des renseignements personnels* du Québec
  (chapitre A-2.1, r. 0.1, article 9), inactif par défaut (`anonymization_register.enabled`) : le port
  `AnonymizationRegister`, la table `phil_privacy_anonymization` (`PrivacyTables::ANONYMIZATIONS`), et
  `phil:privacy:anonymization` et `phil:privacy:anonymizations` pour inscrire et afficher chaque ligne — les
  renseignements, leurs fins (article 3), la personne compétente qui supervise le processus (article 4), les techniques
  et les mesures (article 6), les dates de l'analyse des risques de réidentification (article 7) et de ses
  réévaluations (article 8). Une ligne sans analyse s'affiche comme non anonymisée ; la prochaine réévaluation vient
  `reassess_every` (`P1Y`) après la dernière analyse, sauf si la ligne la fixe ; `--due` liste les réévaluations venues
  et échoue s'il y en a une. Le calendrier `phil_privacy` avertit dans le journal de chaque réévaluation due, à
  `reminder_frequency` (`1 day`). Le bundle ne calcule aucun risque. Voir
  [Le registre des anonymisations](doc/fr/anonymization-register.md).
- Le droit de rectification. La page des préférences a une section « Corriger mes renseignements » qui mène au
  formulaire de chaque module : un module liste ses formulaires en implémentant `RectificationLinks`, autoconfiguré avec
  l'étiquette `phil_privacy.rectification_links` (`PhilPrivacyBundle::RECTIFICATION_TAG`), chacun un `RectificationLink`
  (son module, son libellé, un chemin du site ou une adresse `http` ou `https`, une adresse `javascript:` ou relative au
  protocole étant refusée). Le bundle ne modifie rien lui-même. Voir
  [Corriger mes renseignements](doc/fr/preferences.md#corriger-mes-renseignements).
- La rectification d'une personne sans compte, une troisième sorte de demande (`GuestRequestKind::Rectification`),
  offerte dès que `guest_requests.rectification.to` nomme une boîte de courriel ou `guest_requests.rectification.inbox`
  un `RectificationInbox` : le lien ouvre une page qui demande quoi corriger, en 2 000 caractères au plus, et remet le
  texte au service. `MailerRectificationInbox` l'envoie tout de suite à la boîte, son `Reply-To` étant l'adresse
  vérifiée, avec la date à laquelle répondre (30 jours) ; le texte n'est jamais journalisé. Sans aucune des deux clés,
  le formulaire n'offre pas de rectification et en refuse une. Voir
  [Une rectification](doc/fr/requests-without-an-account.md#une-rectification).

### Modifié

- La documentation de l'anonymisation, de la conservation, du choix d'un contrôle et du cadre légal dit qu'au Québec une
  copie faite avec `phil:privacy:anonymize` n'est pas anonymisée au sens de l'article 23 du chapitre P-39.1 : elle garde
  ses clés, reste un renseignement personnel, au mieux dépersonnalisé, sa fuite est un incident de confidentialité, et
  elle ne remplace jamais la destruction, la voie par défaut. Voir
  [Au Québec, la copie reste un renseignement personnel](doc/fr/anonymization.md#au-québec-la-copie-reste-un-renseignement-personnel).
- Les brouillons des avis disent qui décide de l'avis au titulaire de l'autorité parentale d'une personne de moins de
  quatorze ans, et ne donnent plus pour manquant le journal d'un incident, ajouté en 0.3.

## 0.5.0-alpha - 2026-12-08

Pour mettre à jour : lancez la migration qu'écrit `doctrine:migrations:diff`, qui élargit les colonnes d'identifiant des
tables à 36 caractères ; les lignes déjà là gardent leurs 32, et les liens déjà envoyés restent valides. Une application
qui construit elle-même `ConsentController`, au lieu du service que câble le bundle, lui passe `WithdrawnCookies` après
l'inventaire des témoins. Voir [Passer à la version 0.5](doc/fr/installation.md#passer-à-la-version-05).

### Ajouté

- `path` et `domain` dans l'inventaire des témoins : les chemins, `/` par défaut, et les domaines, aucun par défaut,
  sous lesquels un témoin est posé ; `DeclaredCookie::variants()` donne chaque endroit où le navigateur peut le garder.
- La page des choix répond `{"granted": […]}` à `Accept: application/json`, `no-store`, pour un onglet qui relit le
  choix.
- `@PhilPrivacy/consent/sync.html.twig` : ce que rend `privacy_consent_banner()` là où la personne n'est plus
  sollicitée, un élément caché qui porte le contrôleur Stimulus, pour que la page entende les autres onglets.

### Modifié

- Les suppressions de compte, les preuves de consentement, les demandes faites sans compte, les demandes d'effacement et
  les incidents sont identifiés par un UUID v7 de `symfony/uid`, désormais requis, sous la forme RFC 9562 en minuscules
  (36 caractères, ordonnés par moment de création) au lieu de 32 caractères hexadécimaux aléatoires :
  `Domain\Identifier` le tire et en donne le motif, vers lequel pointent désormais les constantes `ID_PATTERN` des cinq
  enregistrements. Les colonnes d'identifiant des tables contiennent 36 caractères ; un enregistrement écrit avant garde
  ses 32 caractères, toujours lus, tout comme les liens déjà envoyés et les témoins de consentement déjà posés. Les deux
  pages d'une demande prennent `Requirement::UUID` du composant Routing, ou 32 caractères hexadécimaux
  (`PrivacyRoutes::ID`).
- La réponse JSON à une décision ajoute `forget`, les noms que les catégories refusées gardent dans le stockage local et
  le stockage de session.
- `ConsentController` exige `WithdrawnCookies` après l'inventaire des témoins, ce qui casse un appel du constructeur de
  la 0.4.
- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- Retirer un consentement n'expirait aucun témoin déjà posé (art. 7(3) du RGPD, Loi 25 du Québec) : la décision qui
  reprend une catégorie expire chacun de ses témoins dans chaque chemin et domaine que déclare l'inventaire, et un témoin
  d'une catégorie refusée que le navigateur envoie est expiré aussi ; le témoin de la session et les autres témoins
  nécessaires sont laissés tels quels. Le contrôleur Stimulus retire ce que les catégories refusées gardent dans le
  stockage local et le stockage de session. Voir [Retirer un consentement](doc/fr/consent.md#retirer-un-consentement).
- Un consentement retiré dans un onglet laissait les autres exécuter ce qu'il refusait : la décision est envoyée à chaque
  onglet du site par un `BroadcastChannel`, qui recharge ceux où elle a retiré une catégorie, et un onglet gelé ou
  restauré depuis le cache de navigation relit le choix à son retour.

## 0.4.3-alpha - 2026-12-02

### Ajouté

- `Infrastructure\Testing\AssertsRawErasure`, avec `PersonalColumns` et `PersonalValues` : le trait PHPUnit qui lit les
  colonnes personnelles des tables d'un effaceur avec Doctrine DBAL avant et après `erase()`, au-delà de tout filtre et
  de toute *identity map*, et échoue sur une valeur de la personne encore là, sauf si le rapport donne au magasin
  `Survives` ou `AwaitsExpiry`. Un effaceur qui ne fait que supprimer une ligne en douceur y échoue. Les colonnes sont
  nommées par le test, ou lues des propriétés `#[PersonalData]` mappées d'une entité. Voir
  [Tests](doc/fr/testing.md#les-effaceurs-dans-les-lignes-brutes).

### Sécurité

- [Les colonnes chiffrées](doc/fr/encrypted-columns.md#une-valeur-nest-pas-liée-à-sa-ligne) disent que `#[Encrypted]`
  du composant KeyManagement de Symfony lie une valeur à sa clé et à son type, pas à sa ligne : une valeur copiée dans une
  autre ligne de la même colonne s'y déchiffre. Les données qui ne doivent pas changer de propriétaire sont plutôt
  scellées avec l'identifiant de leur ligne comme données authentifiées additionnelles. Un test sur SQLite fixe ce
  comportement du composant ; les dépendances de développement ajoutent pour lui `symfony/key-management`,
  `symfony/doctrine-dbal-key-management` et `symfony/doctrine-orm-key-management`.

## 0.4.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/outbox` 0.3, la version mineure de sa branche principale et aucune
  plus ancienne, pour que le paquet s'installe seul à côté de ce paquet.
- Le workflow `phil_privacy_account_deletion` ne répartit plus `workflow.announce`, qui interrogeait chaque garde des
  transitions permises après chaque transition, celles de l'application comprises, sans que personne n'écoute.
  `phil_privacy.account_deletion.workflow_announce: true` le répartit de nouveau ; tous les autres événements de
  `symfony/workflow` sont répartis comme avant. `DeletionWorkflow::create()` prend l'indicateur après le répartiteur.
- `guest_requests.from` est facultatif : sans lui, le lien d'une demande sans compte prend l'en-tête `From` global du
  Mailer, `framework.mailer.headers.From`, pour que le site nomme son expéditeur une seule fois. `GlobalSenderPass` fait
  échouer la construction quand l'expéditeur par le mailer n'a ni l'un ni l'autre. `MailerGuestLinkSender` prend un
  expéditeur `?string`.
- La planification `phil_privacy` garde son état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_privacy` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le dernier s'est arrêté, envoie une seule fois une exécution manquée, et tourne sous le verrou
  `scheduler_phil_privacy` de `lock.factory` quand ce service existe. Le `scheduler.schedules.phil_privacy` propre à
  l'application passe outre ces options ; la doc dit comment partager le pool et le verrou entre les hôtes.

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.4.1-alpha - 2026-11-29

Un export échu ne s'ouvre plus pendant qu'il attend le balayage.

### Sécurité

- `EncryptedExportArchive::get()` lit l'échéance dans le nom du fichier et en retourne `null`, avant d'ouvrir le
  fichier : un export gardé au-delà de `account_deletion.export_retention`, jusqu'à ce que le balayage suivant le
  retire, pouvait encore être lu. L'archive prend l'horloge du bundle comme troisième argument, l'horloge du système par
  défaut.

## 0.4.0-alpha - 2026-11-25

Chaque clé que le bundle dérive du secret de l'application est son HKDF-SHA-256 sous une étiquette qui lui est propre :
les demandes sans compte, les archives d'export et les témoins de consentement de la 0.3 ne s'ouvrent plus. Voir
[Passer à la version 0.4](doc/fr/installation.md#passer-à-la-version-04) et le [Modèle de menaces](doc/fr/threat-model.md).

Le schéma ne reçoit que les tables des fonctionnalités que l'application utilise avec la table du bundle comme magasin,
et les suppressions de compte ne sont actives par défaut qu'avec `symfony/security-bundle` : lisez la prochaine migration
qu'écrit `doctrine:migrations:diff`, qui supprime les tables des fonctionnalités désactivées. Voir
[Les tables](doc/fr/installation.md#les-tables).

### Ajouté

- `account_deletion.enabled` : nul par défaut, les suppressions de compte actives quand `symfony/security-bundle` est
  parmi les bundles du noyau ; vrai ou faux les force, et vrai sans le verrou, l'horloge ou un magasin fait échouer la
  construction avec une `LogicException`.
- `incidents.enabled` : vrai par défaut ; faux retire le registre des incidents, son journal, les brouillons de ses avis
  et ses commandes.
- Le paramètre `phil_privacy.tables` (`PhilPrivacyBundle::TABLES`), les tables qu'ajoute l'écouteur du schéma, et
  `PrivacyTables::ALL`, toutes les tables du bundle.

- `Domain\Secret\KeyDerivation` : les clés du bundle, chacune le HKDF-SHA-256 (RFC 5869) du secret de l'application sous
  l'étiquette de son usage, `phil_privacy.guest_request_store`, `phil_privacy.guest_requests.client`,
  `phil_privacy.guest_requests.address`, `phil_privacy.export_archive` et `phil_privacy.consent`.
- [Modèle de menaces](doc/fr/threat-model.md) : les actifs, les clés et leurs étiquettes, les frontières de confiance,
  les menaces et leurs défenses, les risques laissés à l'application.

### Modifié

- `PrivacySchemaListener` n'ajoute que les tables des fonctionnalités utilisées dont le magasin est la table du bundle :
  les suppressions de compte, les preuves de consentement tant que la page de consentement est là, les demandes sans
  compte, le registre des incidents, le consentement aux courriels suivis et le workflow d'effacement.
  `PrivacyTables::configure()` prend les tables à ajouter comme troisième argument, toutes quand il est nul. Les
  magasins du bundle qu'aucune fonctionnalité n'utilise ne sont plus enregistrés.
- Sans `symfony/security-bundle`, les suppressions de compte, leur workflow, leurs *handlers* et leur commande, et la
  table `phil_privacy_account_deletion` sont absents, sauf si `account_deletion.enabled` est vrai.
- La planification `phil_privacy` garde la conservation quand les suppressions de compte sont absentes, et disparaît
  quand elle n'a ni l'une ni l'autre.
- `GuestRequests`, `DbalGuestRequests`, `EncryptedExportArchive` et `ConsentToken` prennent leurs clés de
  `KeyDerivation` au lieu d'un HMAC d'une étiquette sous la clé du secret. Les adresses des demandes sans compte et les
  archives d'export scellées par la 0.3 se lisent comme absentes, un témoin de consentement signé par la 0.3 se lit
  comme aucun choix, et les limites de débit des demandes sans compte repartent de zéro.
- Les limites par client et par adresse des demandes sans compte sont calculées sous deux clés, une chacune, au lieu
  d'une clé et d'un préfixe.

### Corrigé

- La passe de compilation qui retire les *handlers* de Messenger tourne avant celle de
  `symfony/messenger`, que Symfony 8.2 enregistre dans son propre bundle à la priorité par défaut : le conteneur
  n'échoue plus à se construire avec un localisateur de *handlers* qui nomme un service retiré.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Les clés sont dérivées par HKDF avec une étiquette par usage (RFC 5869), où le secret est le matériel de clé
  d'entrée, au lieu d'être le message d'un HMAC sous une étiquette publique. Un `kernel.secret` vide est refusé avec
  `InvalidPrivacyValue` au lieu de donner des clés que n'importe qui peut calculer.

## 0.3.0-alpha - 2026-11-24

L'effacement peut se faire comme un workflow, une étape par module au moyen de phil/outbox-bundle,
`ErasureEffect::Anonymised` distingue un squelette jugé non identifiable d'un enregistrement pseudonymisé, et le registre
des incidents de confidentialité contient les huit paragraphes de l'article 7 du *Règlement sur les incidents de
confidentialité* du Québec (chapitre A-2.1, r. 3.1), garde ses corrections, est conservé au moins cinq ans (article 8),
et rédige en Markdown les avis à la Commission, leurs suivis, et les avis à chaque personne et au public (articles 3 à
6), que la personne responsable relit et envoie, avec un journal des communications à un tiers, des avis reportés pour
une enquête et des consultations de la personne responsable (articles 3.5 et 3.7 du chapitre P-39.1) ; chaque en-tête
`Sec-GPC` d'une requête est lu. Voir [L'effacement comme workflow](doc/fr/erasure-workflow.md),
[Le registre des incidents](doc/fr/incidents.md) et [Les brouillons des avis](doc/fr/incident-notices.md).

Pour mettre à jour : un `GuestRequestStore` qui vous est propre implémente `retain()`. Le code qui lit le JSON du
registre, ou les lignes de `RegisterEntry::toArray()`, y trouve `personal_data_left` ajouté, et le registre en Markdown
une colonne de plus. Revoyez les magasins que vos effaceurs déclarent `Pseudonymised` : gardez-le pour un pseudonyme, un
jeton ou un hachage à clé, qui restent des données personnelles, et ne déclarez `Anonymised` que pour un squelette que
quelqu'un a jugé non identifiable. Pour activer le workflow, installez phil/outbox-bundle sur la connexion du bundle,
routez `EraseModule` vers un transport asynchrone, réglez `erasure_workflow.enabled: true`, et lancez
`doctrine:migrations:diff`, ou le SQL de [Les tables](doc/fr/erasure-workflow.md#les-tables), pour
`phil_privacy_erasure_request` et `phil_privacy_erasure_step`. Pour le registre des incidents, lancez
`doctrine:migrations:diff`, ou le SQL de [Les tables](doc/fr/incidents.md#les-tables), qui ajoute neuf colonnes à
`phil_privacy_incident`, nulles ou fausses par défaut pour que ses lignes soient gardées, et crée
`phil_privacy_incident_revision` et `phil_privacy_incident_journal`. Une durée de conservation fixe de moins de cinq
ans sur `phil_privacy_incident` fait désormais échouer la construction du conteneur : portez-la à `P5Y` ou plus. Un
`IncidentRegister` qui vous est propre et qui purge aussi garde au moins cinq ans depuis la découverte. Le code qui lit
le JSON de `phil:privacy:incidents` y trouve les nouveaux champs, et son Markdown dix colonnes de plus, un tableau des
corrections et un tableau du journal ; `phil:privacy:incident` affiche les paragraphes qui manquent encore à une ligne.
Les journaux perdent les valeurs sous `email`, `person_name`, `nickname`, `phone`, `ip` et `contact`, et chaque objet
d'un contexte sauf un *throwable* : réglez `log_redaction.personal_data_categories: []` pour garder ces clés, et
journalisez la valeur dont une ligne a besoin plutôt que son objet.

### Ajouté

- `log_redaction.personal_data_categories`, par défaut `RedactingProcessor::PERSONAL_DATA_CATEGORIES` — `email`,
  `person_name`, `nickname`, `phone`, `ip` et `contact` : chaque catégorie de `#[PersonalData]` est une clé refusée du
  caviardage des journaux, à côté de la `denylist` ; `RedactingProcessor::fromConfiguration()` les prend, en dernier et
  facultativement, et refuse une catégorie mal formée.
- L'effacement comme workflow, `erasure_workflow` (`enabled`, `lease`, `operator_role`, `store`), désactivé par
  défaut : `Application\Erasure\ErasureRequests`, qui ouvre une demande pour chaque module de l'inventaire d'effacement
  ou pour les modules nommés, un module que l'inventaire ne déclare pas étant refusé, et y garde la version de
  l'inventaire ; un enregistrement d'outbox `phil_privacy.erase_module` par module, écrit dans la transaction de la
  demande, portant l'identifiant de la demande et le nom du module, avec la clé d'idempotence `<request>:<module>` ; une
  étape par module (`pending`, `running`, `completed`, `needs_attention`), unique pour la paire et louée à un seul
  *worker*, pour qu'un message livré deux fois ou une demande reprise n'exécute jamais de nouveau un module terminé ;
  l'état de la demande tiré de ses étapes (`running`, `needs_attention`, `completed`), et `failed` laissé à un opérateur.
- `Domain\Erasure\ErasureInventory`, `ErasureRequest`, `ErasureStep`, `ErasureProgress`, `RequestState`, `StepState` et
  `AttentionReason` (`retries_exhausted`, `unknown_module`, `subject_unavailable`).
- `Application\Contract\ErasureRequestStore` et `Infrastructure\Database\DbalErasureRequests`, sur les tables
  `phil_privacy_erasure_request` et `phil_privacy_erasure_step` de `PrivacyTables`, qui purge aussi les demandes closes
  du magasin `phil_privacy_erasure_request` ; le SQL des deux tables pour MySQL, MariaDB et PostgreSQL dans
  [Les tables](doc/fr/erasure-workflow.md#les-tables).
- `Application\Contract\ErasureMessages` et `Infrastructure\Outbox\OutboxErasureMessages`, qui inscrit le message de
  chaque module dans l'outbox de phil/outbox-bundle.
- `Application\Message\EraseModule`, `Handler\EraseModuleHandler` et `Exception\ModuleErasureFailed`, qui nomme la
  demande et le module, jamais l'échec du module ; `Infrastructure\Outbox\EraseModuleCodec`, qui saute l'enregistrement
  d'une demande disparue, et `EraseModuleRelay`, qui remet le message au bus.
- `Infrastructure\Messenger\ErasureFailureListener` : sur `WorkerMessageFailedEvent`, il attend tant que `willRetry()`
  est vrai, puis marque l'étape et la demande comme ayant besoin d'attention ; `ErasureRequests::replay()` et un message
  rejoué depuis le transport des échecs remettent la demande en cours, et `ErasureRequests::fail()` la clôt comme
  échouée.
- `Application\Contract\ExternalPersonalDataEraser`, étiqueté `phil_privacy.external_eraser` : l'effacement envoyé à un
  service externe avec la clé d'idempotence stable de l'étape, l'étape ne se terminant que sur
  `ErasureRequests::acknowledge()`.
- La progression d'une demande d'effacement, `phil_privacy_erasure_progress` à `/erasure/requests/{id}` et son `.json`,
  montrée à la personne, à un utilisateur doté de `erasure_workflow.operator_role`, et, pour une demande faite sans
  compte, au détenteur du secret de son lien de progression ; tout autre reçoit un 404.
  `Infrastructure\Http\ErasureProgressController` et les gabarits `erasure/progress` et `guest/erasure_started`.
- `phil:privacy:erasure` : une demande module par module, `--replay`, et `--fail --confirm`.
- `GuestRequests::erasesAsAWorkflow()`, `startErasure()` et `WORKFLOW_RETENTION`, et `GuestRequestStore::retain()` :
  avec le workflow actif, un lien d'effacement ouvert ouvre une demande d'effacement qui garde l'identifiant de la
  demande faite sans compte, jamais l'adresse, que le *worker* résout par `GuestSubjects` ; cette demande est gardée, son
  lien ne l'ouvrant plus, jusqu'à ce que l'effacement soit clos ou pendant 90 jours au plus.
- Un argument `ErasureRequests` facultatif, en dernier, pour `AccountDeletions` et `GuestRequests` : l'étape
  d'effacement d'une suppression ouvre une demande d'effacement sous l'identifiant de la suppression et clôt la
  suppression une fois celle-ci terminée.
- `ErasureEffect::Anonymised`, pour un squelette jugé non identifiable, et `ErasureEffect::leavesPersonalData()` ;
  `personal_data_left` dans le JSON du registre et une colonne de son Markdown, et les effets qui laissent des données
  personnelles marqués par `phil:privacy:erase`.
- [Choisir un contrôle](doc/fr/choosing-a-control.md) : quel outil répond à quel problème et où il s'arrête, le palier 1
  nommé, le coffre de jetons écarté, le chiffrement transparent du serveur de base de données et la vérification des
  sauvegardes.
- `MisconfiguredPrivacy::erasureLease()`.
- Les paragraphes de l'article 7 du *Règlement sur les incidents de confidentialité* du Québec (chapitre A-2.1, r. 3.1)
  sur `Domain\Incident\Incident` : `information` et `undescribedReason` (paragraphe 1, jamais les deux), `occurredUntil`
  et `occurrenceApproximate` (paragraphe 3), `discoveredUntil` (paragraphe 4), `affectedApproximate` (paragraphe 5),
  `riskAssessment` (paragraphe 6), `publicNoticeAt` et `publicNoticeReason` (paragraphe 7), chaque texte d'au plus
  `MAX_TEXT` caractères et chaque période ne finissant jamais avant de commencer ; `missingParagraphs()`, qui nomme les
  paragraphes auxquels une ligne ne répond pas encore, et `knownSince()`, la fin de la découverte ou sa date.
- `Domain\Incident\PublicNoticeReason` (`increased_injury`, `excessive_hardship`, `no_contact_details`,
  `prompt_action`), les cas de l'article 6 du règlement, et `replacesIndividualNotice()`, faux pour un avis public donné
  pour agir rapidement.
- `Incident::update()` corrige le résumé et les dates de la découverte et de l'incident, et vide par son nom une date
  ou un nombre inscrit par erreur (`clear`, `CLEARABLE`).
- `Application\Contract\IncidentHistory` et `Domain\Incident\IncidentRevision` : `DbalIncidentRegister` garde ce que
  contenait chaque champ avant une correction dans `phil_privacy_incident_revision`, dans la transaction de
  l'enregistrement, et le purge avec sa ligne.
- `Incident::MINIMUM_RETENTION` (`P5Y`, article 8 du règlement) et `RetentionPeriod::lastsAtLeast()` : une période fixe
  de moins de cinq ans sur `phil_privacy_incident` fait échouer la construction du conteneur avec un message qui cite
  l'article, et `DbalIncidentRegister::purge()` ne retire jamais une ligne connue depuis moins de cinq ans, quelle que
  soit la date limite qu'on lui donne.
- `phil:privacy:incident` prend `--discovered-until`, `--occurred-until`, `--approximate-occurrence`, `--information`,
  `--undescribed-reason`, `--approximate-affected`, `--risk-assessment`, `--public-notice`, `--public-notice-reason` et
  `--clear`, et nomme les paragraphes qui manquent encore à une ligne ; `phil:privacy:incidents` affiche chaque champ,
  `missing_paragraphs` et les corrections, en Markdown et en JSON.
- `phil:privacy:incident-notice <incident> --to=commission|subject|public [--locale=fr|en] [--output=file]` : un
  brouillon en Markdown de l'avis à la Commission (article 3 du règlement), de l'avis à chaque personne (article 5) ou de
  l'avis public (article 6), rempli à partir du registre et de l'organisation ; chaque rubrique que le registre ne
  connaît pas reste en place, marquée à compléter, et est énumérée après le brouillon. Le brouillon va à la sortie
  standard ou dans un nouveau fichier lisible par son seul propriétaire ; rien n'est envoyé, rien n'est inscrit, et le
  brouillon n'est jamais journalisé.
- `--follow-up`, avec `--since` : le suivi à la Commission de l'article 4, avec les rubriques de l'article 3 corrigées
  après l'avis, lues de `IncidentHistory`.
- `--to=public` refusé pour un incident sans motif d'avis public, avec les trois cas de l'article 6 ; la commande
  rappelle quand l'avis à chaque personne est encore dû, et la commande qui inscrit la date de l'avis.
- `Application\Incident\IncidentNotices`, `IncidentNoticeDraft`, `Exception\NoticeRefused`, et
  `Domain\Incident\NoticeRecipient`, `NoticeRubric` et `NoticeOrganisation`.
- `Application\Contract\NoticeOrganisationSource`, et `Infrastructure\LegalNotices\SiteIdentityOrganisation`, qui lit
  l'éditeur, son immatriculation et le responsable de la protection des renseignements personnels dans l'identité du
  site de phil/legal-notices-bundle quand il est installé.
- `Infrastructure\Twig\TwigIncidentNotice` et les gabarits `@PhilPrivacy/incident_notice/`, avec leurs textes en
  français et en anglais dans le domaine `phil_privacy`.
- [Les brouillons des avis d'un incident](doc/fr/incident-notices.md) : les articles 3 à 6 du règlement, les rubriques
  remplies et celles laissées à compléter, qui décide et qui envoie.
- Le journal d'un incident (articles 3.5 et 3.7 du chapitre P-39.1) : `Domain\Incident\JournalEntry` et `JournalKind`
  (`third_party_communication`, `notice_deferral`, `deferral_lifted`, `officer_consultation`), numérotées par incident à
  partir de 1 et auxquelles on ne fait jamais qu'ajouter ; `Application\Contract\IncidentJournal`, implémenté par
  `DbalIncidentRegister` sur la table `phil_privacy_incident_journal` ; `Application\Incident\IncidentJournalRecorder`
  (`record()`, `entries()`, `isDeferred()`), qui refuse un incident inconnu, une entrée antérieure au début de la
  découverte ou située dans l'avenir, une levée sans report en vigueur, et un registre sans journal, avec
  `Application\Exception\JournalRefused` ; `phil:privacy:incident-journal`, qui ajoute une entrée ou affiche le journal.

### Modifié

- Le commentaire de `ErasureEffect::Pseudonymised` dit que l'enregistrement reste une donnée personnelle pour qui détient
  le lien de retour, au lieu d'un enregistrement sans rien qui nomme la personne.
- `GuestRequestStore` a `retain()`.
- La documentation de `SubjectErasure` ne montre plus d'exception précédente sur `ErasureIncomplete`.
- `PrivacyTables::configure()` ajoute les colonnes qui lui manquent à un `phil_privacy_incident` déjà dans le schéma, et
  crée `phil_privacy_incident_revision` et `phil_privacy_incident_journal`.
- `DbalIncidentRegister` prend l'horloge comme deuxième argument facultatif, l'horloge de `pages.clock` dans le
  conteneur ; sa purge compte à partir de la fin de la découverte quand celle-ci est une période.
- Avec `--id`, le résumé donné à `phil:privacy:incident` remplace celui qu'avait la ligne, et `--discovered` et
  `--occurred` corrigent ses dates.
- `Incident::pendingNotifications()` compte comme cet avis un avis public donné pour un motif qui remplace l'avis à
  chaque personne.
- [Le registre des incidents](doc/fr/incidents.md) et [Le cadre juridique](doc/fr/legal-framework.md) citent les
  articles 3.5 à 3.8 de la *Loi sur la protection des renseignements personnels dans le secteur privé* (chapitre P-39.1)
  et les articles 6 à 8 du règlement, avec le SQL des tables pour MySQL 8.4, PostgreSQL 17 et SQLite.
- `phil:privacy:incidents` affiche le journal de chaque ligne, dans un tableau à part en Markdown et sous `journal` en
  JSON, et la purge de `DbalIncidentRegister` retire avec elle le journal d'une ligne.

### Corrigé

- `ConsentContext::sendsGlobalPrivacyControl()` lit chaque occurrence de `Sec-GPC`, chacune coupée à ses virgules et
  rognée : un navigateur qui envoyait le signal dans un deuxième en-tête, ou dans une liste comme `Sec-GPC: 0, 1`, se
  voyait demander son consentement et pouvait se faire accorder des catégories facultatives.
- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31, `monolog/monolog` 3.13,
  `symfony/event-dispatcher-contracts` 3.8), et de chaque dépendance de développement (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/persistence` 4.2, `symfony/dom-crawler` 8.2, …).

### Sécurité

- `ContextRedactor` laissait tel quel un objet d'un contexte : le formateur de Monolog écrivait ses propriétés
  publiques, ou ce vers quoi il se sérialisait, et un message ou un DTO d'un autre bundle atteignait le journal en
  entier, données personnelles comprises. Tout objet sauf un *throwable* est remplacé par le nom de sa classe à toute
  profondeur, et un cas d'enum par sa classe et son cas.
- Le caviardage des journaux ne refusait aucune clé par défaut : une adresse journalisée sous `email` atteignait le
  journal. Les catégories de données personnelles sont refusées par défaut.

## 0.2.0-alpha - 2026-11-20

Le lien d'une demande sans compte pointe vers `public_origin`, et l'environnement `prod` refuse de démarrer, tant que
ces demandes sont actives avec l'expéditeur par le mailer, sans lui ou sans `framework.trusted_hosts`. Voir
[Où mène le lien](doc/fr/requests-without-an-account.md#où-mène-le-lien).

### Ajouté

- `public_origin` : l'adresse canonique du site, comme `https://example.org`, vers laquelle pointent les liens envoyés
  par courriel ; `Infrastructure\Routing\GuestLinkOrigin`, qui génère un lien pendant que le contexte du routeur nomme
  cette origine et rend aussitôt le contexte de la requête, l'origine et les liens lus par `phil/url`.
- `PhilPrivacyBundle::boot()` et `PhilPrivacyBundle::MAILED_LINKS`.
- `Application\Exception\AccountErasureIncomplete`, ce que lance `AdvanceAccountDeletionHandler` quand un effacement
  échoue : l'identifiant de la demande et les noms des modules, sans exception précédente.
- La documentation d'un transport des échecs des messages de confidentialité, avec une conservation courte et
  `messenger:failed:remove` une fois la demande close, dans [Supprimer un compte](doc/fr/account-deletion.md).
- La recette Flex dans `recipe/0.2` : le bundle et `config/packages/phil_privacy.yaml`, avec `public_origin` lu de
  `APP_PUBLIC_ORIGIN`, nul tant qu'il n'est pas défini, et une liste de refus des journaux.

### Modifié

- Dans l'environnement `prod`, tant que `guest_requests` est actif avec l'expéditeur par le mailer, le bundle refuse de
  démarrer quand ni `public_origin` ni `framework.trusted_hosts` n'est réglé. L'origine est lue au démarrage du noyau :
  une origine avec un chemin, une requête, un fragment ou une adresse IP est refusée, et `localhost` n'est accepté qu'en
  mode débogage.
- `MailerGuestLinkSender` prend un `GuestLinkOrigin`, en dernier et facultatif.
- `phil:privacy:erase` affiche la classe de l'échec d'un module, et son message seulement avec `-v`.
- La section Rotation de [Chiffrer les données personnelles au repos](doc/fr/encrypted-columns.md) cite `rotate($scope)`
  du magasin de clés de données et `key-management:rewrap-data-keys`, et dit que l'accès au KMS déchiffre chaque
  colonne.

### Sécurité

- Le lien d'une demande sans compte était construit sur l'en-tête `Host` de la requête : une requête nommant un autre
  hôte envoyait à la personne un lien authentique vers cet hôte, et un clic en livrait le secret.
- Confidentialité : `ErasureIncomplete::after()` chaînait l'exception du premier effaceur en échec comme exception
  précédente, et `AdvanceAccountDeletionHandler` la laissait passer jusqu'à Messenger, qui gardait son message dans le
  `ErrorDetailsStamp` des enveloppes envoyées aux transports des nouvelles tentatives et des échecs, et dans ses
  journaux : une erreur de clé en double pouvait y garder l'adresse d'une personne après l'effacement. Ni l'un ni
  l'autre ne la chaîne plus.
- Confidentialité : `phil:privacy:erase` affichait le message de l'échec d'un module, qui peut citer les données de la
  personne.
- Confidentialité : la documentation conseillait de réécrire les valeurs chiffrées en chargeant et en enregistrant les
  entités. Cela ne chiffre rien de nouveau, l'unité de travail de Doctrine trouvant les valeurs déchiffrées égales, et
  une clé maîtresse retirée ensuite détruisait les données encore scellées sous elle. Le conseil est retiré.

## 0.1.1-alpha - 2026-11-18

Les verrous de l'export, de l'effacement et de l'exécution de la conservation sont renouvelés entre leurs
étapes, et les clés des tables se comparent octet par octet sur MySQL et MariaDB. Voir
[Verrous et longs travaux](doc/fr/export-and-erasure.md#verrous-et-longs-travaux).

### Ajouté

- `HeldLock`, un verrou de `symfony/lock` renouvelé entre les étapes d'un travail, et `LockLost`, lancée quand un
  renouvellement trouve le bail expiré, pris par un autre processus, ou non confirmé par son magasin.
- Un argument `HeldLock` facultatif pour `SubjectExport::export()`, `SubjectErasure::erase()` et `RetentionRun::run()`,
  renouvelé avant chaque module ou ordre de purge ; sous lui, un verrou perdu arrête le travail avant l'étape suivante, et
  n'est jamais compté comme l'échec d'un module.
- Un argument de plateforme facultatif pour `PrivacyTables::configure()`, donné par `PrivacySchemaListener`.

### Corrigé

- `GuestRequests`, `AccountDeletions`, `PersonalDataDownload` et `RetentionJob` renouvellent leur verrou avant chaque
  module d'un export ou d'un effacement, avant chaque ordre de purge, et avant chaque écriture d'une demande ou d'une
  place : un travail qui durait plus longtemps que la durée de vie du verrou laissait un deuxième *worker* prendre le
  verrou expiré et exécuter le même export, le même effacement ou la même purge en même temps. Un travail dont le
  verrou est perdu s'arrête avant sa prochaine étape, journalise un avertissement sans nommer la personne, et garde la
  demande à sa dernière place enregistrée pour le *worker* qui détient désormais le verrou : `access()`, `erase()` et
  `of()` répondent `null`, `advance()` la place relue, et `RetentionJob::run()` `null`.
- Sur MySQL et MariaDB, les identifiants, les personnes, les références d'export et les hachages de jetons des tables
  prennent `utf8mb4_bin` : la collation par défaut, qui confond la casse et les accents, laissait les personnes `Alice`
  et `alice` partager une demande de suppression et un choix sur les courriels suivis. Un schéma existant a besoin de
  la migration qu'écrit `doctrine:migrations:diff`.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `#[PersonalData]`, `DeclaredPersonalFields`, `PersonalField`, lus à travers les parents par `Lineage`.
- `ProcessingRegister`, `RegisterEntry` et `ProcessingActivity` : le registre des traitements, ses activités tirées des
  règles du calendrier de conservation qui contiennent des renseignements personnels, avec leur finalité, leurs
  destinataires, leurs sous-traitants et leur emplacement, ses champs tirés de `#[PersonalData]`, et ses lacunes
  nommées : une activité sans finalité ni emplacement, un champ qui nomme une règle que le calendrier ne contient pas.
- `DataSubject`, `DataCategory`, `ModuleName`, `ErasureReport`.
- `RetentionPeriod`, `RetentionRule`, `RetentionSchedule`, `PurgeOrder` et les enums ; `Processing` et `Processor`, ce
  qu'une règle déclare pour le registre des traitements.
- `Denylist`, `UrlRedactor`, `CommandLineRedactor`, `ContextRedactor`. `UrlRedactor` fait correspondre chaque préfixe de
  chemin à jeton déclaré avec un seul motif, le plus long d'abord, pour que le jeton de chacun soit caviardé quel que
  soit l'ordre de déclaration ; `CommandLineRedactor` lit la valeur d'une option par séquences, sans retour arrière,
  pour qu'une valeur de 1 Mo soit caviardée et le reste de la chaîne gardé.
- `#[Anonymize]` et `#[AsAnonymizer]`, `DeclaredAnonymizations` et `AnonymizedField`.
- Le contrat `Anonymizer`, sous `Domain\Contract`, `AnonymizationContext`, `AnonymizerOptions` et le registre
  `Anonymizers`, avec treize types intégrés : `email`, `firstname`, `lastname`, `name`, `phone`, `address`, `iban`,
  `date_shift`, `constant`, `null`, `hash`, `lorem` et `pattern`.
- `LocalePack`, `LocalePacks` et les paquets `fr_CA`, `en_CA`, `fr_FR`, `en_US`, `en_GB`, `en_AU`, `de_DE` et `es_ES`,
  dont les motifs de téléphone ne sont que des plages fictives.
- `ColumnRule`, `AnonymizationPlan` et `DatabaseIdentity`.
- `PersonalDataExporter`, `PersonalDataEraser`, `RetentionScheduleSource`, `RetentionPurger` (ports), avec toutes les
  autres interfaces du bundle sous `Application\Contract`.
- `SubjectExport`, `SubjectErasure` et `RetentionRun`, dont `orders()` dit ce qu'une exécution purgerait.
- `RetentionJob`, une exécution à la fois ; `ConfiguredRetentionSchedule`, le calendrier de la configuration ; le
  message `RunRetention` et `phil:privacy:retention` (`--confirm`). Une ligne de travail sans purgeur arrête une
  exécution avant que quoi que ce soit ne soit purgé.
- `AccountDeletions` et `DeletionWorkflow` : un compte supprimé par étapes sur `symfony/workflow`, avec un délai pendant
  lequel la suppression peut être annulée, un export, puis l'effacement, sous un verrou par personne ;
  `AccountDeletion`, `DeletionPlace`, `AccountDeletionBusy` ; les messages qui ne portent qu'un identifiant
  `AdvanceAccountDeletion` et `ProcessDueAccountDeletions` ; `phil:privacy:deletions` ; la planification
  `phil_privacy`.
- `AccountDeletionStore`, `ExportArchive`, `ConsentProofs`, `CurrentDataSubject` et `DataSubjectUser` (ports) ;
  `DbalAccountDeletions`, `DbalConsentProofs`, `PrivacyTables`, `PrivacySchemaListener`, `EncryptedExportArchive`,
  `LoggedConsentProofs` et `SecurityCurrentDataSubject` ; `UtcMoments`, chaque instant des tables dans une colonne
  `datetime_utc_immutable`, écrit en UTC dans le format de la plateforme et relu dans ce format seulement.
- Le consentement aux témoins : `ConsentCategory`, `ConsentPolicy`, `ConsentChoice`, `ConsentState`, le `ConsentToken`
  signé, `ConsentRecorder` ; une page et un bandeau sur lesquels refuser est aussi simple qu'accepter, qui fonctionnent
  sans JavaScript ; les fonctions Twig `privacy_consent()`, `privacy_consent_pending()` et `privacy_consent_banner()` ;
  le contrôleur Stimulus, servi par AssetMapper sous `@phil/privacy-bundle` quand AssetMapperBundle est enregistré ; le
  Global Privacy Control ; une preuve datée de la version du texte ; `Vary` sur ce qui lit un consentement ; la décision
  `grant`, qui ajoute une catégorie à celles déjà accordées.
- L'inventaire des témoins : `DeclaredCookie`, `CookieStorage`, `CookieGroup` et `CookieInventory`, lus de
  `config/privacy/cookies.yaml` à la construction, chaque catégorie vérifiée selon la politique de consentement, avec le
  témoin du consentement déclaré par le bundle ; le bandeau, la page des choix, la politique des témoins à
  `/privacy-choices/cookies` et la fonction Twig `privacy_cookie_policy()` qui en sont tirés ; `UndeclaredCookies` ;
  `UndeclaredCookieListener`, qui journalise une réponse qui pose un témoin non déclaré, en débogage par défaut ;
  l'outil de test `AssertsDeclaredCookies`.
- Les cadres tiers retenus jusqu'au consentement : la fonction Twig `privacy_embed()`, qui lit l'adresse avec `Url` de
  `phil/url`, une adresse HTTPS d'un nom d'hôte, et change les adresses YouTube et Vimeo en leurs lecteurs qui écrivent
  moins de traceurs avec `CookielessVideo`, avec un aperçu servi par le site, un bouton qui accorde la catégorie et,
  avec le contrôleur Stimulus `embed`, un autre qui ne charge qu'un seul cadre.
- Les exports sous forme d'archive ZIP avec un `README.txt` lisible et un fichier JSON par module : `ZipFile`, écrit
  sans extension, `ExportPackage`, `ExportReadme` (port), `PlainExportReadme` et `TwigExportReadme`. Le téléchargement
  d'un membre, la réponse à une demande sans compte et l'export avant une suppression de compte sont des archives.
- L'export et l'effacement d'un membre depuis ses préférences, actifs par défaut : `PreferencesController`,
  `PersonalDataDownload`, la confirmation par le mode sudo de Symfony, et `PrivacyRights` : désactiver un droit exige
  une phrase écrite en entier et avertit à chaque construction et avant chaque commande ; les clés `rights` et la
  documentation portent une mise en garde `DANGER`.
- Les demandes d'accès et d'effacement des personnes sans compte, désactivées jusqu'à `guest_requests.enabled` :
  `GuestRequests`, `GuestRequest`, `GuestRequestKind`, `TooManyGuestRequests` ; `GuestRequestStore`, `GuestLinkSender`
  et `GuestSubjects` (ports) ; `DbalGuestRequests`, qui scelle l'adresse, `MailerGuestLinkSender`, qui envoie aussitôt
  par les transports du mailer, et `EmailGuestSubjects` ; `GuestRequestController`. Un lien prouvé par un secret à usage
  unique de 256 bits, dont seul le hachage est gardé ; une limite par client et une par adresse, calculées sur un
  hachage à clé ; la même réponse qu'une adresse soit connue ou non ; une page qui n'agit que par son formulaire.
- Le registre des incidents de confidentialité : `Incident`, `IncidentRegister` (port), `DbalIncidentRegister`, qui
  répond de son magasin dans un calendrier de conservation, et les commandes `phil:privacy:incident` et
  `phil:privacy:incidents`.
- Le consentement de chaque membre aux courriels suivis, désactivé jusqu'à `email_tracking.enabled` :
  `EmailTrackingChoice`, `EmailTrackingConsents`, qui répond `opens()` et `clicks()` pour un membre sous la version
  actuelle du texte et est le module `email_tracking` de l'export et de l'effacement, `EmailTrackingStore` (port),
  `DbalEmailTrackingConsents` et la table `phil_privacy_email_tracking` ; une section de la page des préférences avec
  une case par finalité, les deux décochées, et la route `phil_privacy_email_tracking`.
- `MountingRouteLoader`, qui monte les pages devant les routes de l'application, et
  `@PhilPrivacyBundle/config/routes.php` pour une application qui les monte elle-même.
- `AnonymizationTarget` (port) ; `AnonymizationRun`, `AnonymizationReport` et `ProductionGuard` ;
  `AnonymizationRefused`.
- `DbalAnonymizationTarget` ; `ConnectionIdentity`, qui lit l'identité que vérifie la garde à partir d'une connexion
  DBAL sans se connecter ; `AnonymizationPlanReader`, qui tire le plan du mapping de l'ORM, des `categories` et des
  `tables` de la configuration.
- `PhilPrivacyBundle` : les clés `log_redaction`, `retention_schedule_source`, `retention`, `account_deletion`,
  `consent`, `cookies`, `guest_requests`, `incidents`, `email_tracking`, `rights`, `pages`, `register`, `database` et
  `anonymization` ; `CookieServices` et `GuestRequestServices` ; les étiquettes d'exportateur, d'effaceur,
  d'anonymiseur et de paquet de locale par autoconfiguration ; `AnonymizationServices` et `DatabaseServicesPass`, qui
  retire les services de base de données quand la connexion n'est pas un service.
- `RedactingProcessor`, câblé à partir de la configuration et étiqueté `monolog.processor`.
- `phil:privacy:export`, `phil:privacy:erase` et `phil:privacy:register`, qui échoue avec `--strict` tant que le
  registre a des lacunes. `phil:privacy:export --output` crée
  son fichier en `0600` quel que soit le umask, refuse un fichier existant sauf si `--force` est donné, vérifie
  l'écriture, et sort en échec — en retirant le fichier qu'elle a créé — quand elle n'a pas pu écrire la réponse.
- `phil:privacy:anonymize` (`--dry-run`, `--strict`, `--seed`, `--confirm`).
- La documentation dans `doc/`, un fichier par sujet, indexé par le README ; `doc/encrypted-columns.md` sur le
  chiffrement des données personnelles au repos avec `#[Encrypted]` et `#[BlindIndexed]` du composant KeyManagement de
  Symfony ; `doc/email-tracking.md` ; `doc/legal-framework.md`, les règles autour desquelles le bundle est construit et
  ce que font ses valeurs par défaut pour chacune.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
