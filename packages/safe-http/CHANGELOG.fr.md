<!-- phil-dev source-sha256=fa759f221c85deb16ad5c2ae9f2935c2725f9cb76c73ba1259f0a73dcb8ee531 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/safe-http` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.3-alpha.

### Ajouté

- `HtmlGuard::accepts()` dit si la page d'un autre site peut être donnée à l'analyseur HTML5 de PHP, avant de bâtir
  l'arbre : un seul passage sur ses balises compte la mémoire et les pas que l'arbre prendrait au plus, 64 Mio par
  défaut. Une page de 9 Kio qui laisse 250 éléments de mise en forme ouverts prend 180 Mio et tue le processus qui la
  lit ; 1 Mio d'éléments imbriqués ou d'attributs prend des minutes. Les paquets qui lisent les pages d'autres sites la
  consultent d'abord.

### Modifié

- `Retries` renvoie aussi une requête `OPTIONS` : elle est idempotente (RFC 9110 § 9.2.2), comme les autres méthodes
  reprises.

## 0.5.2-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

## 0.5.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-client` et `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-client`
  `CVE-2026-151740` (élevé), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/http-foundation`
  `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.5.0-alpha - 2026-12-15

### Sécurité

- Une redirection vers une autre origine ne porte plus les identifiants que le client décoré pose par défaut : ses
  en-têtes `Authorization` et `Cookie`, `auth_basic`, `auth_bearer` et `auth_ntlm` restent sur le schéma, l’hôte et le
  port de la première adresse, comme les en-têtes de la requête déjà (audit P-8). Le guide d’installation laisse
  `SafeHttpClient` construire son transport, plutôt que le `http_client` de l’application, qui peut poser des
  identifiants sur chaque requête.
- La résolution d’un hôte compte désormais dans la durée totale : chaque hôte est résolu par un `HostResolver` avant sa
  requête, avec le temps qui reste, son adresse est vérifiée contre les réseaux privés et épinglée pour la connexion, et
  une résolution qui épuise la durée totale met fin à la lecture avant toute connexion (audit P-18).

### Ajouté

- `HostResolver`, `SystemResolver` et l’argument `resolver` de `SafeHttpClient` : le résolveur du système par défaut, ou
  un résolveur qui s’arrête au délai qu’il reçoit.
- `FetchFailed::unresolved()`, levée quand un hôte ne se résout en aucune adresse.

### Modifié

- Un hôte qui ne se résout en aucune adresse lève `FetchFailed`, là où il levait `RefusedAddress`.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.4.0-alpha - 2026-12-11

### Ajouté

- `Retries` et l'argument `retries` de `SafeHttpClient` : une requête qui échoue repart, deux fois au plus, après une
  erreur de transport ou une réponse `429`, `502`, `503` ou `504`. Seules `GET`, `HEAD`, `PUT` et `DELETE` repartent,
  ou une requête qui porte une `Idempotency-Key`. L'attente est tirée au hasard jusqu'à un recul exponentiel, ou lue
  dans le `Retry-After` d'une `429` ou d'une `503`, en secondes ou en date ; une attente qui finirait après la durée
  totale de la lecture arrête les reprises, et la dernière réponse ou la dernière erreur est celle rendue. Désactivé par
  défaut.
- La cible de fuzzing `safe-http-retry-after` : tout `Retry-After` donne une attente finie à partir de 0 seconde, jamais
  une exception.
- L'argument `clock` de `SafeHttpClient`, une horloge de `symfony/clock` qui attend entre deux essais et date un
  `Retry-After`, et `random`, le `Randomizer` du recul.
- Un test qui vérifie que les redirections sont toujours suivies ici, chacune gardée et comptée dans les limites, quand
  le client que décore `SafeHttpClient` fixe son propre `max_redirects` : depuis Symfony 8.2.1,
  `NoPrivateNetworkHttpClient` suit jusqu'à ce nombre quand une requête n'en fixe aucun, et chaque requête de
  `SafeHttpClient` fixe `0`.
- Un test qui vérifie qu'un corps lu jusqu'à la marque d'arrêt de sa règle annule sa réponse, comme un corps qui dépasse
  les limites.

### Modifié

- `phil/safe-http` demande `symfony/clock`.
- L'alias de la branche `main` est `0.4.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.4 s'installent à côté de la branche principale.

## 0.3.0-alpha - 2026-12-08

### Ajouté

- `RequestBody::read($request, $maxBytes)` : le corps d'une requête qu'un autre site envoie — un webhook, une
  notification, un jeton poussé —, lu jusqu'à un plafond avant que rien ne le vérifie. Un `Content-Length` fait de
  chiffres qui annonce plus que le plafond est refusé avant qu'un octet soit lu, comparé comme du texte pour qu'aucune
  longueur ne soit trop longue ; le flux est ensuite lu jusqu'à un octet au-delà du plafond et pas plus loin, quoi qu'ait
  dit l'en-tête, absent, faux ou remplacé par un transfert découpé. Le plafond va de 1 octet à `Limits::MAX_BYTES`.
- `RequestBodyTooLarge`, avec le plafond que le corps a dépassé dans `$maxBytes` ; son message ne contient jamais un
  octet du corps.
- La cible de fuzzing `safe-http-request-body` : un plafond, un `Content-Length` et un corps quelconques donnent le corps
  lui-même ou `RequestBodyTooLarge`, jamais une autre exception.
- La lecture bornée du corps d'une requête, dans `doc/request-body.md`.

### Modifié

- L'alias de la branche `main` est `0.3.x-dev`, la version mineure qu'ouvre `RequestBody`, pour que les paquets qui
  exigent la 0.3 s'installent à côté de la branche principale.

### Sécurité

- Les messages de `FetchFailed`, `RefusedAddress`, `RefusedRedirect` et `TooManyRedirects`, et les adresses d'une
  erreur de transport qui y est ajoutée, montrent une adresse par sa seule origine, `/…` tenant lieu de ses
  informations d'utilisateur, de son chemin, de sa requête et de son fragment, là où ils gardaient son chemin : un
  flux privé de Google Agenda y porte une adresse courriel et un jeton. Exige `phil/url` 0.1.6-alpha, dont
  `ShownAddress` les montre ainsi ; les versions antérieures ne sont plus acceptées.

## 0.2.5-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.2.4-alpha - 2026-11-29

### Sécurité

- Les messages de `FetchFailed`, `RefusedAddress`, `RefusedRedirect` et `TooManyRedirects` montrent une adresse sans ses
  informations d'utilisateur (`…@`), sa requête ni son fragment (`?…`), là où un flux de calendrier, un lien signé ou un
  webhook garde son secret. Le message d'une erreur du transport est ajouté avec ses adresses montrées de la même façon,
  et cette erreur n'est plus l'exception précédente de `FetchFailed::transport()` et de
  `RefusedAddress::privateNetwork()` : le client HTTP y écrit l'adresse entière, qu'un journal ou un message en échec
  garderait.

## 0.2.3-alpha - 2026-11-27

### Sécurité

- Une redirection d'une adresse HTTPS vers une adresse HTTP est refusée avec `RefusedAddress::downgrade()`, quels que
  soient son statut (`301`, `302`, `303`, `307`, `308`) et son hôte : les en-têtes, le corps qu'une `307` ou une `308`
  envoie de nouveau, et la réponse voyageraient en clair, là où on peut les lire ou les changer. Une redirection de HTTP
  vers HTTPS, ou qui garde son schéma, est encore suivie.

## 0.2.2-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`symfony/http-client-contracts` 3.8, `symfony/service-contracts` 3.8).

## 0.2.1-alpha - 2026-11-15

### Ajouté

- `SafeHttpClient::send($method, $url, $headers, $body, $rule)` : une requête de n'importe quelle méthode, avec ses
  en-têtes et son corps, sous les gardes de `get()` — chaque adresse vérifiée, les réseaux privés refusés, le temps, les
  redirections et les octets de la réponse bornés. La méthode est faite de lettres seulement, mise en capitales ;
  `CONNECT` et `TRACE` sont refusées. Le nom d'un en-tête est un jeton, jamais fait de chiffres seulement, que PHP garde
  comme clé entière, jamais `Accept`, `User-Agent`, un en-tête de la connexion ou du découpage, ni un en-tête `Proxy-` ;
  sa valeur tient sur une ligne ; les en-têtes sont tenus à `maxHeaderBytes` et à `maxHeaders`, le corps à `maxBytes`.
  Seule une requête `GET`, `HEAD` ou `OPTIONS` sans corps suit les redirections ; les en-têtes donnés ne quittent jamais
  le schéma, l'hôte et le port de la première adresse. Aucun message ne nomme la valeur d'un en-tête.
- `InvalidRequest`, refusée avant toute requête, et `RefusedRedirect`, une redirection répondue à une requête qui n'en
  suit aucune.
- L'envoi d'une requête avec des en-têtes et un corps, ses redirections et ses identifiants, dans `doc/reading.md`.

### Corrigé

- `SafeResponse::mediaType()`, `mediaTypeOf()` et `charset()` lisent par classes ASCII : avec `LC_CTYPE` réglé à une
  locale UTF-8, PCRE prenait des octets hors ASCII pour des lettres et des espaces, et `text/h\xE9ml` était un type de
  média.

## 0.2.0-alpha - 2026-11-14

### Ajouté

- `Limits::$maxHeaderBytes`, 64 Kio par défaut, et `Limits::$maxHeaders`, 100 par défaut : les en-têtes d'une réponse,
  comptés comme le transport les rapporte et une fois de plus quand ils sont tous arrivés ; au-delà de l'une ou de
  l'autre limite, le transfert est interrompu et la lecture lance `FetchFailed`.
- `FetchFailed::headersTooLarge()`.
- Les bornes que chaque transport de Symfony HttpClient met de lui-même sur les en-têtes, dans `doc/reading.md`.

### Modifié

- Une réponse dont les en-têtes dépassent 64 Kio ou 100 en-têtes échoue désormais avec `FetchFailed::headersTooLarge()`,
  là où elle était lue ; relevez `Limits::$maxHeaderBytes` ou `Limits::$maxHeaders` pour la lire de nouveau.

### Corrigé

- Un morceau plus grand que les octets qui restent est coupé avant de rejoindre le corps : le corps gardé ne dépasse
  jamais `maxBytes`, alors qu'il pouvait le dépasser d'un morceau du transport. Le corps retourné et les erreurs ne
  changent pas.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `SafeHttpClient` : `get()` et `head()` derrière le `NoPrivateNetworkHttpClient` de Symfony, quel que soit le
  transport, les redirections suivies une à une et chacune vérifiée, le silence et la durée totale bornés à travers les
  redirections, le corps lu par morceaux jusqu'à ses octets ou une marque d'arrêt, aucun mandataire de l'environnement ;
  `resolve`, les adresses fixes encore vérifiées ; `reset()`.
- `Limits` : le silence, la durée totale, les octets, les redirections et le `User-Agent`, chacun borné.
- `ReadRule` : l'`Accept`, les types de médias dont le corps est lu et la marque d'arrêt ; `htmlHead()`.
- `SafeResponse` : l'adresse qui a répondu, les redirections, le statut, les en-têtes, le type de média, le jeu de
  caractères, le corps et s'il est complet.
- `AddressGuard` : une première adresse et une redirection lues par phil/url — une adresse HTTP ou HTTPS d'un nom
  d'hôte, aucune adresse IP, aucun identifiant —, une redirection résolue d'après l'adresse qui a répondu.
- `SafeHttpException`, `RefusedAddress`, `TooManyRedirects`, `FetchFailed` et `InvalidLimits`.
- La cible de fuzzing de la garde.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
