<!-- phil-dev source-sha256=a1fdc13a94dcc48d833627eb2e5be7a08ed22590a5040961848e6fb07d9568ce -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/conversation-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-08

La prochaine version est la 0.1.3-alpha.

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
