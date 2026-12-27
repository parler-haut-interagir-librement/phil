<!-- phil-dev source-sha256=bc0bb0eeecafb9597c801b4ec965bfac454afaf882350b9a1b4bd20d22ee200f -->
# Assainissement

`ErrorTracker` remet chaque événement au `Scrubber` avant que l'empreinte, le magasin ou l'alerteur ne le voient.

## Ce qui est filtré

| Où | Quoi | Gardé comme |
|---|---|---|
| En-têtes et étiquettes | un nom sensible | le nom, avec `[Filtered]` |
| L'adresse de la requête | chaque valeur de la chaîne de requête, quel que soit son nom | `name=[Filtered]` |
| L'adresse de la requête | le fragment | retiré |
| L'adresse de la requête, `Referer`, `Origin` | le segment qui suit un préfixe de chemin à jeton déclaré | `[Filtered]` |
| `Referer`, `Origin` | chaque valeur de la chaîne de requête, et le fragment | comme pour l'adresse de la requête |
| Tout autre en-tête dont la valeur est une adresse ou un chemin | comme pour l'adresse de la requête | comme pour l'adresse de la requête |
| Le fichier d'un cadre qui est une adresse `http` ou `https` | comme pour l'adresse de la requête | comme pour l'adresse de la requête |
| Chaque texte | une adresse courriel, dans tout alphabet, écrite avec `@` ou `%40`, ses accents tels quels, échappés par JSON ou encodés | `[email]` |
| Chaque texte | les identifiants de connexion d'une adresse, avec ou sans mot de passe, jusqu'au dernier `@` de son autorité : `scheme://user:password@`, `scheme://token@` | `scheme://[Filtered]@` |
| Chaque texte | un identifiant de connexion `Bearer`, `Basic` ou `Token` | `Bearer [Filtered]` |
| Chaque texte | la valeur d'une paire au nom sensible : `name=value`, `name: value`, `'name' => 'value'`, JSON, échappé ou non ; une valeur entre guillemets en entier | `name=[Filtered]` |

Les textes sont les messages, les valeurs des autres en-têtes et étiquettes, et le chemin de l'adresse. Les cadres
des fichiers sont laissés tels quels : ils contiennent des chemins et des noms de fonctions, jamais d'arguments. Un
script écrit dans une page a cette page pour fichier : le cadre d'une erreur du navigateur peut donc contenir l'adresse
de la page. Il est filtré comme une adresse, avant l'empreinte, et deux visiteurs aux jetons différents tombent dans le
même groupe.

Une adresse courriel commence là où commencent les lettres qui la touchent : dans une langue écrite sans espaces, les
mots qui la précèdent sont filtrés avec elle.

Un nom est sensible quand il contient, sans égard à la casse, l'un de `pass`, `secret`, `token`, `jwt`, `api-key`,
`api_key`, `apikey`, `access-key`, `access_key`, `auth`, `oidc`, `assertion`, `credential`, `session`, `cookie`, `csrf`,
`xsrf`, `private-key`, `private_key`, `signature`, `card`, `cvv`, `iban`, `ssn`. `Authorization`, `Cookie`,
`Set-Cookie`, `X-Api-Key`, `X-Csrf-Token` et `user_password` sont filtrés ; un nom comme `author` l'est aussi, par
prudence.

## Champs de l'application

```php
use Phil\ErrorTracking\Scrubber;

$scrubber = new Scrubber(['birth_date', 'x-tenant-secret']);
```

Chaque champ est reconnu comme les valeurs par défaut, en tant que partie d'un nom, sans égard à la casse.

## Jetons dans le chemin

Un jeton dans le chemin, comme celui de `/reset-password/reset/{token}`, survit au filtrage de la chaîne de requête.
Les routes qui en portent un sont déclarées, par le préfixe que le jeton suit :

```php
use Phil\ErrorTracking\Scrubber;

$scrubber = new Scrubber([], ['/reset-password/reset/', '/invitation/']);

$scrubber->url('https://example.com/reset-password/reset/a1b2c3?lang=fr');
// https://example.com/reset-password/reset/[Filtered]?lang=[Filtered]
```

- Un préfixe est un ou plusieurs segments de chemin entre barres obliques. Tout le reste (`reset`, `/reset`,
  `shop/reset/`) lève `InvalidOption`.
- Un préfixe n'est reconnu qu'au début du chemin, après le schéma et l'hôte, sans égard à la casse :
  `/shop/reset-password/reset/x` n'est pas sous `/reset-password/reset/`.
- Quand un préfixe déclaré en commence un autre (`/p/` et `/p/x/`), le segment qui suit chacun est filtré :
  `/p/x/abc` devient `/p/[Filtered]/[Filtered]`.
- L'adresse de la requête, `Referer`, `Origin`, tout autre en-tête qui contient une adresse ou un chemin et le fichier
  d'un cadre qui est une adresse sont filtrés ainsi ; un message ne l'est pas, étant du texte libre.

## Les en-têtes

`RequestSummary` ne garde que les en-têtes de `RequestSummary::DEFAULT_HEADERS` : `Accept`, `Accept-Language`,
`Content-Length`, `Content-Type`, `Host`, `Origin`, `Referer`, `User-Agent` et `X-Requested-With`. Tous les autres sont
retirés : un mandataire, un service d'accès ou un script peut ajouter des jetons et des adresses sous n'importe quel
nom. L'appelant nomme les autres qu'il veut garder, que l'assainisseur filtre ensuite :

```php
use Phil\ErrorTracking\RequestSummary;

$summary = RequestSummary::anonymized($method, $url, $route, $headers, $clientAddress, $anonymizer, ['X-Request-Id']);
```

## L'adresse du client

L'assainisseur ne voit jamais d'adresse brute : `RequestSummary::anonymized()` l'a déjà transformée en ce que garde
une stratégie de `phil/ip-anonymizer`, soit une adresse tronquée, une empreinte à clé ou un réseau. Les en-têtes par
lesquels les mandataires transmettent l'adresse brute, soit `Forwarded`, `X-Forwarded-For`, `X-Real-IP`,
`CF-Connecting-IP`, `True-Client-IP`, `X-Client-IP` et les autres de `RequestSummary::CLIENT_ADDRESS_HEADERS`, ne lui
parviennent pas non plus : `RequestSummary` les retire, même quand l'appelant les nomme.

Les textes ne sont pas fouillés à la recherche d'adresses : un message qui cite l'adresse d'un serveur, comme une base
de données qui ne répond pas, la garde.

## Ce que l'assainisseur ne peut pas savoir

Un message qui contient en toutes lettres un nom, une adresse postale ou un identifiant de l'application le garde,
au-delà des motifs ci-dessus. Les messages que l'application écrit elle-même sont l'endroit où laisser de côté les
renseignements personnels.
