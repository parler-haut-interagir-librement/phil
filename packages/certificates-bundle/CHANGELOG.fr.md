<!-- phil-dev source-sha256=ecda37e7e3ed73ab6cf2d43c631ea329653ae496a3418aa86a14231a3aee64c0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/certificates-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.2-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`certificates`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Sécurité

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les certificats d'un membre et ses activités de formation continue
  font partie de ses demandes d'accès et d'effacement ; ils manquaient aux deux, et un effacement déclaré fait laissait
  en ligne la page publique d'un certificat avec le nom de son titulaire. L'effacement ferme les pages, vide les lignes
  et supprime les activités. Voir [Données personnelles](doc/fr/courses-and-awarding.md#données-personnelles).

### Ajouté

- Le port `MemberRecords`, qui lit et efface tout ce qui est gardé sur un membre.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.4.1-alpha - 2026-12-29

### Modifié

- Exige `phil/paged-media-bundle` 0.4, la version mineure publiée avec lui, et aucune plus ancienne.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/certificates.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.

## 0.4.0-alpha - 2026-12-26

### Ajouté

- `Listing` et la commande `phil:certificates:listing` : un certificat est retiré de la page publique de sa formation à
  la demande de sa personne titulaire, avec ceux qu'il renouvelle et ceux qui le renouvellent, ou y est remis.
- `phil:certificates:revoke` nomme les certificats qui renouvellent celui qui est révoqué et sont encore valides ;
  `--with-renewals`, ou `Revocation::revokeWithRenewals()`, les révoque aussi.

### Modifié

- Les adresses signées dans les attestations et imprimées sur les certificats nomment l'origine de
  `phil_open_badges.issuer.id`, ou `phil_open_badges.public_origin`. Si le registre est servi à une autre adresse que le
  profil de l'émetteur, réglez cette option.
- `CertificateRepository::listed()` et `countListed()` laissent de côté les certificats révoqués ; un dépôt de votre cru
  fait de même.

### Corrigé

- La page et le PDF d'un certificat gardent le nom que la formation avait à l'attribution : une révision de la formation
  le réécrivait sur tous les certificats déjà donnés. Un gabarit qui remplace `certificate.html.twig` affiche
  `courseName` au lieu de `certificate.course.name`.
- La page d'une formation n'affiche ni ne compte plus les certificats révoqués, que rien n'y distinguait.

### Sécurité

- Les adresses de la formation et de la liste d'état signées dans une attestation, et celle qu'on imprime avec le code
  QR, ne viennent plus de l'en-tête `Host` de la requête, qu'un visiteur choisit quand `framework.trusted_hosts` n'est
  pas réglé.
- Exige `phil/open-badges` 0.7.0-alpha et `phil/open-badges-bundle` 0.2.0-alpha, leurs dernières versions de sécurité ;
  les versions antérieures ne sont plus acceptées. Les titres déjà émis se vérifient comme avant.

## 0.3.7-alpha - 2026-12-22

### Modifié

- Un test tient la page du registre à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Corrigé

- La formation continue accumulée jusqu'à maintenant est comptée à la seconde près autour d'un changement d'heure, quand
  l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/open-badges-bundle` 0.1.11-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.3.6-alpha - 2026-12-18

### Sécurité

- Exige `phil/open-badges` 0.6.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/open-badges-bundle` 0.1.10-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/paged-media-bundle` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.5-alpha - 2026-12-16

### Sécurité

- La page d'un certificat au registre public ne montre plus le code d'un certificat non affiché qu'il renouvelle ou qui
  le renouvelle : le code est ce qui donne accès à un certificat, et il paraissait sur la page de l'autre. La page
  montre le certificat qu'il renouvelle, et celui qui le renouvelle, seulement quand celui-ci est affiché ; le gabarit
  les reçoit en `renews` et `renewal`, et ne lit plus `certificate.renews`.
- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/serializer` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/serializer` `CVE-2026-149609` (élevé),
  `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.
- Exige `phil/open-badges` 0.5.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/open-badges-bundle` 0.1.9-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/paged-media` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/paged-media-bundle` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/qr-code` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/open-badges` 0.5.0-alpha, qui exige `web-token/jwt-library` 4.3.1 ou plus récent, la version qui corrige
  trois avis ; les versions antérieures ne sont plus acceptées.
- Exige `phil/qr-code` 0.1.2-alpha, qui vérifie les adresses d'un contenu courriel avec `phil/email-address` ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/open-badges-bundle` 0.1.7-alpha, qui n'accepte plus les versions de `phil/open-badges` antérieures à son
  correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.3-alpha - 2026-12-02

### Corrigé

- Chaque pluriel du catalogue `phil_certificates+intl-icu` (`course.validity`, `course.certificates`) nomme la
  catégorie `one` à côté de son `=1` exact, comme le demandent les règles de pluriel de l'anglais et du français pour
  les nombres entiers et comme le cherche un outil de traduction ; le texte de `=1` reste, et `one` prend le singulier.

## 0.3.2-alpha - 2026-12-01

### Modifié

- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.

### Corrigé

- La page des certificats d'un cours lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et
  `skip_invalid_attributes` : une valeur qui n'est pas un nombre entier (`?page=abc`, `?page[]=2`) montre la première
  page au lieu de répondre 400, une page sous 1 la première, et une page au-delà de 100 000 la 100 000e, pour que le
  décalage de la requête reste borné. Une page au-delà de la dernière montre encore la dernière.
- Les libellés qui suivent un nombre (`course.validity`, `course.certificates`) sont des messages ICU du catalogue
  `phil_certificates+intl-icu`, qui reçoivent `{count}` : un nombre de 0 ne fait plus lever au traducteur une
  `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme le demandent
  ses règles de pluriel. Un nombre est affiché dans le format de la locale (`1,000,000`, `1 000 000`). Une application
  qui redéfinit l'une de ces clés la déplace dans son propre catalogue `phil_certificates+intl-icu`, en ICU
  MessageFormat.

### Sécurité

- Exige `phil/open-badges` 0.4.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/open-badges-bundle` 0.1.6-alpha, qui ne lit le profil d'un émetteur qu'en HTTPS, après ses
  redirections, et exige `twig/twig` 3.31.1 ou plus récent, et n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.
- Exige `phil/paged-media` 0.1.2-alpha, qui met un délai d'expiration sur ses appels au coffre, et n'accepte plus les
  versions vulnérables de ses propres dépendances ; les versions antérieures ne sont plus acceptées.
- Exige `phil/paged-media-bundle` 0.1.2-alpha, qui écrit une tâche illisible pour les autres utilisateurs de la machine
  dès son premier octet, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.3.1-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.3.0-alpha - 2026-11-24

Les instants sont écrits et lus en UTC, quel que soit le fuseau horaire du processus.

### Modifié

- Le PDF imprime ses dates dans le fuseau horaire par défaut de PHP, comme le font les pages du registre, plutôt que
  dans le fuseau de l'instant qu'il a reçu.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `doctrine/persistence` 4.2, …) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `symfony/http-client-contracts` 3.8).

### Sécurité

- Les instants du registre — attribution, fin de validité, révocation et rappel d'un certificat, fin d'un cours,
  achèvement d'une activité d'apprentissage — sont écrits et lus en UTC, quel que soit le fuseau horaire du processus
  PHP, comme `datetime_utc_immutable`, et les requêtes des rappels et des crédits passent leurs instants avec le même
  type : un serveur web, une commande et un *worker* dans des fuseaux différents lisent le même instant, et une fin de
  validité ne peut plus se déplacer de quelques heures. Le type SQL ne change pas ; une base écrite hors UTC est
  convertie une fois ([Migrer depuis 0.2](doc/fr/installation.md#migrer-depuis-02)).

## 0.2.2-alpha - 2026-11-18

Les clés du registre se comparent octet par octet sur MySQL et MariaDB. Voir
[Deux attributions à la fois](doc/fr/courses-and-awarding.md#deux-attributions-à-la-fois).

### Modifié

- Il accepte `phil/open-badges` 0.4 à côté de 0.2 et 0.3.

### Sécurité

- Sur MySQL et MariaDB, le code, le titulaire et l'achèvement d'un certificat, le slug et la source d'achèvement d'un
  cours, et le membre et la source d'une activité d'apprentissage prennent `utf8mb4_bin`, par `BinaryKeysListener` :
  la collation par défaut, qui confond la casse et les accents, laissait le membre `Alice` lire les certificats et les
  activités d'`alice`, et refusait un second achèvement qui ne différait du premier que par la casse. Un schéma
  existant a besoin de la migration qu'écrit `doctrine:migrations:diff`.

## 0.2.1-alpha - 2026-11-17

### Modifié

- Il accepte `phil/open-badges` 0.3 à côté de 0.2.

## 0.2.0-alpha - 2026-11-15

`CertificateRepository` gagne une méthode, et le schéma deux colonnes.

### Ajouté

- `CourseCompletions`, le port auquel répond un système de cours : si un membre a terminé un cours, sous la forme de
  l'identifiant opaque de cet achèvement ou de `null` ; enregistré par l'application sous l'interface, aucun par
  défaut.
- `Course::$completionSource`, la clé du cours dans le système auquel ses achèvements sont demandés, donnée à
  `Course::define()` et à `Courses::define()`, changée par `changeCompletionSource()`, gardée par `revise()` ;
  `OpaqueId`, les règles de ces clés et identifiants.
- `Certificate::$completion`, l'identifiant de l'achèvement pour lequel il a été attribué, gardé comme preuve ; un
  certificat pour chaque achèvement d'un cours.
- `Awarding::award()` interroge `CourseCompletions` pour un cours qui nomme une source d'achèvement, sous le verrou de
  l'index d'état, et refuse l'attribution avec `CertificateRefused` sans titulaire, sans source configurée, sans
  achèvement ou pour un achèvement déjà récompensé ; `Awarding::awardOnCompletion()`, pour un écouteur de l'événement
  d'achèvement propre à l'application, rend plutôt le certificat déjà attribué pour l'achèvement.
- `phil:certificates:course --completion-source`, `phil:certificates:award --on-completion` et l'achèvement affiché
  par l'attribution et par `phil:certificates:status`.
- La page de documentation [Sources d'achèvement](doc/fr/completion-sources.md).

### Modifié

- `CertificateRepository::findByCompletion()` : un dépôt propre à l'application l'implémente. Les tables gagnent
  `phil_certificates_course.completion_source` et `phil_certificates_certificate.completion`, nullables, avec un index
  unique sur le cours et l'achèvement ; une migration générée les ajoute.
- `phil/open-badges` 0.2 est exigé, la version qui signe et vérifie par `web-token/jwt-library`, ainsi que
  `phil/open-badges-bundle` 0.1.1.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `Course`, un cours ou une formation connu par son slug, avec sa description, le récit de ses critères, ses
  `PassCriteria` — une note minimale, un minimum de minutes, des modules à terminer —, sa validité en mois et l'image de
  son badge, les crédits de formation continue que demande sa recertification et le moment où il prend fin ; retiré et
  rouvert.
- `Certificate`, attribué pour un cours : son `VerificationCode`, le nom qui y est imprimé, sa période de validité, son
  index d'état, l'attestation signée, s'il est listé, son titulaire par l'identifiant stable du membre et le certificat
  qu'il renouvelle ; jamais valide au-delà de la fin de son cours ; révoqué une fois, avec une raison ; son
  `CertificateStatus` valide, expiré ou révoqué, un certificat expiré gardant son bit d'état à zéro ; les jours qui
  restent avant sa fin et le moment où son titulaire a reçu son dernier rappel.
- `Courses`, qui définit, révise, retire et rouvre des cours ; `Awarding`, qui vérifie un `Attainment` selon les
  critères et attribue le certificat avec une attestation Open Badges signée comme `phil/open-badges-bundle` est
  configuré, l'adresse courriel ou l'URL du destinataire gardée seulement sous forme de hachage salé, l'index d'état
  pris et le certificat stocké sous un verrou de `symfony/lock` quand il y a une fabrique de verrous, l'attribution
  recommencée, trois fois au plus, quand le stockage trouve son index pris (`StatusIndexTaken`) ;
  `Awarding::recertify()`, qui attribue un certificat lié à celui qu'il renouvelle, à l'identité à laquelle le premier
  a été émis, par les crédits de formation continue que son titulaire a réunis depuis ou par une réussite, valide à
  partir de la fin du premier quand cette fin est à venir ; `Revocation`.
- `ExpiryReminders`, qui distribue `CertificateExpiring` une fois pour chaque seuil de `reminders.days` qu'un
  certificat atteint avant sa fin, ni révoqué ni renouvelé, par pages et jusqu'à une limite par exécution.
- `LearningActivity`, `Credits`, `MemberId` et `Period`, et `ContinuingEducation`, qui consigne les activités de
  formation continue de chaque membre — une fois pour chaque source —, les retire, les liste et les additionne sur une
  période et en vue d'un cours, et donne la progression d'un titulaire vers sa recertification.
- `CertificateAwarded`, `CertificateRenewed` et `CertificateRevoked`, distribués une fois le certificat stocké, qui
  portent son identifiant, son code et le slug de son cours, et le certificat renouvelé ; `CertificateExpiring`, avec
  les jours qui restent ; `LearningActivityRecorded`, avec les identifiants de l'activité et du membre.
- `StatusListLayout` et `CertificateStatusLists` : les index d'état répartis en listes d'une taille fixe, publiées par
  `phil/open-badges-bundle` avec les bits des certificats révoqués mis à un ; les autres listes demandées à celles
  propres à l'application.
- `CertificatePdf` : le certificat dessiné sur une page à l'italienne avec l'écrivain natif, ses textes traduits, un
  code QR de sa page dans le registre, l'attestation signée intégrée par l'étape `attach` de Gotenberg comme fichier
  associé PDF/A-3 de relation `Data`, le PDF réparé en PDF/A-3b sur demande, et une signature facultative ; chaque
  impression nomme le sujet `certificate`, qu'un site qui vérifie les licences de ses impressions laisse passer par sa
  propre configuration.
- Les routes du registre : les cours ouverts et une recherche par code, la page de chaque certificat avec son état, son
  PDF et son attestation — disparus une fois révoqué —, la page de chaque cours avec les certificats listés, paginée ;
  les certificats non listés ne sont pas indexés ; les certificats qu'un certificat renouvelle et ceux qui le
  renouvellent, la fin d'un cours et les crédits de sa recertification ; en anglais et en français.
- Le mappage Doctrine des cours, des certificats et des activités de formation continue et leurs dépôts, derrière
  `CourseRepository`, `CertificateRepository` et `LearningActivityRepository`, les crédits additionnés par la base de
  données, le gestionnaire d'entités réinitialisé par le registre `doctrine` quand l'index d'un certificat est pris ;
  `CertificateUrls`, les URL vers lesquelles pointe un certificat.
- Les commandes `phil:certificates:course`, qui définit ou révise un cours, `phil:certificates:award`,
  `phil:certificates:recertify`, `phil:certificates:revoke`, `phil:certificates:status` (texte ou JSON),
  `phil:certificates:export`, qui écrit l'attestation signée seule pour un validateur ou un portefeuille,
  `phil:certificates:remind`, `phil:certificates:credit`, qui consigne ou retire une activité, et
  `phil:certificates:credits` (texte ou JSON).
- La configuration `phil_certificates` : l'horloge, la fabrique de verrous, les seuils des rappels, les listes d'état,
  la taille des pages, les polices, l'intégration, le profil d'archivage et la signature du PDF, la mise en page du
  registre ; les bundles sur lesquels il s'appuie vérifiés à la construction du conteneur.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec où en sont les tests de conformité
  1EdTech, comment vérifier un certificat aujourd'hui, la procédure de validation avec le validateur de conformité de
  1EdTech, et une vérification hors ligne de la forme des attestations exportées selon ce que décrit Open Badges 3.0,
  sans aucun fichier de 1EdTech.
- La cible de fuzz `verification-code`, le banc d'essai `CertificatesBench`, et un test d'intégration du PDF contre un
  vrai Gotenberg.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
