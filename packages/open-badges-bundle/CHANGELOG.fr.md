<!-- phil-dev source-sha256=43a1c51ea79ee9507f518e1fbcaf00f53be5cf407d1139b2feab130043faac3e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/open-badges-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/open-badges.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- L'option `public_origin`, l'adresse canonique du site dans les URL que signent les attestations ; par défaut,
  l'origine d'`issuer.id`. `Infrastructure\Routing\PublicOrigin` les génère.
- `CheckResult::$message` et `$parameters`, la clé de traduction d'un refus de la page de vérification et ses
  paramètres. Un gabarit qui remplace la page et affiche `result.reason` garde le texte anglais.

### Modifié

- `StatusListUrls` et l'`id` des listes d'état servies nomment l'adresse canonique du site au lieu de l'hôte de la
  requête. Si des attestations ont été signées à une autre adresse du site, réglez `public_origin` sur elle : un
  vérificateur peut exiger que l'`id` de la liste soit l'URL écrite dans l'attestation.
- Les dépendances de développement acceptent `phil/rate-limit-bundle` 0.4, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.3.3.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Corrigé

- La page de vérification dit en français, sur une page française, que rien n'a été donné, que l'image ne contient
  aucune attestation, ou qu'un fichier ou un texte est trop grand : ces quatre refus étaient toujours en anglais.

### Sécurité

- L'adresse de la liste d'état signée dans une attestation ne vient plus de l'en-tête `Host` de la requête. Sur un site
  qui ne règle pas `framework.trusted_hosts`, un hôte falsifié était signé dans l'attestation, dont la révocation était
  ensuite lue à cette adresse.
- Exige `phil/open-badges` 0.7.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées. La page de vérification et le vérificateur refusent un document sécurisé par une preuve Data Integrity dont
  les clés pourraient dire autre chose que ce que son émetteur a signé : un contexte écrit dans le document, `@id` à
  côté d'`id`, ou une propriété connue sous son IRI complet, qui montrait comme valide un badge révoqué. Les
  [notes de mise à niveau](UPGRADE.fr.md) donnent les étapes pour une application qui a ses propres termes.

## 0.1.11-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.10-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Exige `phil/open-badges` 0.6.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.9-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/open-badges` 0.5.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.8-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.7-alpha - 2026-12-08

### Sécurité

- Exige `phil/open-badges` 0.5.0-alpha, qui exige `web-token/jwt-library` 4.3.1 ou plus récent, la version qui corrige
  trois avis ; les versions antérieures ne sont plus acceptées.

### Modifié

- `key.algorithm` accepte `Ed25519`, sa nouvelle valeur par défaut, ou `RS256` ; `EdDSA`, le nom que la RFC 9864
  déclare obsolète, est toujours lu comme `Ed25519`, pour que les configurations existantes continuent de fonctionner.
  Avec `phil/open-badges` 0.5.0-alpha, la clé Ed25519 de l'émetteur signe ses jetons avec l'`alg` `Ed25519`, et le jeu
  de clés la publie avec cet `alg`. Les preuves Data Integrity demandent une clé Ed25519.
- Exige `phil/safe-http` 0.3.0-alpha et `phil/url` 0.1.6-alpha, publiées en même temps que cette version ; les versions
  antérieures ne sont plus acceptées.

## 0.1.6-alpha - 2026-12-01

### Modifié

- Les dépendances de développement exigent `phil/rate-limit-bundle` 0.2, dont l'écouteur lit toujours la valeur par
  défaut de route `_rate_limit` que fixe la page de vérification.

### Sécurité

- Exige `phil/open-badges` 0.4.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.5-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.4-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`twig/twig` 3.31, `phil/open-badges` 0.4, `phil/safe-http`
  0.2, `symfony/cache-contracts` 3.8).

## 0.1.3-alpha - 2026-11-18

### Modifié

- Il accepte `phil/open-badges` 0.4 à côté de 0.2 et 0.3.

### Sécurité

- `RemoteVerificationMethods` ne lit le profil d'un émetteur que lorsque l'adresse où il aboutit, après ses
  redirections, est encore en HTTPS : une redirection vers du HTTP simple laissait n'importe qui sur le réseau
  substituer le profil et ses clés.

## 0.1.2-alpha - 2026-11-17

### Modifié

- Il accepte `phil/open-badges` 0.3 à côté de 0.2.

## 0.1.1-alpha - 2026-11-15

### Modifié

- `phil/open-badges` 0.2 exigé : la clé de l'émetteur signe et les clés des autres émetteurs vérifient par
  `web-token/jwt-library` ; la configuration, les services et les routes sont les mêmes.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- La configuration `phil_open_badges` : le profil de l'émetteur, vérifié à la construction du conteneur ; sa clé, un
  germe Ed25519 ou une clé RSA en PEM lue dans un secret à la première utilisation ; la façon dont ses attestations sont
  sécurisées ; les clés de confiance des autres émetteurs ; les listes d'état ; la page de vérification ; la lecture des
  profils des autres émetteurs. Enregistré sans son émetteur ni sa clé, le bundle arrête la construction et nomme les
  options manquantes ; les adresses de l'émetteur sont lues par `phil/url`, `localhost` refusé sauf si
  `allow_localhost` est vrai.
- Les services de `phil/open-badges`, configurés : l'émetteur, son signataire, `CredentialIssuer`,
  `EndorsementIssuer`, `ClrIssuer`, `StatusListIssuer`, `JwtSigner`, `EddsaRdfc2022` avec les contextes JSON-LD que
  l'application fournit comme fichiers (`contexts`), les méthodes de vérification et `CredentialVerifier`.
- `Securing` : les attestations de l'émetteur sécurisées comme JSON Web Tokens ou avec des preuves `eddsa-rdfc-2022`,
  selon la configuration, avec la méthode de vérification de l'émetteur `<issuer id>#key-1`, chacune retournée comme
  une `SecuredCredential` qui porte son contenu et son type de média.
- `StatusLists`, le port des listes d'état de l'application, et `StatusListContent` ; `StatusListUrls`, l'entrée que
  porte une attestation révocable et la liste vers laquelle pointe une entrée, son chemin lu par `phil/url`,
  `localhost` refusé sauf si `allow_localhost` est vrai, et l'URL entière comparée à celle de la route.
- Les routes du profil de l'émetteur avec son Multikey, de son JSON Web Key Set, et de chaque liste d'état comme
  `BitstringStatusListCredential` sécurisée, toutes pouvant être mises en cache et ouvertes aux autres origines.
- La page de vérification : une attestation collée ou une image PNG ou SVG cuite, vérifiée pour sa preuve, sa période,
  son état dans les listes de l'application et, si elle est donnée, l'identité de son destinataire ; un `422` quand
  elle ne tient pas ; sa mise en page configurable ; en anglais et en français ; ses vérifications comptées contre un
  limiteur de `phil/rate-limit-bundle` nommé par `verification.rate_limit`, un limiteur que ce bundle ne déclare pas
  arrêtant la construction.
- `RemoteVerificationMethods`, activé par `remote_issuers` : les clés des émetteurs que l'application ne configure pas,
  lues par `phil/safe-http` — hôtes HTTPS publics seulement, redirections vérifiées, temps et octets bornés — dans le
  profil à leur identifiant HTTPS ou, pour un `did:web`, dans le document DID à l'adresse que donne `DidWeb` de
  `phil/open-badges`, le document ne tenant
  que lorsque son `id` est cet identifiant ; les clés gardées sont celles de sa `verificationMethod` qu'il contrôle et
  affirme, au plus 20 : Ed25519 comme `Multikey` ou `JsonWebKey`, RSA comme `JsonWebKey` lue par `RsaKey::fromJwk()`,
  une clé avec un membre privé laissée de côté, pour que
  les jetons `EdDSA` et `RS256` et les documents `eddsa-rdfc-2022` des autres émetteurs se vérifient ; les clés, ou le
  refus, mis en cache pour une durée bornée dans le bassin de l'application ; une liste facultative d'émetteurs de
  confiance, HTTPS ou `did:web` ; un refus clair quand le document ne peut pas être lu ; les vérifications de la page
  de vérification toujours comptées par son limiteur.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec l'état des tests de conformité de
  1EdTech et la façon de vérifier une attestation aujourd'hui.
- La cible de fuzz `issuer-profile`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
