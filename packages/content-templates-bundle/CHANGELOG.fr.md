<!-- phil-dev source-sha256=63986ee4eea421fc97a7b4440e01e920d7cba34138f897d4385fb932b7da7183 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-templates-bundle` sont consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/helpdesk-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.

## 0.1.3-alpha - 2026-12-29

### Modifié

- Exige `phil/content-templates` 0.1.1, et aucune plus ancienne.

### Corrigé

- Un gabarit déplacé vers un autre contenant ou un autre usage n'est plus le gabarit par défaut de celui qu'il a quitté,
  même s'il y revient.
- L'aperçu d'un gabarit porte la langue du texte montré (`lang`), pour les lecteurs d'écran.

### Sécurité

- Refuse `phil/moderation-bundle` avant la 0.6.0-alpha quand il est installé, où MySQL faisait sortir un membre du bac à
  sable avec un autre ; les versions antérieures ne sont plus acceptées.
- Refuse `phil/helpdesk-bundle` avant la 0.5.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/conversation-bundle` 0.3, sa dernière version de sécurité, et aucune
  plus ancienne.

### Sécurité

- Refuse `phil/helpdesk-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/helpdesk-bundle` 0.3, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/moderation-bundle` 0.5, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilContentTemplatesBundle` et sa configuration `phil_content_templates` : `TemplateLibrary` et `TemplateRenderer`
  comme services sur l'horloge de l'application, le magasin `doctrine` ou `memory`, la connexion.
- `DbalTemplateStore` : les gabarits et les gabarits par défaut dans deux tables de Doctrine DBAL, chaque ligne vérifiée
  de nouveau par `Template::of()` à la lecture ; `ContentTemplateTables` et `ContentTemplatesSchemaListener`, qui les
  ajoute au schéma de leur connexion, `utf8mb4_bin` sur MySQL.
- `ChooseController` : la page qui liste les gabarits proposés pour un usage dans un conteneur, côte à côte avec
  l'aperçu de celui choisi — celui par défaut d'abord —, ses champs avec leur consigne et ses questions guides, derrière
  `PHIL_CONTENT_TEMPLATES_CHOOSE` du voteur, avec un lien vers la `use_route` de l'application ; anglais et français.
- `TemplateCannedReplies` : les réponses types de `phil/helpdesk-bundle`, tirées des réponses du soutien de la file
  `helpdesk-queue:<file>` puis des réponses globales, en texte brut et sans champ obligatoire, avec les variables
  `ticket.queue` et `ticket.status` ; enregistré quand ce bundle l'est, nommé par son `canned_reply_source`.
- `TemplateModerationReplies` : l'explication d'un exposé des motifs de `phil/moderation-bundle`, écrite à partir des
  réponses de modération du rôle `moderation-role:<rôle>` puis des réponses globales, en texte brut, avec les champs
  que la personne modératrice a remplis et les variables `reason`, `target.type` et `moderator.role` ; enregistré quand
  ce bundle l'est.
- `replies.timezone`, le fuseau des dates de ces réponses.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
