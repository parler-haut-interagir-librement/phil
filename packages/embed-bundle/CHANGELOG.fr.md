<!-- phil-dev source-sha256=071b9f9475a5e15d27537f728d5791a4c922b0a1c43839480dd76252ea26f121 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/embed-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.8-alpha.

### Modifié

- La documentation montre le lien simple à offrir à côté du code, pour un forum qui retire `<phil-embed>`.

### Corrigé

- `<phil-embed>` remontre son lien quand on le retire de la page puis qu'on l'y remet, ou quand on le copie comme le
  fait Turbo : si le nouveau cadre ne répondait pas, il ne restait rien à suivre.

## 0.1.7-alpha - 2026-12-26

### Corrigé

- Une première clé dont l'identifiant n'a que des chiffres, comme le `1` de la recette et du README, signe les jetons :
  chaque page du site répondait 500. Les configurations existantes n'ont rien à changer.

### Sécurité

- Avec `phil/browser-security-bundle`, un jeton valide laissait n'importe quel site encadrer la page lorsqu'aucune
  politique de sécurité du contenu n'était appliquée : une politique seulement observée, aucune politique, une route qui
  la désactive, ou une politique qu'un contrôleur écrit sans `frame-ancestors`. La réponse porte maintenant aussi un
  en-tête `Content-Security-Policy` qui lui est propre, avec `frame-ancestors` seulement : l'origine du jeton, ou
  `'none'` pour un jeton refusé. Une réponse peut donc envoyer deux de ces en-têtes, que le navigateur applique tous les
  deux.

## 0.1.6-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.5-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.4-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/browser-security-bundle` 0.3, la version mineure publiée le
  2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.3-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-25

### Modifié

- `SigningKey` garde sa clé dans `$bytes`, et `SigningKey::of()` nomme son deuxième paramètre `$bytes` : le code qui
  lit `$key->secret` lit `$key->bytes`. La configuration garde `keys[].secret`.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Les dépendances de développement acceptent `phil/browser-security-bundle` 0.2, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31).

### Sécurité

- La recette Flex écrivait dans `.env` une valeur d'exemple de `EMBED_KEY` assez longue pour passer la règle des 32
  octets : un site qui la gardait signait ses jetons d'intégration avec un secret connu de tous. La recette écrit la
  variable vide, avec un commentaire sur la façon de la remplir, et `SigningKey::of()` refuse un secret qui commence
  par `change-me` ou `changeme`, comme il refuse un secret de moins de 32 octets.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- Les intégrations déclarées dans la configuration : leurs origines permises, leurs thèmes, leur thème par défaut, la
  durée de vie de leurs jetons.
- `Origin` : une origine lue par `phil/url`, sans chemin, ni requête, ni fragment, `localhost` seulement quand il est
  permis.
- `EmbedTokenCodec` : des jetons `pe1.hs256.<key>.<claims>.<signature>`, le format et l'algorithme nommés et signés,
  une liste ordonnée de clés — la première signe, toutes vérifient —, bornés et comparés en temps constant.
- `EmbedTokens` : un jeton émis pour une seule origine, relu dans le contexte d'une requête, le thème de la page, du
  jeton ou par défaut.
- `EmbedRequestListener` : la page d'une intégration, par la valeur par défaut `_embed` de sa route ou par
  `#[Embeddable]`, encadrable par la seule origine du jeton, par aucune pour un jeton non valide, intacte sans jeton.
- `FramingPolicy`, avec `BrowserSecurityFraming` par `phil/browser-security-bundle`, choisie une fois tous les bundles
  chargés, et `HeaderFraming` dans un en-tête qui lui est propre.
- `EmbedMessage` : la référence du protocole du cadre, ses jeux de données partagés avec le JavaScript.
- `<phil-embed>` : le cadre à la hauteur de son contenu, le thème qui lui est envoyé, les messages lus de son cadre et
  de son origine seulement, le lien gardé sans JavaScript ou quand le cadre est refusé.
- Le contrôleur `frame` : la disponibilité, la hauteur et le thème à l'intérieur du cadre, envoyés à l'origine du jeton
  et lus d'elle seulement.
- `EmbedCodes`, `phil_embed_code()` et `phil:embed:token` : le code que colle un partenaire, et un jeton tiré de la
  console.
- `EmbedScriptController` : l'élément et le module du protocole sous des adresses stables, lisibles entre origines.
- `RemoteCommentThreads` : le port des commentaires portés par le forum d'un autre site.
- Des cibles de fuzz pour le décodeur de jetons et le protocole du cadre.
- La recette Flex dans `recipe/0.1` : le bundle, une clé tirée de l'environnement et la route du script.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
