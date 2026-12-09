<!-- phil-dev source-sha256=e1d11f6eb5efdccd3023f65300bcd97a8364a4408c803c5cdc0dc8098f4fa2bc -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ip-anonymizer` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

Documentation seulement.

### Modifié

- Les stratégies sont présentées comme des techniques, au sens de l'article 6 du *Règlement sur l'anonymisation des
  renseignements personnels* du Québec, pas comme un statut : une adresse tronquée ou une empreinte gardée à côté de
  l'heure, de l'agent utilisateur ou d'un compte peut être rapprochée d'autres données, et reste un renseignement
  personnel. Voir [Des techniques, pas un statut](doc/fr/strategies.md#des-techniques-pas-un-statut).
- L'adresse à anonymiser n'est jamais lue dans un en-tête `X-Forwarded-For` brut, et la période de `ForgottenSalt`
  couvre les rotations de l'heure au mois des outils de mesure d'audience.

## 0.1.1-alpha - 2026-12-08

### Ajouté

- `AddressScope::Amt`, les relais anycast d'Automatic Multicast Tunneling (`192.52.193.0/24`, `2001:3::/32`), et
  `AddressScope::As112`, les puits anycast d'AS112 (`192.31.196.0/24`, `192.175.48.0/24`, `2001:4:112::/48`,
  `2620:4f:8000::/48`).

### Modifié

- L'anycast obsolète des relais 6to4 `192.88.99.0/24` est `reserved` ; une adresse 6to4 (`2002::/16`) ou Teredo
  (`2001::/32`) a la portée de l'adresse IPv4 de son client. Les portées suivent les registres d'adresses à usage
  spécial de l'IANA tels que mis à jour le 2025-10-09.

### Sécurité

- `Truncation` et `NetworkGeneralisation` ne laissent plus passer l'adresse IPv4 du client par une adresse IPv6 qui la
  porte : une adresse 6to4 garde au plus `16 + ipv4Prefix` bits — son /48 contenait l'adresse IPv4 entière, plus que le
  /24 IPv4 —, une adresse Teredo au plus les 64 bits de son serveur, et une adresse du préfixe NAT64 `64:ff9b::/96` au
  plus `96 + ipv4Prefix` bits.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `IpAddress` et `IpFamily` : une adresse IPv4 ou IPv6 sous forme de ses octets, lue par `parse()`, `tryParse()` et
  `fromBytes()` — le texte vérifié avant `inet_pton()`, au plus 45 caractères de chiffres hexadécimaux, de `:` et de
  `.`, sans indice de zone ni partie pointée avec un zéro de tête —, une adresse IPv4 mappée lue comme son adresse
  IPv4, et le texte RFC 5952 écrit de la même façon sur chaque plateforme.
- `IpNetwork` : le réseau d'une longueur de préfixe qui contient une adresse, la notation CIDR lue strictement avec les
  bits d'hôte à zéro, `contains()` et `equals()`.
- `IpAnonymizer`, `IpTransformer`, `SaltProvider`, `ExpiringSaltStore` et `NetworkLabeller`, les contrats des
  stratégies, des étapes sur les adresses, des sels, du magasin partagé de sels aléatoires et des réseaux étiquetés.
- `Truncation` : les bits d'hôte mis à zéro au-delà d'un préfixe de chaque famille, /24 et /48 par défaut.
- `Salt`, de 16 à 64 octets secrets avec un identifiant, caviardé des *dumps* ; `ForgottenSalt`, un sel aléatoire par
  période d'une horloge PSR-20, quotidien en UTC par défaut, réclamé dans un `ExpiringSaltStore` pour ce qui reste de la
  période, pour que personne ne puisse relier deux périodes ; `FixedSalt` ; `RotatingSalt`, le sel facultatif par
  période dérivé d'une clé maîtresse de 32 octets par `sodium_crypto_kdf_derive_from_key()`.
- `KeyedHash` et `IpDigest` : le condensé BLAKE2b d'une adresse sous la clé du sel courant, de 16 à 64 octets, écrit
  `<salt id>:<hex digest>`.
- `NetworkGeneralisation` : le réseau d'une adresse en notation CIDR.
- `AddressScope`, `ScopeClassifier` et `ScopeGeneralisation` : la portée à usage spécial d'une adresse d'après les
  registres de l'IANA.
- `NetworkLabels` et `LabelGeneralisation` : l'étiquette du plus long préfixe d'une table qu'écrit l'application,
  cherchée en au plus une recherche par hachage par longueur de préfixe, sinon une stratégie de repli.
- `Pipeline` et `PerFamily` : des transformateurs avant une stratégie, et une stratégie par famille.
- `IpAnonymizerException`, implémentée par `InvalidIpAddress`, `InvalidNetwork`, `InvalidSalt` et `InvalidOption`,
  dont les messages ne répètent jamais une adresse.
- Les cibles de fuzz des lecteurs d'adresses et de réseaux, avec leurs germes.
- Le banc d'essai de l'analyse, du formatage, de chaque stratégie et d'une recherche dans un millier de réseaux
  étiquetés.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
