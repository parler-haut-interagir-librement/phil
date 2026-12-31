<!-- phil-dev source-sha256=5109370eed97ab999d068a5d9de89018b0802b3fd2b32b16b27f861c628c8434 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/conversation-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

### Corrigé

- La documentation installe les recettes du kit une à la fois, et dit que `symfony/http-client` est nécessaire : sa
  commande en nommait plusieurs, ce que `ux:install` refuse.

## 0.3.1-alpha - 2026-12-29

**À la mise à niveau** : rien à exécuter sur MySQL ou PostgreSQL, où les index sont déjà là sous les mêmes noms. Si une
migration qui les retirait a été exécutée sur MySQL, supprimez les doublons écrits depuis, puis le prochain diff les
rajoute. Sur SQLite, le prochain diff écrit une migration qui reconstruit les tables avec leurs lignes ; d'ici là, les
anciennes contraintes refusent toujours les doublons.

### Corrigé

- `doctrine:migrations:diff` n'écrit plus de migration qui retire les index uniques qui empêchent d'écrire deux fois une
  conversation directe ou un message, `uniq_phil_conversation_direct` et `uniq_phil_conversation_message` : chaque diff
  après le premier le faisait, et cette migration les enlevait sur MySQL et échouait sur PostgreSQL. Les tables les
  déclarent maintenant comme des index uniques, ce que Doctrine relit.

### Sécurité

- [Le temps réel](doc/fr/integrations.md#temps-réel) demande un hub Mercure 1.1.10 ou plus récent, ou FrankenPHP 1.14.3
  ou plus récent pour son hub intégré : sur Mercure 1.1.7 à 1.1.9, un seul abonné peut ralentir toute la publication du
  hub (GHSA-rfxm-m5vr-5j49, haute), ce qu'aucune version du bundle ni de ses dépendances ne ferme.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- `phil_conversation.user_blocks` nomme le service de `phil/user-blocks` dont le bundle suit les mesures : un blocage
  refuse les messages entre deux membres dans les deux sens, une mise en ignoré ceux du membre ignoré, et une sourdine
  ou un filtre de mots-clés fait taire la notification. La page d'une conversation et les réglages de réception y
  bloquent et y débloquent. Voyez [qui peut écrire à qui](doc/fr/conversations.md#qui-peut-écrire-à-qui).
- Les ports `ParticipantInteractions` et `BlockList`, pour une application qui garde ses blocages ailleurs.
- `WritingGuard`, consultée avant chaque message conservé dans une conversation qui existe : un paquet bâti sur le
  bundle ferme par elle ses conversations, y compris sur les pages du bundle. `Conversations` prend les gardes en
  sixième argument. Voyez [Fermer une conversation](doc/fr/building-on.md#fermer-une-conversation).
- `startOpen()` accepte l'identifiant de la conversation en quatrième argument.

### Modifié

- **Rupture.** Les blocages entre membres sont obligatoires : `phil/user-blocks` est une dépendance, et `user_blocks`
  nomme par défaut `Phil\UserBlocks\UserBlocks`, le service de `phil/user-blocks-bundle`. Le conteneur s'arrête sans lui,
  sauf si l'application fait de `ParticipantInteractions` un alias de son propre service. `Reception` prend les
  interactions en deuxième argument. Voyez
  [Mettre à niveau depuis la 0.2](doc/fr/installation.md#mettre-à-niveau-depuis-la-02).
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.11, la version mineure publiée avec elle, et aucune
  plus ancienne.
- **Rupture.** L'exportation des données d'un membre n'a plus la clé `reception.blocked` : les blocages se lisent et
  s'effacent dans phil/user-blocks. Voyez [Vie privée](doc/fr/integrations.md#vie-privée).
- **Migration.** Sur MySQL et MariaDB, `participant` de `phil_conversation_participant` et de
  `phil_conversation_reception`, et `author` de `phil_conversation_message`, prennent le jeu de caractères `utf8mb4` et
  la collation `utf8mb4_bin`. `ConversationTables::configure()` accepte la plateforme en second argument ; une
  application qui l'appelle la donne. Voyez
  [Mettre à niveau depuis la 0.2](doc/fr/installation.md#mettre-à-niveau-depuis-la-02).
- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- **Rupture.** `ConversationRepository` a une méthode par action : `start()`, `append()`, `join()`, `rejoin()`,
  `read()`, `mute()` et `leave()` remplacent `save()`, `saveParticipation()` et `add()`. `ConversationStarted` est émis
  une fois le premier message conservé, juste avant son `MessageSent`. Voyez
  [les dépôts](doc/fr/extension-points.md#conversationrepository-et-receptionrepository).
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- Un sujet ou un corps avec des octets qui ne sont pas de l'UTF-8 était gardé tel quel, et faisait échouer l'exportation
  des données du membre et la suppression de son compte. Les octets sont remplacés à l'écriture, et dans l'exportation
  des textes déjà gardés.
- Deux écritures simultanées se défaisaient l'une l'autre : une page qui marquait une conversation comme lue, ou la
  mettait en sourdine, y ramenait un participant en train de la quitter. Chaque écriture ne change que sa part de la
  participation.
- La notification d'un nouveau message montrait les clés `phil_conversation.message.title` et `.body` tant que
  l'application ne les traduisait pas. Le bundle les donne en anglais et en français.
- Une conversation ouverte charge les derniers messages chaque fois que sa connexion au hub Mercure s'ouvre : ceux qui
  avaient été envoyés pendant une coupure manquaient jusqu'au suivant quand le hub ne les avait plus à rejouer. Un hub
  qui répondait par une erreur laissait la page sans temps réel ; la connexion est rouverte. Voyez
  [Temps réel](doc/fr/integrations.md#temps-réel).

### Retiré

- **Rupture.** Le bundle ne garde plus de liste de blocages : `Reception::block()`, `Reception::unblock()`,
  `Reception::blockedEitherWay()`, `ReceptionSettings::blocked()`, `hasBlocked()`, `block()`, `unblock()` et
  `MAX_BLOCKS`, le troisième argument de `ReceptionSettings`, `ConversationTables::BLOCK` et la table
  `phil_conversation_block` ont disparu. **La migration qu'écrit `doctrine:migrations:diff` supprime cette table : les
  blocages sont perdus, et seule une sauvegarde les ramène.** Avant de l'exécuter, sauvegardez la base et placez ces deux
  requêtes dans son `up()`, après `CREATE TABLE phil_user_blocks_restriction` et juste avant
  `DROP TABLE phil_conversation_block`.
  [Copier les blocages](doc/fr/installation.md#copier-les-blocages-avant-que-leur-table-disparaisse) explique chaque étape.

  ```sql
  -- MySQL and MariaDB
  UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
  WHERE EXISTS (
      SELECT 1 FROM phil_conversation_block b
      WHERE b.participant = phil_user_blocks_restriction.owner
          AND CONCAT('member:', b.blocked) = phil_user_blocks_restriction.target
  );
  INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
  SELECT b.participant, CONCAT('member:', b.blocked), 'block', UTC_TIMESTAMP(), NULL
  FROM phil_conversation_block b
  WHERE NOT EXISTS (
      SELECT 1 FROM phil_user_blocks_restriction r
      WHERE r.owner = b.participant AND r.target = CONCAT('member:', b.blocked)
  );
  ```

  ```sql
  -- PostgreSQL
  UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
  WHERE EXISTS (
      SELECT 1 FROM phil_conversation_block b
      WHERE b.participant = phil_user_blocks_restriction.owner
          AND 'member:' || b.blocked = phil_user_blocks_restriction.target
  );
  INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
  SELECT b.participant, 'member:' || b.blocked, 'block', CURRENT_TIMESTAMP AT TIME ZONE 'UTC', NULL
  FROM phil_conversation_block b
  WHERE NOT EXISTS (
      SELECT 1 FROM phil_user_blocks_restriction r
      WHERE r.owner = b.participant AND r.target = 'member:' || b.blocked
  );
  ```

  ```sql
  -- SQLite
  UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
  WHERE EXISTS (
      SELECT 1 FROM phil_conversation_block b
      WHERE b.participant = phil_user_blocks_restriction.owner
          AND 'member:' || b.blocked = phil_user_blocks_restriction.target
  );
  INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
  SELECT b.participant, 'member:' || b.blocked, 'block', CURRENT_TIMESTAMP, NULL
  FROM phil_conversation_block b
  WHERE NOT EXISTS (
      SELECT 1 FROM phil_user_blocks_restriction r
      WHERE r.owner = b.participant AND r.target = 'member:' || b.blocked
  );
  ```

### Sécurité

- L'effacement d'un membre laissait le sujet des conversations qu'il avait ouvertes, lisible par les autres. Il est vidé
  avec ses messages ; un groupe perd son sujet avec la personne qui l'a ouvert. Pour les personnes déjà effacées,
  ajoutez [cette requête](doc/fr/installation.md#les-sujets-des-personnes-déjà-effacées) à la migration.
- Un message, une lecture ou une sourdine au moment de l'effacement de son auteur réécrivait le participant effacé.
  L'effacement attend le message et le vide, ou le message est refusé.
- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Sur MySQL et MariaDB, deux participants dont les identifiants ne diffèrent que par la casse ou les accents n'en
  faisaient qu'un dans les tables. Un membre bloqué écrivait à `MEMBER-42` et `member-42` le lisait dans sa boîte,
  quelqu'un ouvrait les conversations d'un voisin dont l'identifiant ressemblait au sien, et effacer `Ab3X` effaçait
  les messages de `aB3x`. Les colonnes se comparent octet par octet, et une ligne lue pour un participant n'est gardée
  que si elle le nomme exactement.

## 0.2.2-alpha - 2026-12-22

### Modifié

- Le noyau de test dessine avec le kit UX de sa propre copie de travail : il lisait d'abord celui du dépôt principal, si
  bien que les tests lancés dans un worktree prouvaient une autre version du kit.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.10, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Un test tient la boîte de réception à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- [Le temps réel](doc/fr/integrations.md#temps-réel) demande FrankenPHP 1.14.2 ou plus récent pour son hub intégré :
  cette version embarque Mercure 1.1.9 et corrige treize failles de FrankenPHP, dont une haute, qu'aucune version du
  bundle ni de ses dépendances ne ferme.
- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Refuse `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.

## 0.2.0-alpha - 2026-12-16

### Ajouté

- `Conversations::markRead()` prend la séquence jusqu'à laquelle le lecteur a lu, jamais au-delà du dernier message ;
  sans elle, la conversation est lue jusqu'à son dernier message, comme avant.
- La route `phil_conversation_read` (`POST /{id}/read`) marque une conversation comme lue jusqu'au message `up_to`, avec
  le jeton CSRF des formulaires. La page d'une conversation montre son formulaire sur les derniers messages, masqué quand
  rien n'est non lu, et le contrôleur Stimulus `phil--conversation-bundle--thread`, désormais sur toute page d'une
  conversation, le soumet à l'ouverture de la page et après chaque message que le temps réel charge.

### Modifié

- Les dépendances de développement prennent `phil/privacy-bundle` 0.6 et `phil/ux-kit` 0.9, les versions mineures
  publiées le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Lire une conversation ne change plus son état de lecture sans vérification CSRF. Les pages
  `phil_conversation_thread` et `phil_conversation_messages` marquaient la conversation comme lue sur un `GET`, si bien
  qu'une page d'un autre site qui les chargeait dans le navigateur du participant effaçait ses messages non lus. Les
  deux ne font plus que lire ; l'état de lecture change par le formulaire soumis ci-dessus. Une application qui
  remplace `thread.html.twig` garde le formulaire `phil-conversation__read`, sinon rien n'est marqué comme lu.
- Exige `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.

## 0.1.4-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-08

Documentation seulement.

### Sécurité

- [Le temps réel](doc/fr/integrations.md#temps-réel) demande un hub Mercure 1.1.7 ou plus récent, ou FrankenPHP 1.14.1
  ou plus récent pour son hub intégré : cette version corrige treize failles du hub, dont cinq élevées, qu'aucune version
  du bundle ni de ses dépendances ne referme.

## 0.1.2-alpha - 2026-12-02

### Corrigé

- Le rapport d'effacement de `ConversationPrivacy` nomme `phil_conversation`, `Redacted` : l'effacement y efface
  l'empreinte de la paire de chaque conversation directe de la personne, un stockage que le rapport omettait. Un test
  lit l'effacement dans les lignes brutes avec `AssertsRawErasure` de `phil/privacy-bundle`.
- Chaque pluriel du catalogue `phil_conversation+intl-icu` (`inbox.unread`, `inbox.new`) nomme la catégorie `one` à
  côté de son `=1` exact, comme le demandent les règles de pluriel de l'anglais et du français pour les nombres entiers
  et comme le cherche un outil de traduction ; le texte de `=1` reste, et `one` prend le singulier.

## 0.1.1-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.5, `phil/privacy-bundle` 0.4 et
  `phil/ux-kit` 0.6, les versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet
  s'installe seul à côté de ces paquets.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6) et de chaque dépendance de développement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, …).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Suggère `ext-intl`, avec laquelle le traducteur met en forme les messages ICU des libellés qui suivent un compte.

### Corrigé

- Les libellés qui suivent un compte (`inbox.unread`, `inbox.new`) sont des messages ICU du catalogue
  `phil_conversation+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait plus lever au traducteur une
  `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme le demandent
  ses règles de pluriel. Un nombre s'imprime dans le format de la langue (`1,000,000`, `1 000 000`). Une application qui
  redéfinit l'une de ces clés la déplace dans son propre catalogue `phil_conversation+intl-icu`, en ICU MessageFormat.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- Les conversations directes et de groupe : deux participants partagent une seule conversation directe, unique par
  l'empreinte de la paire, et deux premiers messages écrits en même temps vont dans la conversation que le premier a
  ouverte, l'autre retirée sous un point de sauvegarde (`DirectConversationExists`) ; un groupe réunit de 2 à
  `limits.group_size` participants, son sujet facultatif ; `startOpen()` et `join()` pour les paquets bâtis sur le
  bundle.
- Les participants nommés par un identifiant stable, `ParticipantId`, qui refuse un identifiant contenant `@`.
- Les sujets et les corps scellés au repos par le composant KeyManagement de Symfony, dans le format
  `pcv1.a256gcm.<master key>.<envelope>`, dont la version et l'algorithme sont authentifiés, chaque texte lié à sa
  ligne ; `phil_conversation.encryption` obligatoire, le conteneur arrêté sans son client de gestion des clés.
- La rotation de la clé maîtresse : `KeyRotation` et `phil:conversation:rotate-keys`, par lots, avec `--dry-run`.
- Les réglages de réception : tout le monde, les contacts par `ContactRelation`, ou personne ne peut ouvrir une
  conversation ; jusqu'à 1 000 blocages, dans un sens comme dans l'autre, qui arrêtent aussi une conversation directe et
  les notifications d'un groupe.
- Lu et non lu par séquence, la boîte de réception et son compte de non-lus, la mise en sourdine et le départ ; la boîte
  de réception et les conversations lues par page.
- `ConversationStarted` et `MessageSent`, par identifiants seulement.
- Les stockages DBAL, les cinq tables de `ConversationTables` bâties avec `Schema::editor()` et ajoutées au schéma que
  génère l'ORM, les moments en UTC ; testés sur SQLite, MySQL 8.4 et PostgreSQL 17.
- Les pages : boîte de réception, conversation, écrire à un membre, réglages de réception, avec le jeton CSRF sans état
  `phil_conversation`, les recettes `Button`, `Badge` et `Textarea` de la trousse, et des libellés en anglais et en
  français.
- La notification de chaque message par phil/notifications-bundle, son type déclaré, son sujet nommé par
  `ConversationSubjects`.
- La mise à jour Mercure de chaque message sur le sujet de chaque participant, un hub injoignable journalisé, et le
  contrôleur Stimulus qui charge les nouveaux messages.
- L'exportation et l'effacement des conversations d'un membre par les contrats de phil/privacy-bundle.
- Les ports `CurrentParticipant`, `ParticipantDirectory`, `ContactRelation`, `MessageSealer` et `ConversationReader`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_conversation.yaml` et les routes.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
