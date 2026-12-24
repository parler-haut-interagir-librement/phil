<!-- phil-dev source-sha256=d6fd7df502ac5cb2e774f014ae15757800b4dc431a5e46ea372dfbe06b2b2a09 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/structured-data-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Sécurité

- Refuse `phil/social-cards` avant la 0.1.4-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Sécurité

- `PageStructuredData::describe()` ajoute les nœuds d'une fiche tirés de sa révision approuvée, par `ApprovedRevision`
  de phil/structured-data : un brouillon n'atteint jamais le JSON-LD d'une page. `preview()` marque une page qui
  prévisualise un brouillon : elle n'imprime aucune donnée structurée, quoi qu'aient ajouté ses parties.

### Ajouté

- `phil:structured-data:check` fait suivre chaque problème d'une règle tirée de Google de l'adresse de la page de
  Google ; son rapport JSON la donne dans `documentation`.

### Modifié

- Exige `phil/structured-data` 0.1.2, pour `ApprovedRevision`.
- Accepte `phil/structured-data` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.2.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/browser-security-bundle` 0.3, la version mineure publiée le
  2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/structured-data` 0.1.1-alpha, qui lit une propriété d'adresse comme le fait un navigateur, pour qu'un nom
  d'utilisateur ne passe plus pour l'hôte ; les versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-27

### Modifié

- `ContentSecurityPolicyNonce` ne donne aucun nonce quand chaque politique qu'envoie phil/browser-security-bundle est
  déclarée avec `nonces: false` : le `ScriptNonceProvider` suivant est interrogé, et l'élément script d'une page servie
  sous une telle politique ne porte aucun attribut `nonce`.
- Les dépendances de développement acceptent `phil/browser-security-bundle` 0.2, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige la dernière mineure de chaque dépendance (`symfony/service-contracts` 3.8), et de chaque dépendance de
  développement (`twig/twig` 3.31, `symfony/http-client-contracts` 3.8).
- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- L'option `allow_localhost`, `false` par défaut, aussi le paramètre de conteneur
  `phil_structured_data.allow_localhost` : `true`, en développement et en test, permet aux fabriques de `Schema`
  (réglées au démarrage du bundle), aux nœuds de la configuration construits avec le conteneur, à ses adresses, et au
  validateur de `phil:structured-data:check` d'accepter une adresse sur `localhost` ou sous `.localhost`.
- Les adresses de la configuration lues par `phil/url` : une adresse avec un nom d'utilisateur ou un mot de passe, ou
  sur une adresse IP, est refusée, et un hôte international accepté.
- `PageStructuredData`, le `NodeCollector` de la page courante : les nœuds ajoutés par les contrôleurs, les gabarits et
  les paquets, ceux des fournisseurs et des écouteurs de `CollectStructuredData` interrogés une fois par page, gardés
  par la requête principale pour qu'un fragment ajoute à sa page, remis à zéro par le noyau entre les requêtes ;
  `about()`, `indexing()` et `isPrintable()`, la portée des enregistrements que montre la page et de l'`Indexing` que
  porte sa requête, lue de phil/indexing-consent.
- `StructuredDataProvider`, autoconfiguré, exécuté après les nœuds de la configuration ; `PageContext`, les adresses,
  la langue et la requête de la page, avec ses identifiants stables ; l'événement `CollectStructuredData`.
- `DefaultNodes` : le site comme `WebSite` avec sa recherche, son propriétaire comme `Organization` ou l'une de ses
  sortes avec son adresse et ses profils, et chaque page comme `WebPage` faisant partie du site, construits par
  `Schema` une fois à la construction du conteneur.
- `MenuBreadcrumbProvider` : le fil d'Ariane d'un menu de phil/menu-bundle comme `BreadcrumbList` de la page,
  construit par `Schema`, auquel renvoie sa `WebPage`.
- `PageShareMetadata` : le titre, la description et l'image de phil/social-cards-bundle lus du graphe de la page, dont
  les fournisseurs sont interrogés une seule fois.
- `StructuredDataExtension` : les fonctions Twig `structured_data()`, un élément script avec le nonce donné ou celui
  d'un `ScriptNonceProvider`, rien pour une page qui montre un enregistrement retiré des moteurs de recherche,
  `structured_data_add()` et `structured_data_about()` ; `RequestAttributeNonce`, le nonce gardé par un attribut de la
  requête ; `ContentSecurityPolicyNonce`, le nonce de script de la politique de phil/browser-security-bundle.
- `CheckStructuredDataCommand`, `phil:structured-data:check` : le JSON-LD d'une page à son adresse ou dans un fichier,
  borné en taille et en temps, rapporté en texte ou en JSON, qui échoue sur une erreur ou, avec `--strict`, sur un
  avertissement.
- `PhilStructuredDataBundle`, alias d'extension `phil_structured_data`, clés `base_url`, `language`,
  `request_language`, `website`, `organization`, `web_page`, `breadcrumb`, `nonce` (`request_attribute`,
  `content_security_policy`) et `check`, chaque adresse, langue et nœud de la configuration vérifiés à la construction
  du conteneur.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
