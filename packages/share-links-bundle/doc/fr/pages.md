<!-- phil-dev source-sha256=c3b2f8f080187043148461acc07af48a8ddf32fe2857bbfd3e6d7ad79984ba4b -->
# Pages

## L'adresse d'un lien

Avec `pages`, le bundle sert deux routes, sous le préfixe que leur donne l'application :

| Route | Chemin | Ce qu'elle fait |
|---|---|---|
| `phil_share_links_open` | `GET, HEAD, POST /{address}` | La ressource du lien. |
| `phil_share_links_open_descendant` | `GET, HEAD, POST /{address}/{type}/{id}` | Une ressource qu'elle contient, quand le lien couvre ses descendants. |

L'`address` est le jeton, 43 caractères en base64url, après un préfixe lisible facultatif et un point :
`/s/press-kit.{token}`. Le préfixe ne fait que décorer l'adresse ; seul le jeton ouvre le lien : n'importe quel
préfixe, ou aucun, ouvre le même lien, et aucun préfixe n'ouvre un lien sans son jeton. Le jeton reste dans le chemin,
jamais dans la chaîne de requête que gardent les journaux et la mesure d'audience.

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
| Protégé, envoyé sans le jeton CSRF du formulaire | `password.html.twig` avec son erreur, 403, pas compté comme un essai |
| Protégé, passé cinq essais en 15 minutes depuis une adresse | `password.html.twig` avec son erreur, 429 et `Retry-After` |

## Le mot de passe

Le formulaire de mot de passe est envoyé à la même adresse. Un essai est compté par le limiteur, par lien et adresse
du client, avant que le mot de passe soit vérifié. Un bon mot de passe est gardé scellé par XSalsa20-Poly1305 dans le
témoin `phil_share_link`, limité au chemin du lien, `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS, et fini avec la
session du navigateur ; la réponse est un 303 vers la même adresse, dont le GET compte la visite. Chaque page relit le
témoin et vérifie de nouveau le mot de passe : un lien révoqué ou expiré reste fermé. Le mot de passe est vérifié en
entier, quelle que soit sa longueur, jusqu'à 4096 octets.

Le formulaire porte le jeton CSRF `phil_share_links_password`, gardé dans la session : un envoi sans lui est refusé
par un 403 avant d'être compté comme un essai. Avec `Referrer-Policy: no-referrer`, un navigateur envoie
`Origin: null` sur un POST : laissez donc ce jeton hors de `framework.csrf_protection.stateless_token_ids`, dont la
vérification lit l'origine. Les pages demandent le `csrf_protection` de FrameworkBundle et une session.

Le témoin suit l'adresse où le mot de passe a été tapé : le même lien ouvert sous un autre préfixe lisible redemande
son mot de passe.

## Les abonnements

Avec `subscriptions`, un lecteur suit par courriel les changements de ce qu'un lien partage, sans compte, avec une
double inscription. Les routes de `config/routes/subscriptions.php` vont sous le préfixe des pages :

| Route | Chemin | Ce qu'elle fait |
|---|---|---|
| `phil_share_links_subscribe` | `GET, POST /{address}/subscribe` | Le formulaire d'une page partagée : une adresse courriel. |
| `phil_share_links_subscription_confirm` | `GET, POST /subscription/{token}` | La confirmation, depuis le lien de son courriel. |
| `phil_share_links_subscription_stop` | `GET, POST /subscription/{token}/stop` | Le désabonnement, depuis le lien de chaque changement. |

Liez le formulaire depuis la page de l'application avec l'`address` que reçoit `SharedPages::show()` :
`path('phil_share_links_subscribe', {address: address})`. Le formulaire s'ouvre pour qui le lien s'ouvre : un lien
protégé envoie d'abord son visiteur à son mot de passe, un lien révoqué ou expiré répond 410, et un lien inconnu 404.

- L'adresse est vérifiée par `phil/email-address`, puis reçoit le courriel de sa confirmation, dans la langue de la
  page, avec un lien qui fonctionne deux jours. Tant qu'il n'est pas suivi, l'adresse ne reçoit rien d'autre. Chaque
  adresse valide reçoit la même réponse, abonnée ou non : un inconnu n'apprend rien de qui lit.
- Chaque formulaire porte le jeton CSRF `phil_share_links_subscription`, gardé dans la session, et un GET ne change
  jamais un abonnement : un analyseur de courriel qui suit les liens ne confirme rien. Les demandes sont comptées par le
  limiteur `phil_share_links_subscription`, cinq l'heure par lien et adresse du client, et cinq l'heure par lien et
  adresse courriel.
- L'application annonce un changement avec `Subscriptions::changed($resource, $summary)`, depuis un contrôleur, un
  écouteur ou un résumé planifié. Chaque lecteur confirmé d'un lien qui partage la ressource reçoit un courriel avec le
  résumé, l'adresse de la page et le lien pour arrêter ; un lien qui couvre ce qu'il contient est averti d'un
  changement plus bas. Un lien révoqué ou expiré, ou une ressource dont le partage est désactivé, n'avertit personne.
- Chaque changement porte `List-Unsubscribe` et `List-Unsubscribe-Post` (RFC 8058) : une boîte aux lettres désabonne
  en un clic en envoyant `List-Unsubscribe=One-Click`, sans session ; le jeton de l'abonnement dans le chemin est le
  secret.

Les courriels sont en texte brut, envoyés par Symfony Mailer depuis `subscriptions.sender`. Ils pointent vers des
adresses absolues sur `subscriptions.public_origin`, quel que soit l'hôte que la requête a nommé ; sans elle, sur
l'hôte du routeur : celui de la requête, que `framework.trusted_hosts` doit alors borner, ou, depuis une commande ou
un travailleur, le `default_uri` du routeur. Le jeton d'un abonnement est gardé comme son hachage à clé ; le jeton et
l'adresse du lien sont gardés scellés par XSalsa20-Poly1305 sous une clé dérivée de `secret`, puisque chaque courriel
les redonne.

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
| `subscription/form.html.twig` | Les formulaires d'un abonnement : s'abonner, confirmer, arrêter. |
| `subscription/message.html.twig` | Ce qu'il est advenu d'un abonnement. |
| `subscription/confirmation.txt.twig`, `subscription/change.txt.twig` | Le texte de ses deux courriels, et leurs sujets dans `*.subject.txt.twig`. |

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
