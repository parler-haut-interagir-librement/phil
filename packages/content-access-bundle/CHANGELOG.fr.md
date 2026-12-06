<!-- phil-dev source-sha256=639cfee8e11b64cc9059bc916df900e0f65c2aae5fbb6fd7b73aa51f5ab36de1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-access-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

Développement seulement.

### Modifié

- Les prérequis de développement acceptent `phil/commerce-subscription-bundle` 0.3, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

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
