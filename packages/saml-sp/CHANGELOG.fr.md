<!-- phil-dev source-sha256=6ccaa51234f0ffcc13e27531d7b4eccc424a312573b1dd96909318749e4b5f43 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/saml-sp` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- `PendingRequest::$kind`, un `RequestKind` : si une requête demandait une connexion, la valeur par défaut, ou une
  déconnexion. Une application qui garde ses requêtes de déconnexion avec `PendingRequests` leur donne
  `RequestKind::Logout`, et contrôle le genre de celle qu'elle reprend, pour qu'une requête de l'une ne serve jamais à
  l'autre.

### Modifié

- `ServiceProviderMetadata` ne publie le service de déconnexion que si le fournisseur de service a une paire de clés de
  signature : sans elle, il ne peut pas répondre à une requête de déconnexion. Son adresse reste acceptée comme
  destination d'une telle requête.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Corrigé

- `MetadataLoader::fromUrl(..., refresh: true)` garde les métadonnées en cache jusqu'à ce que les nouvelles soient
  récupérées et lues : une adresse qui ne répondait pas vidait le cache, et chaque connexion l'attendait ensuite, puis
  échouait.

### Sécurité

- Le message d'`IdentityProviderRefused` ne nomme que les codes de statut définis par SAML 2.0, et dit
  `an unknown status` pour tout autre : le statut est lu avant la signature, si bien qu'un inconnu pouvait écrire
  n'importe quel texte, saut de ligne compris, dans les journaux de l'application. `$status` et `$subStatus` contiennent
  toujours le texte reçu, non vérifié.
- Le `cacheDuration` des métadonnées borne la durée pendant laquelle `MetadataLoader` les garde, une minute au moins :
  il était ignoré, si bien qu'un certificat retiré par le fournisseur d'identité restait de confiance jusqu'à la fin de
  la durée de vie du cache, un jour par défaut. `IdentityProviderMetadata::$cacheDuration` le donne en secondes ; un
  texte qui n'est pas une durée est refusé. La clé du cache nomme aussi l'entité : les métadonnées sont récupérées une
  fois de plus après la mise à jour.
- Un document signé qui a un espace de noms relatif est refusé avec `InvalidSignature`, sans avertissement de PHP : une
  réponse forgée en écrivait un pour chacun de ses niveaux, et finissait en erreur 500 là où les avertissements sont des
  exceptions.

## 0.2.0-alpha - 2026-12-22

### Ajouté

- `ReplayedLogoutRequest` : une requête de déconnexion déjà acceptée une fois, présentée de nouveau.
- `HttpRedirect::MAX_QUERY` : la plus longue chaîne de requête d'un message redirigé, 65 536 octets.

### Modifié

- `LogoutProcessor` reçoit un `ReplayGuard` après l'horloge, avant la politique : celui de `ResponseProcessor`, dont la
  table ou la réserve ne change pas.
- `TimeWindow::checkIssued()` retourne jusqu'à quand retenir un message sans expiration propre.

### Sécurité

- Une requête de déconnexion est acceptée une seule fois : une requête capturée pouvait être présentée de nouveau, et
  déconnecter la personne de nouveau, tant que son instant d'émission était accepté, douze minutes par défaut.
- `HttpRedirect::receive()` refuse une chaîne de requête de plus de 65 536 octets avant de la découper en paramètres.

## 0.1.5-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.4-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Le `validUntil` des métadonnées d'un fournisseur d'identité est le plus proche de l'`EntitiesDescriptor` qui porte
  l'entité, de l'entité et de son `IDPSSODescriptor` : l'expiration d'un agrégat de fédération était ignorée, si bien
  que le chargeur se fiait encore aux certificats et aux services d'un agrégat expiré.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.2-alpha - 2026-12-08

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- Les messages de `SafeHttpMetadataFetcher`, et du lecteur de métadonnées pour une adresse de service qu'il refuse,
  montrent l'adresse par sa seule origine, `/…` tenant lieu de son chemin, de sa requête et de son fragment. Exige
  `phil/url` 0.1.6-alpha ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `SafeXml` et `XmlBudget` : les documents venus de l'extérieur lus en UTF-8, sans DOCTYPE, entité ni instruction de
  traitement, sans jamais atteindre le réseau, dans un budget d'octets, de profondeur et de nœuds (256 Kio, 32 niveaux,
  10 000 nœuds pour un message ; 4 Mio, 48 niveaux, 200 000 nœuds pour des métadonnées).
- `Certificate`, `PrivateKey` et `KeyPair` : les certificats X.509 tirés de PEM ou de DER en base64, avec leur échéance
  et leur empreinte ; les clés privées RSA cachées des *dumps* ; les paires vérifiées pour qu'elles correspondent.
- `SignatureVerifier` : les signatures XML enveloppées sur un élément — une signature, une référence à l'identifiant
  unique propre à l'élément, la C14N exclusive avec sa liste de préfixes, les seules transformations enveloppée et
  C14N exclusive, RSA avec SHA-256 et plus, SHA-1 seulement quand `SignaturePolicy` le permet, des clés RSA de 2048
  bits ou plus, les seuls certificats de confiance, jamais `KeyInfo` ; `Signer` : les mêmes signatures écrites après
  l'`Issuer`.
- `Decrypter` : les assertions chiffrées avec RSA-OAEP (`rsa-oaep-mgf1p`, `xmlenc11#rsa-oaep`) et AES-GCM ou AES-CBC,
  la clé chiffrée dans les données ou à côté, chaque échec se lisant de la même façon.
- `MessageFactory` : `AuthnRequest` (authentification forcée ou passive, format de l'identifiant de nom),
  `LogoutRequest` et `LogoutResponse`, avec des identifiants de 160 bits aléatoires ; `MessageSender`, `HttpRedirect`
  et `HttpPost` : la liaison HTTP-Redirect avec sa requête signée, vérifiée sur la requête telle que reçue et
  décompressée dans le budget, et la liaison HTTP-POST signée à l'intérieur.
- `ResponseProcessor` : le profil Web Browser SSO sur HTTP-POST — exactement une assertion, enfant direct de la
  réponse, des identifiants uniques, les signatures vérifiées sur les éléments lus, l'assertion signée sauf
  configuration contraire, le statut, l'émetteur, la destination, le destinataire, l'audience, `InResponseTo`, les
  moments dans une dérive d'horloge, les assertions chiffrées, les réponses non sollicitées seulement quand elles sont
  permises, le rejeu refusé — qui retourne une `SamlIdentity` ; `SecurityPolicy` avec la dérive d'horloge, l'âge d'une
  réponse, la politique de signature et le budget.
- `LogoutProcessor` : les requêtes et les réponses de déconnexion du fournisseur d'identité, signées dans la requête
  ou à l'intérieur, vérifiées pour l'émetteur, la destination, les moments et la requête à laquelle elles répondent.
- `MetadataReader` : les métadonnées d'un fournisseur d'identité tirées d'un `EntityDescriptor` ou d'un
  `EntitiesDescriptor`, leur signature vérifiée quand des certificats sont de confiance, les services HTTPS lus par
  phil/url, les certificats de signature pour un renouvellement ; `MetadataLoader` : à partir de XML ou de son adresse,
  en cache, les métadonnées échues refusées ; `SafeHttpMetadataFetcher` par phil/safe-http ;
  `ServiceProviderMetadata` : les métadonnées du fournisseur de services.
- `AttributeMap` : les attributs de chaque `UserField`, avec des préréglages pour Microsoft Entra ID, Okta et les noms
  LDAP et eduPerson ; `SamlIdentity` : l'identifiant de nom, la session, les attributs et les champs mappés,
  `subject()`.
- `ReplayGuard` et `PendingRequests` : les ports des assertions acceptées et des requêtes qui attendent leur réponse,
  sur un pool PSR-6 (`CacheReplayGuard`, `CachePendingRequests`) ou en mémoire.
- `DbalReplayGuard` : les assertions acceptées dans une table d'une connexion Doctrine DBAL
  (`phil_saml_used_assertion` par défaut), indexées par le SHA-256 de l'émetteur et de l'identifiant, comparées octet
  par octet, l'échéance en UTC ; la première utilisation est une seule insertion atomique sur la clé primaire, refusée
  par la base de données pour un deuxième serveur, sans lecture avant elle ; `purge()` supprime les lignes échues,
  `configureSchema()` ajoute la table au schéma d'une migration ; `doctrine/dbal` suggéré.
- Des jeux de réponses ayant la forme de celles qu'envoient Microsoft Entra ID et Okta, signés et chiffrés avec des
  clés de test, et les attaques par enveloppement de signature, par modification, par commentaire, par clé étrangère,
  sans signature et par SHA-1 ; la cible de fuzz `saml-xml` ; le banc d'essai `ResponseBench`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
