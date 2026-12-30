<!-- phil-dev source-sha256=c8d833299505daf4f2655cb01cbdccef05737deef15360ba99d5e8e01b75d391 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/licensing-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Corrigé

- `LicenseDeclaration::relicense()` avec une autre licence retire le texte de la licence : la page d'attribution montrait
  les conditions de la licence précédente sous le nom de la nouvelle. Appelez `includeLicenseText()` après, et non
  avant ; la vérification de conformité signale un texte que la nouvelle licence exige.

## 0.3.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.2](doc/fr/installation.md#mise-à-niveau-depuis-02). Sur PostgreSQL, il n'y a rien à exécuter.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.
- Les dépendances de développement acceptent `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.3.
- Les dépendances de développement prennent `phil/paged-media-bundle` 0.4, la version mineure publiée avec lui, et
  aucune plus ancienne.

### Sécurité

- Sur MySQL et MariaDB, l'œuvre `Ab3` n'est plus montrée, imprimée ni exportée sous la licence déclarée pour `aB3`, et
  peut avoir la sienne : `subject_type` et `subject_id` ne fixaient aucune collation, si bien qu'elles ignoraient la
  casse. `BinaryKeysListener` leur donne `utf8mb4_bin`.

## 0.2.2-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/paged-media-bundle` 0.3, `phil/structured-data` 0.2 et `phil/ujo` 0.3,
  les versions mineures publiées le 2026-12-18, et aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.
- Les dépendances de développement prennent `phil/paged-media` 0.2 et `phil/paged-media-bundle` 0.2, les versions
  mineures publiées le 2026-12-16, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Refuse `symfony/form`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/security-core` et
  `symfony/validator` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution quand l'application
  les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne
  sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ;
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.2.0-alpha - 2026-12-15

La table `phil_licensing_declaration` prend trois colonnes, que les migrations
de l'application ajoutent.

### Ajouté

- La réserve de fouille de textes et de données, entraînement d'IA compris (article 4 de la directive européenne
  2019/790) : `DataMining`, les termes du vocabulaire PLUS de la propriété IPTC « Data Mining », et
  `DataMiningReservation`, un terme avec l'adresse d'une politique TDM et d'autres contraintes en mots. Celle du site
  vient de la section `data_mining` ; une déclaration garde la sienne avec `reserveDataMining()`, dans les colonnes
  `data_mining`, `tdm_policy` et `data_mining_constraints`, et `DataMiningReservations` donne celle qui vaut pour une
  œuvre.
- Les en-têtes TDMRep `tdm-reservation` et `tdm-policy` (groupe communautaire du W3C, rapport final du 2024-05-10) sur
  la réponse dont la requête nomme son œuvre dans `_licensing_subject`, avec `symfony/http-kernel`.
- La fonction Twig `phil_licensing_tdm_meta()`, les éléments `<meta>` de TDMRep d'une œuvre ou du site.
- `DataMiningXmp`, le paquet XMP d'une image avec `plus:DataMining` et `plus:OtherConstraints`.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `twig/twig` 3.31,
  `symfony/translation-contracts` 3.8) et de chaque dépendance de développement (`doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `PhilLicensingBundle` et sa configuration `phil_licensing` : le dépôt, le gabarit de la page, l'impression —
  `strict`, désactivé par défaut, et `unlicensed_subjects` —, et les licences de l'application, chacune construite à la
  construction du conteneur pour qu'une licence que le catalogue refuse fasse échouer la construction ; le mappage
  Doctrine ajouté au début avec DoctrineBundle ; chaque intégration enregistrée seulement quand son paquet ou son bundle
  l'est.
- `Domain\Catalog\LicenseCatalog`, `Domain\ValueObject\License` et `Domain\Catalog\Requirement` : l'ORC License,
  Creative Commons Attribution 4.0, Attribution-ShareAlike 4.0, Attribution-NonCommercial 4.0,
  Attribution-NonCommercial-ShareAlike 4.0, Attribution-NoDerivatives 4.0 et Attribution-NonCommercial-NoDerivatives
  4.0, CC0 1.0, l'Open Game License 1.0a et des conditions sur mesure, avec leur adresse, leur référence, leur
  identifiant SPDX et leurs exigences, puis les licences de l'application ; `UnknownLicense`.
- `Domain\Model\LicenseDeclaration`, la licence d'un sujet par type et identifiant, son avis, le matériel réservé
  (*Reserved Material*), l'identité du produit (*Product Identity*), le contenu désigné et le texte de la licence, et
  ses attributions, dans la table `phil_licensing_declaration`, une par sujet, versionnée ;
  `Domain\ValueObject\SubjectReference`, `Domain\ValueObject\Attribution` et `Domain\Catalog\ResourceKind`, chaque
  texte borné et vérifié, chaque adresse lue par `phil/url` (informations d'utilisateur, adresses IP et `localhost`
  refusés, hôtes internationaux acceptés) ; `InvalidLicensing`.
- `Domain\Contract\LicenseDeclarationRepository`, `Infrastructure\Doctrine\DoctrineLicenseDeclarations` et
  `Domain\Contract\Licensable`.
- `Application\LicenseCompliance`, `Domain\ValueObject\ComplianceReport`, `Domain\ValueObject\Violation` et
  `Domain\Compliance\ViolationCode` : les déclarations que demande la licence de l'œuvre, et la mention, l'avis,
  l'énoncé des modifications et la licence de partage à l'identique que demande la licence de chaque ressource.
- `Application\ExportGuard`, `Application\Event\ExportChecking` et `Application\Exception\ExportBlocked` : la
  vérification qu'une application appelle avant une exportation, un sujet sans déclaration refusé, des écouteurs
  ajoutant leurs propres manquements ; `Infrastructure\Security\ExportVoter`, `PHIL_LICENSING_EXPORT`, chaque
  manquement un motif du vote.
- `Infrastructure\PagedMedia\GuardPrintedWork` : la garde d'exportation avant chaque impression de
  `phil/paged-media-bundle` qui nomme son œuvre, un sujet dont le type est déclaré sans licence imprimé sans
  vérification.
- L'impression stricte : `Infrastructure\PagedMedia\RequirePrintSubject` refuse une impression de
  `phil/paged-media-bundle` qui ne nomme aucune œuvre avec `Application\Exception\PrintSubjectRequired`, dont le message
  est traduisible.
- `Infrastructure\Form\AttributionType` et `AttributionTransformer` : la mention d'une ressource comme formulaire,
  chaque texte vérifié comme l'attribution le vérifie, les modifications exigées quand la licence de la ressource les
  demande, et la case « Aucune modification » qui les remplit.
- `Domain\Finder\LicenseFinder`, `LicenseChoices`, `Question`, `Modifications`, `Recommendation`, `CustomTerms` et
  `TermsClause` : l'arbre de décision qui trouve la licence d'une œuvre — du matériel en partage à l'identique imposant
  sa licence, sinon une licence Creative Commons 4.0, CC0 1.0 ou des conditions sur mesure rédigées à partir des
  réponses.
- `Infrastructure\Form\Finder\LicenseFinderType`, `LicenseFinderStepType` et `LicenseFinderData` : l'assistant de
  choix de licence comme formulaire en étapes sur le *form flow* de Symfony, sans JavaScript, les réponses gardées dans
  la session ; `Infrastructure\Translation\CustomTermsWriter`, le texte des conditions sur mesure ; le gabarit
  `finder/form.html.twig`, et `finder/recommendation.html.twig` par `phil_licensing_recommendation()`, à côté de
  `phil_licensing_terms()` dans `Infrastructure\Twig\FinderExtension`.
- `Application\AttributionPage` et `AttributedResource` : la licence, les déclarations, les ressources par sorte,
  chaque avis et chaque licence une seule fois.
- Le gabarit `attribution.html.twig`, un fragment HTML ; `Infrastructure\Twig\AttributionRenderer` et
  `Infrastructure\Twig\LicensingExtension` : `phil_licensing_attribution()`, `phil_licensing_page()`,
  `phil_licensing_license_name()` et `phil_licensing_violation()` ; `Infrastructure\Translation\LicenseNames` ; des
  traductions en anglais et en français.
- `Infrastructure\Ujo\AttributionDocument`, la page comme document UJO (Universal JSON Output), chaque texte échappé.
- `Infrastructure\StructuredData\LicenseStructuredData`, `license`, `copyrightNotice` et `isBasedOn` comme propriétés
  schema.org ou comme nœud.
- La recette Flex dans `recipe/0.1` : le bundle et `config/packages/phil_licensing.yaml`, avec la garde d'impression.
