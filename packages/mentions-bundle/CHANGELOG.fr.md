<!-- phil-dev source-sha256=efeb7238221a3464d5b55144b6bec1457fdc5aa43da9e9d59dd659e7940a9369 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/mentions-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`mentions`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Modifié

- Accepte `phil/comments-bundle` 0.5, la version mineure qu'ouvre sa branche principale, en plus de 0.4.

### Sécurité

- Exige `phil/notifications-bundle` 0.10.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les mentions d'un membre et celles qu'il a écrites font partie de ses
  demandes d'accès et d'effacement ; elles manquaient aux deux, et un effacement déclaré fait laissait sa référence dans
  la table. L'effacement supprime les mentions du membre et confie celles qu'il a écrites à `member:deleted-member`.
  Voir [Données personnelles](doc/fr/recording.md#données-personnelles).

### Ajouté

- L'option `privacy.account_kind`, `user` par défaut, pour une application dont les personnes concernées sont de simples
  identifiants, et le port `MemberMentions`, que les deux stockages implémentent.

### Corrigé

- Les mentions prennent la couleur de marque de PHIL UX, `--phil-color-brand-on-quiet` : la feuille de style lisait un
  jeton qu'il ne déclare pas, et gardait un texte foncé sur une page sombre.

## 0.3.2-alpha - 2026-12-29

### Modifié

- Les dépendances de développement prennent `phil/block-editor-bundle` 0.2, la version mineure publiée avec lui, et
  aucune plus ancienne.

### Sécurité

- Exige `phil/notifications-bundle` 0.9.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.3.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Exige `phil/notifications-bundle` 0.8.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-22

### Ajouté

- `user_blocks` nomme le service `UserBlocks` de `phil/user-blocks` : un auteur ne mentionne plus un membre qui le
  bloque, ou qu'il bloque ; le membre est écarté comme celui qui ne peut pas voir le contenu, ni enregistré ni notifié.
  Le port est `Application\Contract\MentionInteractions`, chaque membre mentionné par `AllMentions` sans lui.

### Modifié

- Exige `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/settings-bundle` 0.4, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/comments-bundle` 0.4, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/notifications-bundle` 0.7.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.5-alpha - 2026-12-16

### Sécurité

- Exige `phil/notifications-bundle` 0.7.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.4-alpha - 2026-12-15

### Sécurité

- Exige `phil/notifications-bundle` 0.6.0-alpha, son dernier correctif de sécurité ; la 0.5 n'est plus acceptée.

### Modifié

- Les dépendances de développement acceptent `phil/settings-bundle` 0.3, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.2.
- Accepte `phil/ujo` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.

## 0.2.3-alpha - 2026-12-08

### Sécurité

- Exige `phil/notifications-bundle` 0.5.2-alpha, dont l'installation demande un hub Mercure 1.1.7 ou plus récent ; les
  versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- Exige `phil/notifications-bundle` 0.5, la version mineure publiée le 2026-12-01 : la 0.3 n'est plus acceptée, dont
  les canaux `first_success` mettaient sur le bus un message contenant l'adresse ou le numéro de téléphone jusqu'à la
  0.4.0-alpha.

## 0.2.1-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `phil/notifications-bundle` 0.4, `symfony/service-contracts` 3.8) et de chaque dépendance de développement
  (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).

### Corrigé

- `phil/notifications-bundle` 0.3 et 0.4 sont acceptés à côté de 0.1 et 0.2 : le paquet ne s'installait pas à côté de
  la version publiée le 2026-11-20, ni à côté de la suivante.

## 0.2.0-alpha - 2026-11-18

Les sujets, les membres et les auteurs des mentions se comparent octet par octet sur MySQL et
MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `id`, `subject`, `member` et `author` de `phil_mention` prennent le jeu de caractères `utf8mb4`
  et la collation `utf8mb4_bin` dans le schéma que génère l'ORM, par `Infrastructure\Doctrine\BinaryKeysListener`,
  enregistré avec le stockage Doctrine. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les
  octets.
- Il accepte `phil/notifications-bundle` 0.2 à côté de 0.1.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, les mentions de `member:Ann` étaient listées
  pour `member:ann`, et la clé unique du sujet et du membre refusait de consigner la mention de l'un une fois l'autre
  mentionné dans le même sujet.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `Mention` : un identifiant tapé après `@` à une position de caractère, ou une marque de mention UJO qui nomme son
  membre par référence ; `MentionPattern` : la forme d'un identifiant, de 1 à 64 lettres de toute écriture, chiffres,
  `_`, `.` et `-` par défaut, ou l'expression de l'application, vérifiée une fois ; `InvalidMention`, `MentionsRefused`
  et `MentionsException` pour chaque exception du bundle.
- `TextMentions` : les identifiants d'un texte brut ou de Markdown, ses blocs de code, ses extraits de code, ses
  destinations de liens et ses liens entre chevrons laissés sans lecture ; `UjoMentions` : les marques de mention d'un
  document UJO (Universal JSON Output).
- `RecordedMention`, associée pour Doctrine à la table `phil_mention`, une ligne par sujet et par membre ;
  `MentionRepository`, dont le changement omet un membre que le sujet mentionne déjà et retourne les mentions ajoutées ;
  `MemberIdentifier`, qui refuse un membre ou un auteur nommé par une adresse courriel ; `DoctrineMentionRepository`,
  sur le gestionnaire d'entités, en une transaction, qui ajoute ses lignes par un *upsert* (`MentionInsert` :
  `ON CONFLICT DO NOTHING` sur PostgreSQL et SQLite, `ON DUPLICATE KEY UPDATE` sur MySQL et MariaDB), testé sur SQLite,
  MySQL 8 et PostgreSQL 17 ; `InMemoryMentionRepository`, pour les tests, étiqueté `kernel.reset` et vidé entre les
  requêtes.
- `MemberDirectory`, les membres de l'application trouvés par identifiant ou par référence, cherchés et interrogés
  pour savoir s'ils peuvent voir un contenu ; `Member`, dont la référence et le destinataire sont des identifiants
  stables, ne contenant jamais `@`.
- `MentionRecorder` : les mentions d'un sujet tenues à jour avec son texte, l'auteur et les membres qui ne peuvent pas
  voir le contenu omis, les membres mentionnés pour la première fois annoncés avec `MemberMentioned` — une seule fois,
  par la requête qui a stocké la mention, quand deux consignent le même sujet en même temps — ; `Mentions`, le point
  d'entrée de l'application pour les textes et les documents UJO, les mentions d'un sujet et d'un membre, un sujet
  oublié ; `MentionChanges` ; `MentionLimits`, les membres par texte et la longueur d'un texte.
- `NotifyMentionedMember` : le type de notification `member.mentioned` de `phil/notifications-bundle` pour chaque
  nouvelle mention, au centre et par courriel, et par Web Push quand le bundle de notifications l'envoie, avec ses
  traductions anglaise et française ; `MentionPreferences` et `AlwaysNotify` ; `SettingsMentionPreferences`, le réglage
  `notifications.mentions` de `phil/settings-bundle`.
- `MentionLinker` et le filtre Twig `mentions`, déclaré par `#[AsTwigFilter]` sur `MentionsExtension` et chargé
  seulement quand un gabarit l'appelle : les identifiants liés aux profils des membres, hors des liens, du code, des
  scripts, des styles et des zones de texte.
- `MemberReferenceSearch` : le menu `@` de `phil/block-editor-bundle` sur l'annuaire ; `CommentMentions`, les mentions
  des commentaires de `phil/comments-bundle` sur la ressource de leur fil, et `MemberAuthorDirectory`, leurs auteurs
  nommés d'après l'annuaire ; `RecordCommentMentions`, le pont enregistré quand les deux bundles sont installés, qui
  consigne les mentions de chaque commentaire écrit ou modifié — sur un passage ou sur la page entière — et oublie
  celles de chaque commentaire supprimé.
- `PhilMentionsBundle`, configuré sous `phil_mentions` : `store`, `entity_manager`, `member_directory`, `pattern`,
  `limits`, `notification_type`, `preferences`, `comments.markdown` et `comments.record` ; la table associée pour
  Doctrine, le type de notification, le réglage et la recherche de l'éditeur déclarés à leurs bundles quand ils sont
  activés, et le contrôleur et la feuille de style associés dans l'extension d'AssetMapperBundle quand il est activé ;
  `MentionsPass`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_mentions.yaml` qui nomme
  `App\Mentions\Members`, et cet annuaire copié dans `src/Mentions/`, qui ne trouve personne tant qu'il ne lit pas les
  comptes de l'application.
- Le contrôleur Stimulus `mention` : une autocomplétion `@` accessible sur les champs de texte brut, à partir de la
  recherche de membres de l'éditeur de blocs, une zone de liste déroulante qui commande une liste, parcourue au
  clavier, avec une région active polie qui dit combien de membres ont été trouvés, et sa feuille de style, chargée à
  la demande ; la suite de navigateur qui le pilote dans Chrome avec `symfony/panther`.
