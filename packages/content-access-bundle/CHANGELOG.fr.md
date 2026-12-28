<!-- phil-dev source-sha256=d70bbdcac67ec2277d368a502c9661ae9cef3fab60a0d3927c60988e3fb3a70c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-access-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Corrigé

- La documentation dit que `for_days` ne se ferme jamais pour une fonctionnalité donnée par un abonnement.

### Sécurité

- Refuse `phil/commerce-subscription-bundle` avant la 0.6 : sur MySQL et MariaDB, l'abonnement de `Ann` était trouvé
  pour `ann`. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.3-alpha - 2026-12-26

### Sécurité

- Refuse `phil/commerce-subscription-bundle` avant la 0.5.0-alpha quand il est installé : les versions antérieures
  passaient un cadeau de plusieurs périodes à un palier supérieur pour le prix d'une seule.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/commerce-subscription-bundle` 0.4, la version mineure qui sort avec
  lui, et aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Les prérequis de développement acceptent `phil/commerce-subscription-bundle` 0.3, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement prennent `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/security-core` en 8.2.2 : les versions de sécurité
  de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis
  corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/content-access` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `PhilContentAccessBundle` et sa configuration `phil_content_access` : le type du bloc de coupure, le sélecteur de la
  partie réservée, la plus grande politique lue, les droits gardés par requête, les abonnements comme droits ; les
  valeurs hors de leurs bornes refusées.
- `TokenViewers` : le visiteur issu de Symfony Security — l'utilisateur par `AccessSubject::accessId()` ou par
  l'identifiant sous lequel Symfony le connaît, les rôles que le jeton atteint par la hiérarchie des rôles, ceux qui ne
  sont pas des identifiants écartés et cent gardés, le domaine de courriel vérifié d'un `AccessSubject`, l'adresse du
  client de la requête principale.
- `ContentAccess` : la décision pour le visiteur de la requête ou un autre, avec les faits des fournisseurs étiquetés,
  un fait donné deux fois refusé (`ConflictingFact`) ; un contenu que tout le monde lit décidé sans lire le visiteur, de
  sorte que la session reste non lue ; les blocs visibles d'un document UJO et les propriétés schema.org de la
  politique.
- `RequestEntitlements` : les droits des sources étiquetées réunis, lus une fois par personne et par requête, la lecture
  la plus ancienne oubliée au-delà de la capacité configurée, oubliés sur demande, réinitialisés entre les requêtes d'un
  *worker*.
- Le registre des types de condition : les comparaisons génériques, les types étiquetés de l'application et les quatre
  types d'accès, lus par le service `AccessPolicyReader`.
- `ContentAccessVoter` : `phil_content_access.read` et `phil_content_access.view` sur un `ProtectedContent` ou une
  `AccessPolicy`, pour l'utilisateur du jeton, un refus ne portant que le code de raison.
- Les fonctions Twig `content_access()`, `content_visible_blocks()` et `content_access_structured_data()`.
- `DecisionResponses` : un contenu caché reçoit le 404 d'un contenu absent ; une décision personnelle est gardée hors de
  chaque cache.
- `phil:content-access:lint-policy` : les politiques stockées vérifiées auprès du registre, lues dans la limite
  configurée, leur empreinte affichée.
- `SubscriptionEntitlements` : les fonctionnalités de phil/commerce-subscription-bundle comme droits de la source
  `subscription`, quand ce bundle est activé.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
