<!-- phil-dev source-sha256=55bebc0479b04727e5503081c1afc528868e09331ab19f0586afffa167d6e3c7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/reviews-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Corrigé

- `Reviews::edit()` appelé sans `Compensation` garde celle que l'auteur a déclarée, alors qu'il l'effaçait de l'avis
  affiché ; `Compensation::none()` la retire. Le formulaire du bundle la donne toujours.
- La documentation installe les recettes du kit une à la fois, et dit que `symfony/http-client` est nécessaire : sa
  commande en nommait plusieurs, ce que `ux:install` refuse.
- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.3.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; un membre refusé comme doublon peut écrire son avis, et
`phil:reviews:recompute` recalcule les notes des sujets pris pour un seul. Voir [Mise à niveau depuis
0.2](doc/fr/installation.md#mise-à-niveau-depuis-02). Sur PostgreSQL, il n'y a rien à exécuter. Si une migration qui
retirait l'index unique a été exécutée sur MySQL, supprimez les doublons écrits depuis, puis le prochain diff le
rajoute. Sur SQLite, le prochain diff écrit une migration qui reconstruit la table avec ses lignes ; d'ici là,
l'ancienne contrainte refuse toujours les doublons.

### Sécurité

- Sur MySQL et MariaDB, `Ada` écrit un avis après `ada` : les tables ne fixaient aucune collation, si bien qu'elles
  ignoraient la casse et les accents, que le deuxième avis était refusé comme un doublon, que le vote d'un membre
  remplaçait celui de l'autre, et qu'un export ou un effacement touchait les deux. `ReviewTables::configure()` prend la
  plateforme, que l'écouteur de schéma lui donne, et les clés prennent la collation `utf8mb4_bin`.
- Refuse `phil/moderation-bundle` avant la 0.6.0-alpha quand il est installé, où MySQL faisait sortir un membre du bac à
  sable avec un autre ; les versions antérieures ne sont plus acceptées.

### Corrigé

- `doctrine:migrations:diff` n'écrit plus de migration qui retire l'index unique qui garde un seul avis par membre et
  par sujet, `uniq_phil_review_author` : chaque diff après le premier le faisait, et cette migration l'enlevait sur
  MySQL et échouait sur PostgreSQL. Les tables le déclarent maintenant comme un index unique, ce que Doctrine relit.

## 0.2.0-alpha - 2026-12-26

**À faire en mettant à niveau** : lancez la migration qui ajoute la colonne `version` à `phil_review`, avant que le
nouveau code serve des requêtes ; les avis déjà là prennent 0.

### Sécurité

- **Rupture.** Un avis n'est enregistré que par-dessus la version où il a été lu. `Reviews` lisait un avis, le changeait
  et le réécrivait en entier : une modification, une réponse ou une contestation qui croisait un retrait republiait
  l'avis retiré, celle qui croisait un effacement ramenait son auteur et son texte, et celle qui croisait une
  suppression laissait des notes sans avis. `ReviewRepository::save()` lance maintenant `StaleReview` et n'écrit rien ;
  `Reviews` relit l'avis et revérifie ses règles, trois fois au plus, puis refuse avec une `ReviewRefused` que la page
  traduit. L'effacement d'une personne fait de même, et échoue plutôt que d'annoncer parti un auteur qui ne l'est pas.
  Un dépôt de votre cru conserve la version (`Review::$version`), et un avis enregistré se relit avant d'être enregistré
  une deuxième fois.
- `ReviewRepository::published()` et `RatingRepository::ranking()` refusent une limite sous 1 et un décalage sous 0 avec
  `InvalidReview`, avant toute requête : SQLite lit toutes les lignes pour une limite négative.

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.11, la version mineure publiée avec elle, et aucune
  plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.6-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/structured-data` 0.2, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.10, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/moderation-bundle` 0.5, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Le noyau de test dessine avec le kit UX de sa propre copie de travail : il lisait d'abord celui du dépôt principal, si
  bien que les tests lancés dans un worktree prouvaient une autre version du kit.
- Un test tient la page d'un sujet à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne. Les
  dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.5-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Refuse `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.

## 0.1.4-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, `phil/spam-protection-bundle` 0.4 et
  `phil/ux-kit` 0.9, les versions mineures publiées le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/serializer` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/serializer` `CVE-2026-149609`
  (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.

## 0.1.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-02

### Corrigé

- Chaque pluriel du catalogue `phil_reviews+intl-icu` (`page.reviews`, `summary.average`, `summary.too_few`,
  `summary.criterion`, `summary.times`, `form.superlatives`) nomme la catégorie `one` à côté de son `=1` exact, comme le
  demandent les règles de pluriel de l'anglais et du français pour les nombres entiers et comme le cherche un outil de
  traduction ; le texte de `=1` reste, et `one` prend le singulier.

## 0.1.1-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4 et `phil/ux-kit` 0.6, les versions mineures de
  leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces paquets.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne de
  requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que `symfony/serializer`
  est installé.
- Suggère `ext-intl`, avec laquelle le traducteur met en forme les messages ICU des libellés qui suivent un compte.

### Corrigé

- La page des avis d'un sujet lit `?order=` et `?page=` dans `ReviewsQuery` avec `#[MapQueryString]` et
  `skip_invalid_attributes` : un ordre ou une page du mauvais type (`?page=abc`, `?order[]=lowest`) se lit comme sa
  valeur par défaut au lieu de répondre 400, une page inférieure à 1 comme la première, et une page au-delà de la
  dernière montre toujours la dernière.
- Les libellés qui suivent un compte (`page.reviews`, `summary.average`, `summary.too_few`, `summary.criterion`,
  `summary.times`, `form.superlatives`) sont des messages ICU du catalogue `phil_reviews+intl-icu`, qui reçoivent
  `{count}` : un compte de 0 ne fait plus lever au traducteur une `InvalidArgumentException`, qui répondait 500, et le
  français met 0 et une fraction au singulier, comme le demandent ses règles de pluriel. Un nombre s'imprime dans le
  format de la langue (`1,000,000`, `1 000 000`). Une application qui redéfinit l'une de ces clés la déplace dans son
  propre catalogue `phil_reviews+intl-icu`, en ICU MessageFormat.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `PhilReviewsBundle` et sa configuration `phil_reviews` : la connexion, les ports, la mise en page, la taille d'une
  page, l'effacement, les critères de retrait, la protection contre le pourriel, les limites de débit, et les types de
  sujet avec leur échelle, leurs critères, leurs superlatifs, leurs participants, leur fenêtre, leur a priori et la
  longueur du texte.
- Les avis (`Domain\Model\Review`) : une note globale et les notes des critères du type, un titre, un texte, jusqu'à
  trois superlatifs, la compensation reçue, la marque d'un achat ou d'une présence vérifiés, l'origine, l'état de
  modération, la réponse publique et la contestation d'un retrait ; leurs valeurs (`SubjectRef`, `MemberId`,
  `ReviewId`, `ReviewContent`, `Compensation`, `Response`, `Contest`, `Participation`).
- `Application\Reviews` : un avis par membre et par sujet, sa modification, les votes d'utilité — un par membre,
  changé ou repris —, les réponses des membres qu'admet `ResponderPolicy`, le retrait selon un critère publié, l'avis
  retenu pendant que la modération l'examine, sa nouvelle publication, la contestation d'un retrait et son issue, les
  avis réservés aux participants dans la fenêtre de leur type, et les raisons pour lesquelles un membre ne peut pas
  évaluer un sujet.
- `Application\Ratings` et `Domain\ValueObject\RatingSummary` : le compte, la somme, la moyenne pondérée selon l'a
  priori publié du type (`BayesianPrior`), la moyenne de chaque critère, les superlatifs donnés le plus souvent, les
  avis non recueillis sur le site et la suspension d'un sujet ; recalculés après chaque changement, idempotents et
  sérialisés sur le sujet ; le classement d'un type par moyenne pondérée.
- `Application\RemovalCriteria` : les critères publiés selon lesquels un avis est retiré, et le critère que nomme un
  motif public de la modération.
- Les ports `CurrentReviewer`, `Participations`, `ResponderPolicy`, `SubjectDirectory` et `ReviewerDirectory`, avec
  leurs valeurs par défaut : l'utilisateur de Symfony Security, aucune participation, l'attribut de Symfony Security, et
  les identifiants.
- Les événements `ReviewWritten`, `ReviewWithdrawn`, `ReviewPublished` et `ContestFiled`, qui ne portent que des
  identifiants.
- Les stockages DBAL `DbalReviewRepository` et `DbalRatingRepository`, leurs tables (`ReviewTables`), les moments en
  `datetime_utc_immutable`, et `SchemaListener`, qui les ajoute au schéma que génère l'ORM.
- `ReviewTarget` et `ModerationDecisionListener` : les avis signalés dans la file de `phil/moderation-bundle`, une
  décision qui en masque ou en supprime un le retirant selon le critère que nomme son motif public, ou le publiant de
  nouveau.
- `ReviewPrivacy` : les avis, les votes et les réponses d'un membre dans l'exportation de `phil/privacy-bundle`, et leur
  effacement — les avis anonymisés ou supprimés, selon la configuration, et les évaluations recalculées.
- `AggregateRatings` et la fonction Twig `phil_reviews_aggregate_rating()` : l'`AggregateRating` schema.org d'un sujet
  par `phil/structured-data`, seulement quand chaque avis publié a été recueilli sur le site.
- Les pages (`ReviewsController`, `config/routes.php`) : le résumé des évaluations, les avis dans quatre ordres et par
  page, les formulaires de l'avis, des votes, des réponses et des contestations, sans JavaScript, sous la vérification
  CSRF sans état ; `SpamGuard`, le formulaire d'avis soumis à `phil/spam-protection-bundle` ; `RateLimitRoutes`, les
  règles de `phil/rate-limit-bundle` données aux formulaires.
- Les gabarits, dessinés avec les recettes `Rating`, `Button`, `Badge`, `Input`, `Checkbox` et `Textarea` de la
  trousse, les fonctions Twig `phil_reviews_kit()`, `phil_reviews_name()`, `phil_reviews_summary()` et
  `phil_reviews_type()`, et les traductions en anglais et en français.
- Le contrôleur Stimulus `helpful`, qui envoie un vote en arrière-plan et réécrit les comptes.
- La commande `phil:reviews:recompute`.
- La recette Flex dans `recipe/0.1`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
