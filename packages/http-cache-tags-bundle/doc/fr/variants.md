<!-- phil-dev source-sha256=9849136fab9f73d0bc99f041c655fd1420aec38828e1a43eb6805bd3436d64cf -->
# Durée et variantes

Une page est rendue à partir de fragments : son propre gabarit, les blocs qu'il inclut, les contrôleurs qu'il rend en
ligne. Chacun peut savoir quelque chose que la page doit respecter dans un cache partagé : qu'il n'est frais qu'une
minute, que son contenu change à un moment fixé, qu'il dépend d'un en-tête de la requête. Le bundle recueille ce que
disent les fragments pendant le rendu de la page, comme ses étiquettes, et l'écrit dans la réponse principale quand
elle part.

| Depuis | Durée | Prochain changement | En-têtes de requête |
|---|---|---|---|
| Un gabarit | `{{ cache_max_age(60) }}` | `{{ cache_changes_at(page.unpublishAt) }}`, rien pour `null` | `{{ cache_vary('Accept-Language') }}` |
| Le code | `ResponseTags::maxAge(60)` | `ResponseTags::changesAt($moment)` | `ResponseTags::varyBy('Accept-Language')` |
| Un fragment rendu en ligne | Son `s-maxage`, son `max-age` ou son `Expires` | — | Son `Vary` |

## La durée la plus courte

La réponse principale garde la durée la plus courte de ses fragments et du temps qui reste avant le prochain
changement de son contenu, compté depuis sa `Date`. Un moment déjà passé quand la réponse part a eu lieu, et ne
raccourcit rien. Les navigateurs et les caches partagés sont comptés à part : le bundle ramène le `max-age` que déclare
la réponse à la durée la plus courte dans un navigateur, et son `s-maxage` à la plus courte dans un cache partagé. Il ne
fait que baisser. Une réponse publique qui n'a qu'un `max-age`, qu'un cache partagé lit aussi, prend la plus courte des
deux ; de même une réponse fraîche par son seul `Expires`, qui reçoit un `max-age`, prioritaire sur lui. Une réponse qui
ne déclare aucune durée n'est pas mise en cache, et le reste : l'application dit toujours si une page est mise en
cache, et pour combien de temps au plus.

```twig
{# A page cached ten minutes, with a block of offers that change every minute and a page withdrawn at a set time #}
{{ cache_max_age(60) }}
{{ cache_changes_at(page.unpublishAt) }}
```

Un fragment rendu en ligne par `render(controller(…))` donne son propre `Cache-Control` :

| Le fragment | La page |
|---|---|
| `max-age`, `s-maxage` ou `Expires` | Ramenée à ces durées, moins l'`Age` du fragment |
| `private` | `private`, sans `s-maxage` ; un `max-age` est abaissé comme ci-dessus |
| `no-cache` | Ses durées tombent à 0 : redemandée à chaque fois |
| `no-store` | `no-store, private` |
| Rien, ou `public` seul | Laissée telle quelle |

Un fragment marqué `no-store` rend toute la page `no-store, private`. La valeur d'office de Symfony, `no-cache,
private`, ne dit rien : écrivez `no-store` quand un fragment ne doit jamais être gardé. Symfony marque aussi une réponse
`private` quand elle pose un `max-age` sans `public` : donnez à un fragment partagé `public` ou un `s-maxage`. Un
fragment que le cache placé devant inclut par ESI est une requête à part, que ce cache garde selon ses propres règles.

## Les en-têtes selon lesquels une page varie

`Vary` nomme les en-têtes de requête dont dépend une réponse : un cache partagé garde une copie par valeur de chacun.
Les en-têtes que nomment les fragments sont ajoutés à ceux de la réponse, une fois chacun, quelle que soit leur casse.

| En-tête | Quand un fragment le nomme | Ce qu'il coûte dans un cache partagé |
|---|---|---|
| `Accept-Language` | Il choisit la langue d'après ce que demande le navigateur | Une copie par valeur qu'envoient les navigateurs, `fr-CA,fr;q=0.9` et `fr` à part ; une langue dans l'URL, `/fr/…`, se partage bien mieux |
| `Sec-GPC` | Il lit Global Privacy Control : un bandeau de consentement, un traceur omis | Deux copies : avec `Sec-GPC: 1` et sans |
| `Cookie` | Il lit un témoin quelconque : un consentement, une session, une préférence | Presque une copie par visiteur : en pratique, la page n'est plus partagée |

Une page qui affiche un bandeau de consentement varie selon `Cookie` et `Sec-GPC`, comme les pages de consentement de
phil/privacy-bundle : une telle page cesse d'être partagée dès que le bandeau s'y trouve. Gardez plutôt le bandeau hors
de la page partagée : rendez-le comme un fragment que le cache inclut par ESI, ou demandez-le depuis le navigateur, pour
que la page elle-même ne varie selon aucun des deux. Pour un témoin qui change ce que voit chaque visiteur d'un groupe,
une devise ou un affichage des taxes, servez-vous de l'empreinte de contexte.

## L'empreinte de contexte

Un `CacheContext` nomme ce qui, en dehors de l'URL, change une page pour tous ceux qui la partagent : la devise,
l'affichage des taxes, un groupe de clients dont les prix sont publics. Le bundle réunit les valeurs de chaque contexte
dans une empreinte, gardée dans le témoin `phil_cache_context`, que le cache placé devant ajoute à sa clé : une page en
cache par combinaison de contextes, au lieu d'une par visiteur comme le ferait `Vary: Cookie`.

```php
final readonly class CurrencyContext implements CacheContext
{
    public function __construct(private RequestStack $requests) {}

    public function name(): string { return 'currency'; }

    public function values(): array { return ['CAD', 'USD']; }   // the default first

    public function current(): string
    {
        return $this->requests->getMainRequest()?->cookies->getString('currency', 'CAD') ?? 'CAD';
    }
}
```

| Cas | Ce que reçoit la réponse |
|---|---|
| Chaque contexte à sa valeur par défaut, aucun témoin | Rien : les visiteurs par défaut partagent la page sans témoin |
| Un contexte quitte sa valeur par défaut, ou change | `Set-Cookie: phil_cache_context=<empreinte>`, et la réponse est rendue `private` |
| Retour aux valeurs par défaut avec le témoin encore envoyé | Le témoin effacé, et la réponse est rendue `private` |
| Le témoin envoyé correspond aux contextes | Rien : la page est mise en cache sous cette empreinte |
| Un contexte donne une valeur qu'il n'a pas déclarée | Aucun témoin, et la réponse est rendue `private` |

Une réponse qui pose ou efface le témoin est rendue `private`, pour qu'aucun cache partagé ne garde un `Set-Cookie` et
ne remette le témoin, et le contexte, aux visiteurs suivants. Une valeur que personne n'a déclarée n'appartient à aucune
variante : mise en cache, elle en ferait une que personne n'a bornée, ou montrerait aux visiteurs par défaut la page
d'un autre contexte.

L'empreinte compte 32 caractères hexadécimaux, un HMAC des valeurs des contextes sous une clé dérivée du secret du
noyau : elle ne se calcule pas à partir des valeurs qu'elle représente, et un visiteur qui modifie le témoin n'arrive
sur aucune variante qu'il ne pourrait atteindre en changeant de contexte. Ce n'est pas un contrôle d'accès : un contenu
caché à certains visiteurs ne va pas du tout dans un cache partagé.

Les valeurs de chaque contexte bornent les variantes d'une page : leur produit ne peut dépasser `context.max_variants`,
32 par défaut, sinon la première réponse lance une `LogicException`, pour que la borne se voie en développement.

```yaml
phil_http_cache_tags:
    context:
        cookie: phil_cache_context   # letters, digits, "_" and "-", at most 64
        max_variants: 32             # 1 to 1024
```

Varnish ajoute le témoin au hachage. Son `vcl_recv` intégré laisse passer toute requête qui porte un témoin : le VCL de
l'application cherche donc lui-même une page en cache, en laissant les témoins à l'application, qui y lit ses contextes
en cas d'échec. Une réponse `private`, ou qui pose un témoin, n'est toujours pas gardée, et Symfony rend une réponse
`private` dès qu'elle se sert de la session :

```vcl
import cookie;

sub vcl_recv {
    if (req.http.Authorization || (req.method != "GET" && req.method != "HEAD")) {
        return (pass);
    }
    cookie.parse(req.http.Cookie);
    set req.http.X-Cache-Context = cookie.get("phil_cache_context");
    return (hash);
}

sub vcl_hash {
    hash_data(req.http.X-Cache-Context);
}
```

Un CDN prend un témoin dans sa clé selon ses propres réglages, quand son forfait le permet : Cloudflare par la clé
personnalisée d'une règle de cache, Fastly par du VCL comme ci-dessus.
