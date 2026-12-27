<!-- phil-dev source-sha256=530e7e4aaa2d4563ed82a3777f289036689570a32dea484b6d222241e60c6279 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/error-tracking` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Un octet invalide d'un texte devient `U+FFFD` plutôt que `?`. Un groupe dont le message ou le fichier en contenait un
  change d'empreinte une fois, tout comme un groupe dont le message contenait une adresse courriel accentuée.

### Sécurité

- `Scrubber` filtre en entier une adresse courriel accentuée ou écrite dans un autre alphabet. `andré@example.net` et
  `joe@exämple.com` étaient gardées, et seule la fin d'`élodie@example.net` était filtrée. Les accents sont aussi lus
  quand JSON les échappe, quand une adresse web les encode et quand le texte n'est pas de l'UTF-8 valide. Les événements
  et les groupes déjà gardés contiennent ces adresses jusqu'à leur purge.

## 0.2.0-alpha - 2026-12-26

Voir [Mise à niveau](UPGRADE.fr.md).

### Ajouté

- `RequestSummary` prend les noms des en-têtes à garder en plus de `RequestSummary::DEFAULT_HEADERS`.
- `ErrorGroup::regressesOn()` dit si un événement ramène un groupe résolu.

### Modifié

- **Rupture** : `ErrorStore` a deux méthodes de plus. `addEvent()` compte un événement d'un groupe connu à partir de ce
  que tient le magasin, et `saveStatus()` écrit la seule décision d'une page d'administration.
- **Rupture** : `RequestSummary` ne garde que les en-têtes de `RequestSummary::DEFAULT_HEADERS` et ceux que nomme
  l'appelant. Les autres en-têtes n'apparaissent plus dans les événements.
- Les groupes des erreurs du navigateur dont les cadres contenaient l'adresse d'une page changent d'empreinte une fois.

### Corrigé

- Un groupe résolu ou ignoré pendant la capture d'un de ses événements revenait à son ancien statut. Deux événements
  simultanés ne perdent plus un compte et n'alertent plus deux fois de la même régression.
- Une étiquette qui vaut `NAN` ou l'infini est gardée comme son texte : aucun magasin ne pouvait l'écrire en JSON.

### Sécurité

- `Scrubber` filtre le fichier d'un cadre qui est une adresse, comme il filtre l'adresse de la requête. Le jeton d'un
  préfixe de chemin déclaré restait dans les cadres, le coupable et l'alerte d'une erreur levée par un script écrit
  dans la page. Les groupes déjà gardés contiennent ces jetons jusqu'à leur purge.
- Les en-têtes qu'ajoute un mandataire, un service d'accès ou un script ne sont plus gardés : `Fly-Client-IP`,
  `X-Azure-ClientIP`, `DO-Connecting-IP` et `X-Vercel-Forwarded-For` contenaient l'adresse brute du client,
  `Cf-Access-Jwt-Assertion`, `X-Goog-IAP-JWT-Assertion` et `X-Amzn-Oidc-Data` un jeton, `HX-Current-URL` et
  `X-Original-URL` l'adresse de la page. Le correctif de la 0.1.1-alpha ne couvrait que certains noms. Les événements
  déjà gardés les contiennent jusqu'à leur purge.
- `Scrubber` filtre comme une adresse un en-tête nommé qui contient une adresse ou un chemin, et filtre les noms qui
  contiennent `jwt`, `assertion`, `oidc`, `access-key` ou `access_key`.
- `Scrubber` filtre une adresse courriel dont le `@` est écrit `%40`.
- `Scrubber` filtre un secret écrit comme PHP écrit un tableau (`'password' => 'abc'`) ou en JSON échappé, et une valeur
  entre guillemets en entier : ce qui suivait sa première espace était gardé.

## 0.1.3-alpha - 2026-12-15

### Modifié

- `RequestSummary::anonymized()` est documentée comme une technique, pas un statut : l'adresse qu'elle garde, à côté de
  l'heure, de la route et des en-têtes d'un événement, reste un renseignement personnel.

### Sécurité

- `Scrubber` filtre toute l'identification d'une adresse, avec ou sans mot de passe, jusqu'au dernier `@` de son
  autorité : un jeton seul dans le nom d'utilisateur (`https://ghp_token@localhost/`), ou un jeton aux caractères
  qu'une adresse courriel ne prend pas (`https://t~k!n@example.com/`), restait dans le message, l'adresse et les
  en-têtes d'un événement, donc dans le stockage et sur les pages qui l'affichent.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/ip-anonymizer` 0.1.1-alpha, qui ne laisse plus passer l'adresse IPv4 d'un client par une adresse 6to4,
  Teredo ou NAT64 ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-20

### Corrigé

- `RequestSummary` écarte les en-têtes par lesquels les mandataires transmettent l'adresse brute du client —
  `Forwarded`, `X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP`, `True-Client-IP`, `X-Client-IP` et les autres de
  `CLIENT_ADDRESS_HEADERS` —, qui gardaient l'adresse que tronque `anonymized()`.
- `Scrubber` filtre les en-têtes `Referer` et `Origin` comme des adresses, chaque valeur de leur requête filtrée et
  leur fragment écarté, là où il ne filtrait que leurs paires sensibles.
- `Scrubber` prend des préfixes de chemin à jeton, comme `/reset-password/reset/`, et filtre le segment qui suit chacun
  dans l'adresse de la requête, dans `Referer` et dans `Origin` ; un jeton dans le chemin survivait au filtrage de la
  requête. Un préfixe mal formé lance `InvalidOption`.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `ErrorEvent` : un identifiant, un instant, une `Source`, une `Severity`, une chaîne d'`ExceptionRecord` avec leurs
  `Frame`, une version, un environnement, un `RequestSummary` et des étiquettes, chaque texte borné ; `title()`,
  `culprit()`, `with()`, `toArray()` et `fromArray()`.
- `Frame` : un fichier relatif au projet, une ligne, une fonction dont les chemins et les lignes des fermetures et des
  classes anonymes sont retirés, si elle appartient à l'application ; les arguments d'un appel ne sont jamais gardés.
- `RequestSummary` : la méthode, l'adresse, la route et les en-têtes par nom en minuscules, bornés ; `anonymized()` ne
  garde l'adresse du client que telle que la laisse une stratégie de `phil/ip-anonymizer`.
- `EventFactory` : des événements tirés d'un *throwable* et de ses précédents, ou d'un message et de cadres de pile,
  datés par une horloge PSR-20, marqués de la version et de l'environnement, les chaînes et les traces bornées.
- `MessageNormalizer` et `Fingerprinter` : le SHA-256 du type de chaque exception, de son message sans ses valeurs
  variables, et du fichier et de la fonction de ses dix premiers cadres de l'application.
- `Scrubber` : les en-têtes et les étiquettes sensibles, chaque valeur de la requête, les adresses courriel, les
  identifiants d'une adresse, les jetons `Bearer` et `Basic` et les paires `name=value` sensibles filtrés ; des champs
  de l'application ajoutés par nom.
- `Sampler`, une part des événements tirée au hasard ; `CaptureThrottle`, le port qui borne les événements d'une clé.
- `GroupStatus`, `Occurrence` et `ErrorGroup` : ouvert, résolu sur la dernière version vue, ignoré, en régression quand
  il est vu sur une autre version ; les premiers événements et les régressions déclenchent une alerte.
- `ErrorStore` et `GroupAlerter`, les ports des groupes et des alertes ; `ErrorTracker` et sa `Capture`.
- `ErrorTrackingException`, implémentée par `InvalidEvent` et `InvalidOption`.
- Les bancs d'essai de l'empreinte, du normalisateur et du filtre.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
