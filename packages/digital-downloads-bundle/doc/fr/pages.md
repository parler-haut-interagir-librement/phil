<!-- phil-dev source-sha256=25ad666ef26e9a2886792856b19a02b205dc26b8f46bc40f16c4673f17437d98 -->
# Pages

Avec `pages`, le bundle sert cinq routes, importées sous le préfixe que choisit l'application :

```yaml
# config/routes/phil_digital_downloads.yaml
phil_digital_downloads:
    resource: '@PhilDigitalDownloadsBundle/config/routes.php'
    prefix: /downloads
```

| Route | Chemin | Effet |
|---|---|---|
| `phil_digital_downloads_page` | `GET /page/{secret}` | La page de téléchargement d'une adresse : chaque fichier, chaque format, chacun avec un lien signé à l'instant. 404 pour un secret qu'aucune page n'a. |
| `phil_digital_downloads_page_resend` | `GET, POST /page` | Le formulaire qui envoie une nouvelle page par courriel à une adresse qui a des achats. |
| `phil_digital_downloads_file` | `GET /file` | Le téléchargement derrière un lien signé ; 403 et une page qui renvoie au courriel pour un lien expiré, altéré ou révoqué. |
| `phil_digital_downloads_giveaway` | `GET, POST /free/{product}` | Le formulaire d'un produit gratuit, qui envoie un lien de confirmation par courriel. 404 pour un produit qui n'est pas gratuit. |
| `phil_digital_downloads_giveaway_confirm` | `GET, POST /confirm/{secret}` | La page du lien de confirmation : son bouton accorde les fichiers et ouvre la page de téléchargement. |

Chaque page nomme une adresse, un achat ou un secret : elle est envoyée avec `Cache-Control: private, no-store`,
`X-Robots-Tag: noindex` et `Referrer-Policy: no-referrer`, pour qu'aucun cache ne la garde et qu'aucun lien sortant ne
porte le secret vers un autre site. Un GET ne change rien ; chaque formulaire est un POST vérifié par le jeton CSRF sans
état `phil_digital_downloads`, que le bundle ajoute aux jetons sans état de FrameworkBundle.

## Les produits gratuits, par double inscription

Un produit que le catalogue rend avec `free: true` a un formulaire à `/free/{product}`. Le visiteur donne une adresse ;
le bundle lui envoie un lien vers `/confirm/{secret}`, valide pendant `confirmation_lifetime`. La page du lien montre
les fichiers et un bouton, avec un nom facultatif à marquer sur le PDF à la place de l'adresse : les fichiers ne sont
accordés que par le bouton, puisque les filtres de courriel ouvrent les liens avant les gens. Le bouton accorde les
fichiers, donne à l'adresse une nouvelle page de téléchargement, y redirige, et la lui envoie par courriel. Le nom
compte 160 caractères au plus, pour tenir dans la marque à côté de la commande.

- **Le formulaire dit la même chose quoi qu'il arrive** : « consultez vos courriels », qu'un lien soit parti, que la
  même adresse l'ait demandé il y a moins d'une minute, ou que l'adresse ait déjà les fichiers. Rien ne dit à un
  visiteur quelles adresses ont demandé.
- **Un lien fonctionne une fois.** Une nouvelle demande envoie un nouveau lien et met fin au précédent ; confirmer de
  nouveau n'accorde rien de plus.
- **Un PDF gratuit est marqué par défaut** du nom ou de l'adresse du détenteur, pour qu'une copie partagée plus loin
  nomme encore qui l'a demandée ; réglez `watermark: false` sur le produit pour le donner sans marque.
- **L'adresse n'est inscrite à rien.** Une infolettre est un consentement à part, que l'application demande dans son
  propre formulaire, case non cochée par défaut.
- **Les demandes jamais confirmées sont purgées** par `phil:digital-downloads:purge`, à lancer une fois par jour.

## La page de téléchargement et son courriel

Après un achat, avec `commerce`, et après un don confirmé, le bundle émet une nouvelle page pour l'adresse et la lui
envoie : `@PhilDigitalDownloads/email/page.txt.twig`, dans la langue du `Recipient`, ou de la requête. Une nouvelle page
met fin à la précédente, une fois son courriel accepté par le serveur : un refus laisse fonctionner le lien que
l'acheteur a déjà. Après un don confirmé seulement, la nouvelle page s'ouvre sur-le-champ, puisque le visiteur y est
redirigé. Qui a perdu le courriel le redemande à `/page` : le bundle n'envoie une nouvelle page qu'à une
adresse qui a un achat non révoqué, et répond de même dans les deux cas.

Les liens de la page sont signés quand elle s'affiche, pour `link_lifetime` : une page laissée ouverte plus longtemps
se recharge.

## Les fichiers

Avec `directory`, un fichier sans marque est servi par `BinaryFileResponse` depuis `{directory}/{key}` ; faites
confiance à `X-Sendfile` dans l'application (`BinaryFileResponse::trustXSendfileTypeHeader()`) pour le confier à
FrankenPHP ou au serveur web. Une clé qui sortirait du répertoire ne nomme aucun fichier. Avec `reader`, les octets sont
lus par le service de l'application. Un PDF marqué est toujours marqué en mémoire, et gardé dans `stamp_cache` sous
`Delivery::cacheKey()` quand il est donné.

Chaque téléchargement est envoyé en pièce jointe, avec son nom de fichier en UTF-8 et en ASCII pour les anciens
navigateurs, son type de média, et `X-Content-Type-Options: nosniff`.

## Limiter les formulaires

Les deux formulaires envoient un courriel. Celui d'un produit gratuit garde une minute entre deux demandes de la même
adresse et du même produit; celui qui renvoie la page n'a aucun délai à lui. Limitez les deux avec
`phil/rate-limit-bundle`, par la valeur de route `_rate_limit` à l'import, ou par le limiteur de l'application.

## Gabarits et courriels

Chaque gabarit vit sous `@PhilDigitalDownloads/` et se remplace dans `templates/bundles/PhilDigitalDownloadsBundle/` :
`layout.html.twig`, `page/show.html.twig`, `page/resend.html.twig`, `giveaway/request.html.twig`,
`giveaway/confirm.html.twig`, `sent.html.twig`, `refused.html.twig`, `email/confirm.txt.twig` et
`email/page.txt.twig`. Leurs mots sont dans le domaine `phil_digital_downloads`, en anglais et en français.

Les courriels partent en texte brut par les transports de Mailer, depuis `pages.from`, jamais par `MailerInterface` :
avec `SendEmailMessage` routé vers un transport Messenger, un lien secret attendrait dans une file. Une
adresse à laquelle aucun courriel ne peut être écrit est refusée avec le formulaire.

Les courriels des formulaires partent après la réponse, à `kernel.terminate`, pour que le temps de réponse ne dise à
personne si un courriel est parti. Un refus est journalisé par la classe et le code de son exception, jamais par son
message, qui répète souvent l'adresse ; le formulaire a déjà répondu « regardez vos courriels », et invite à refaire la
demande. Un lien de confirmation refusé est oublié : l'adresse redemande sans attendre une minute. Après un achat, le
refus est journalisé de même et le paiement suit son cours.

Avec PHP-FPM, FrankenPHP et LiteSpeed, la réponse est close avant `kernel.terminate`. Un autre serveur, comme
`mod_php`, garde la connexion ouverte jusqu'à la fin du travail : sa réponse prend plus de temps quand un courriel
part.
