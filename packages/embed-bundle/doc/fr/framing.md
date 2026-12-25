<!-- phil-dev source-sha256=cccbd4131fe3daa2fd5ba4383c7fd4e20c6c455d21873ba4f796500ca810381f -->
# Encadrement

Qui peut placer une page dans un cadre, c'est la directive `frame-ancestors` de la réponse, dans sa politique de sécurité
du contenu ; l'ancien en-tête `X-Frame-Options` dit seulement `DENY` ou `SAMEORIGIN`, et un navigateur qui voit les deux
obéit à `frame-ancestors`.

| La requête | `frame-ancestors` | `X-Frame-Options` |
|---|---|---|
| Un jeton valide | l'origine du jeton | retiré |
| Un autre jeton | `'none'` | conservé |
| Aucun jeton | celle du site | celui du site |

## Avec phil/browser-security-bundle

Lorsque `phil/browser-security-bundle` est activé, l'encadrement passe par son `BrowserSecurityContext` : une
surcharge des protections de la réponse remplace les sources de `frame-ancestors` dans la politique du site, et retire
`X-Frame-Options` lorsque l'origine est autorisée. Le reste de la politique demeure celui du site. `HeaderFraming`,
décrit plus bas, envoie aussi la décision dans un en-tête qui lui est propre : le cadre reste réservé à l'origine du
jeton pendant que la politique du site est seulement observée, sur une route qui la désactive, et à côté de celle qu'un
contrôleur écrit. La route du script se laisse charger par d'autres sites de la même façon, avec
`Cross-Origin-Resource-Policy: cross-origin`.

## Sans lui

`HeaderFraming` garde la décision sur la requête et écrit un en-tête `Content-Security-Policy` qui lui est propre, avec
`frame-ancestors` seulement, à côté de tout autre que l'application envoie : un navigateur applique chaque politique qu'il
reçoit, de sorte qu'une politique de l'application qui dit `frame-ancestors 'self'` interdit encore le cadre. Sans
politique propre, il n'y a rien à concilier ; `phil/browser-security-bundle` concilie la politique qu'il envoie, pas
celle qu'un contrôleur écrit lui-même.

`framing: header` garde l'en-tête du bundle même lorsque `phil/browser-security-bundle` est activé ; `framing:
browser_security` l'exige.
