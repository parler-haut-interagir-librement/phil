<!-- phil-dev source-sha256=6e32726d30ec30cfca3c6c0ec15bb56ef477bc88fc9d95f67729d055139085ab -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/webmention-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Les dépendances de développement prennent `phil/comments-bundle` 0.4 et `phil/moderation-bundle` 0.5, les versions
  mineures qu'ouvrent leurs branches principales, et aucune plus ancienne.

### Sécurité

- Le plafond de la file, `max_due`, tient quand plusieurs mentions arrivent à la fois : `DbalMentionStore::admit()` prend
  d'abord un verrou consultatif de la base, `pg_advisory_xact_lock` sur PostgreSQL, `GET_LOCK` sur MySQL et MariaDB. Sur
  PostgreSQL, deux requêtes pouvaient chacune compter la file avant que l'autre soit validée, et un flot la dépassait. Un
  verrou que MySQL ne donne pas en 5 secondes répond `429`, comme une file pleine.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- Les fils de réponses : `SourcePage` lit le parent d'un h-entry, son premier `u-in-reply-to` qui n'est ni la cible ni
  la page elle-même, gardé dans `Mention::$replyTo` ; une entrée qui répond à une autre page est une réponse.
  `Mentions::threadsFor()` donne les mentions montrées en `MentionThread`, reconstruits à chaque appel, si bien qu'une
  réponse reçue avant son parent le rejoint une fois le parent montré ; chaque mention paraît une fois, même dans un
  cycle.
- `phil:webmention:purge` et `Retention` : les mentions rejetées et disparues effacées une fois leur dernière
  vérification plus vieille que `retention_days` (30 par défaut), comme la Loi 25 du Québec le demande ;
  `MentionStore::purge()`, `MentionStatus::isDiscarded()`, `Mention::settledAt()`.
- `MentionHeld`, `MentionShown` et `MentionWithdrawn`, annoncés par `Verifier` et `Mentions` par `MentionEvents` quand un
  changement de statut franchit une ligne.
- Avec `phil/moderation-bundle` inscrit, les mentions retenues attendent dans sa file comme cible `webmention`
  (`MentionTarget`, `QueueHeldMention`) ; ses décisions les montrent ou les refusent.
- Avec `phil/comments-bundle` inscrit et `comments.subjects` qui nomme un `CommentSubjects`, les réponses montrées
  deviennent des commentaires de la ressource de la page (`RepliesAsComments`, `CommentLink`), une réponse à une réponse
  dans le fil de son parent, déplacée là quand le parent arrive après elle, supprimée quand elle est retirée ;
  `MentionAuthors` nomme leurs auteurs.
- Le point de réception, route `phil_webmention_receive` : `source` et `target` encodés en formulaire en 8 Kio au plus,
  répondus `202`, `400`, `413`, `415` ou `429` avec `Retry-After` ; `Receiver`, qui vérifie la requête — une source
  publique, une cible du `TargetPolicy`, deux pages différentes — et garde la mention due, une paire renvoyée rendue
  due de nouveau, jusqu'à `max_due` ; `AdvertiseListener`, qui nomme le point de réception par un en-tête `Link` sur
  les pages HTML de `hosts`.
- `Verifier` et `phil:webmention:verify` : chaque source lue par `phil/safe-http` (adresses publiques, temps, octets et
  redirections bornés) ; `410` rend la mention disparue, une autre erreur garde une mention vérifiée et rejette une
  nouvelle, une source sans lien vers la cible la rejette ou la rend disparue ; `SourcePage` lit les liens du HTML par
  l'analyseur HTML5 de PHP, et le texte brut, et le premier h-entry pour son genre (réponse, mention j'aime, partage,
  signet), son `p-author`, un extrait de 500 caractères et son `dt-published`.
- `Mention`, `MentionStatus`, `MentionKind`, `Author` et `Text` : les transitions d'une mention, la décision d'un
  modérateur gardée par les vérifications suivantes, chaque texte d'un autre site rendu sûr et borné, aucune photo
  gardée ; `MentionRefused` et `InvalidStoredMention` sous `WebmentionException`.
- `ApprovalPolicy` avec `TrustedSources` (`trusted_sources`, `approve_all`), `TargetPolicy` avec `HostTargetPolicy`
  (`hosts`), et `Mentions` : les mentions montrées à côté d'une page, celles retenues, `decide()` et `forget()`.
- `EndpointDiscovery` (l'en-tête `Link`, puis le premier élément `link` ou `a`, résolu par rapport à l'adresse qui a
  répondu, publique seulement), `LinkHeader`, et `Sender` : `send()`, `sendFor()` avec la version précédente d'un
  contenu, et `targets()`, bornés par `max_targets`.
- `Domain\Contract\MentionStore`, avec `DbalMentionStore` sur une table (`MentionTables`, ajoutée au schéma que génère
  l'ORM par `MentionSchemaListener`) et `InMemoryMentionStore`.
- La configuration `hosts`, `trusted_sources`, `approve_all`, `max_due`, `max_targets`, `advertise`, `user_agent`,
  `timeout`, `max_bytes`, `store` et `connection`.
- Les cibles de fuzz `webmention-link-header` et `webmention-source-page`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La recette Flex dans `recipe/0.1` : le bundle inscrit, `config/packages/phil_webmention.yaml` avec ses hôtes en
  commentaire, et la route du point de réception dans `config/routes/phil_webmention.yaml`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- `Verifier` et `Mentions` prennent un `MentionEvents`, et `MentionStore` gagne `purge()` : le magasin d'une application
  l'implémente.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- La politique d’approbation juge aussi l’adresse qui a répondu : une mention dont la source redirige vers une autre
  adresse n’est approuvée d’emblée que si la politique approuverait une mention envoyée de cette adresse, de sorte
  qu’un domaine de confiance qui redirige ailleurs ne montre plus sans modération les mots d’un autre site (audit P-12).
- Une nouvelle mention est admise en une seule opération qui vérifie la file et l’écrit : des envois simultanés ne
  peuvent plus porter les mentions dues au-delà de `max_due` (audit P-99). `MentionStore::admit()` est nouvelle : un
  dépôt de l’application l’implémente.
- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
