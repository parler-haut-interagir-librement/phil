<!-- phil-dev source-sha256=d2eb1ae76de436ec2c5bb47e4f34168871d63ea57adc5080925383846609f3eb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/embed-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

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
