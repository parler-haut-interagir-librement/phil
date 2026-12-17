<!-- phil-dev source-sha256=5fd9332b129dec7b05b5f1889e0d4faf31f9564cb11438fedcde14bb3cebe900 -->
# Pages

## L'adresse d'un lien

Avec `pages`, le bundle sert deux routes, sous le préfixe que leur donne l'application :

| Route | Chemin | Ce qu'elle fait |
|---|---|---|
| `phil_share_links_open` | `GET, HEAD, POST /{address}` | La ressource du lien. |
| `phil_share_links_open_descendant` | `GET, HEAD, POST /{address}/{type}/{id}` | Une ressource qu'elle contient, quand le lien couvre ses descendants. |

L'`address` est le jeton, 43 caractères en base64url, après un préfixe lisible facultatif et un point :
`/s/press-kit.{token}`. Le préfixe ne fait que décorer l'adresse ; seul le jeton ouvre le lien. Le jeton reste dans le
chemin, jamais dans la chaîne de requête que gardent les journaux et la mesure d'audience.

Une fois que le lien ouvre la ressource, le bundle appelle `SharedPages::show()` de l'application avec la requête, le
lien, la ressource demandée et l'adresse, et envoie la réponse qu'elle rend. Les liens de cette page vers les
ressources qu'elle contient vont à `phil_share_links_open_descendant` avec la même `address`. Un GET compte une
visite ; un HEAD, non.

| Le lien | La réponse |
|---|---|
| Ouvre la ressource | La page de l'application, 200 |
| Inconnu, hors de sa portée, ou son partage désactivé | `refused.html.twig`, 404, la même pour les trois |
| Révoqué ou expiré | `refused.html.twig`, 410 |
| Protégé, sans son mot de passe | `password.html.twig`, 200 |
| Protégé, avec un mauvais mot de passe | `password.html.twig` avec son erreur, 422 |
| Protégé, passé cinq essais en 15 minutes depuis une adresse | `password.html.twig` avec son erreur, 429 et `Retry-After` |

## Le mot de passe

Le formulaire de mot de passe est envoyé à la même adresse. Un essai est compté par le limiteur, par lien et adresse
du client, avant que le mot de passe soit vérifié. Un bon mot de passe est gardé scellé par XSalsa20-Poly1305 dans le
témoin `phil_share_link`, limité au chemin du lien, `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS, et fini avec la
session du navigateur ; la réponse est un 303 vers la même adresse, dont le GET compte la visite. Chaque page relit le
témoin et vérifie de nouveau le mot de passe : un lien révoqué ou expiré reste fermé.

Le formulaire ne porte aucun jeton CSRF : le jeton du lien est déjà un secret, et avec `Referrer-Policy: no-referrer`
un navigateur envoie `Origin: null` sur un POST, ce qu'une vérification sans état refuserait.

## Les en-têtes d'une page partagée

Chaque réponse des routes du bundle, la page de l'application comprise, est envoyée avec :

| En-tête | Valeur | Pourquoi |
|---|---|---|
| `Cache-Control` | `no-store, private` | Aucun cache partagé ne garde une page privée. |
| `Referrer-Policy` | `no-referrer` | Aucun lien sortant de la page ne porte le jeton vers un autre site. |
| `X-Robots-Tag` | `noindex, nofollow` | Aucun moteur de recherche ne liste la page. |

## La page de gestion

Avec `management`, le bundle sert trois routes, derrière le pare-feu de l'application :

| Route | Chemin | Ce qu'elle fait |
|---|---|---|
| `phil_share_links_manage` | `GET /{type}/{id}` | Les liens d'une ressource : nom, état, expiration, ouvertures et visiteurs, et le formulaire d'un nouveau lien. |
| `phil_share_links_manage_create` | `POST /{type}/{id}` | Crée un lien et montre son adresse, une fois. |
| `phil_share_links_manage_revoke` | `POST /{type}/{id}/links/{link}/revoke` | Révoque un lien de la ressource, puis revient à la liste. |

Le voteur de l'application décide qui gère les liens d'une ressource : le bundle demande l'attribut
`PHIL_SHARE_LINKS_MANAGE` sur la `Phil\ShareLinks\SharedResource`, et répond 403 à toute autre personne ou à personne de
connecté. L'identifiant de l'utilisateur est gardé comme auteur de la création et de la révocation des liens. Chaque
POST porte le jeton CSRF `phil_share_links_manage`.

Le formulaire d'un nouveau lien prend son nom ; son dernier jour, dans le fuseau de l'application, ou aucun pour la
durée par défaut, ou un lien qui n'expire jamais ; un mot de passe ; s'il couvre ce que contient la ressource ; un
nombre d'ouvertures au-delà duquel le propriétaire est averti ; et un préfixe lisible. Le jeton est montré une fois
dans l'adresse de la réponse et gardé nulle part : une adresse perdue est révoquée et remplacée.

## L'alerte

Passé son seuil d'alerte, un lien émet une fois `Phil\ShareLinksBundle\Application\Event\ShareLinkThresholdReached`,
avec le lien et ses visites. L'écouteur de l'application avertit le propriétaire, `$event->link->createdBy`, par
exemple avec phil/notifications-bundle.

## Les gabarits

Chaque gabarit se trouve sous `@PhilShareLinks/`, que l'application remplace dans
`templates/bundles/PhilShareLinksBundle/`, ou étend sa propre mise en page avec `layout` :

| Gabarit | Ce qu'il montre |
|---|---|
| `layout.html.twig` | La page qu'étendent les autres : `noindex`, `no-referrer`, aucun script ni feuille de style d'un tiers. |
| `password.html.twig` | Le formulaire de mot de passe, et son erreur. |
| `refused.html.twig` | Pourquoi un lien ne s'ouvre pas. |
| `manage/index.html.twig` | Les liens d'une ressource et le formulaire d'un nouveau. |
| `manage/created.html.twig` | L'adresse d'un nouveau lien, montrée une fois. |

Leur texte est dans le catalogue `phil_share_links`, en anglais et en français.

## Un tableau de bord partagé

Un tableau de bord partagé est une ressource comme une autre : l'application la nomme `dashboard` et son
`SharedPages` la montre en lecture seule.

```php
final class DashboardPages implements SharedPages
{
    public function show(Request $request, ShareLink $link, SharedResource $resource, string $address): Response
    {
        return new Response($this->twig->render('dashboard/shared.html.twig', ['dashboard' => $this->dashboards->get($resource->id)]));
    }
}
```
