<!-- phil-dev source-sha256=bb653bc04f529eb7dcd1b93e1d78038b07f84cedebc469e7c3a679479cc8e311 -->
# Pages

Les pages sont des formulaires HTML simples qui marchent sans JavaScript, rendus par Twig dans la mise en page que
choisit l'application. Chaque formulaire porte un jeton CSRF d'identifiant `phil_verification_marks` ; un formulaire
dont le jeton n'est pas celui du bundle est refusé par un 403 et ne change rien. Chaque formulaire qui réussit répond
par un 303 vers sa page, pour que la recharger ne renvoie rien.

## Routes

Sous le préfixe que leur donne l'application, `/verification` dans la recette Flex :

| Route | Chemin | Méthode | Qui |
|---|---|---|---|
| `phil_verification_marks_index` | `/` | `GET` | Tout membre connecté : ses marques et les formulaires pour en ajouter une |
| `phil_verification_marks_link` | `/link` | `POST` | Le membre, avec l'adresse d'une page de son site |
| `phil_verification_marks_domain` | `/domain` | `POST` | Le membre, avec un domaine : commence son défi |
| `phil_verification_marks_domain_show` | `/domain/{domain}` | `GET` | Le membre dont le défi attend : la valeur, l'enregistrement et le fichier |
| `phil_verification_marks_domain_confirm` | `/domain/{domain}/confirm` | `POST` | Le membre dont le défi attend |
| `phil_verification_marks_automated` | `/automated` | `POST` | Le membre, pour son propre compte |
| `phil_verification_marks_revoke` | `/mark/{mark}/revoke` | `POST` | Le membre, pour l'une de ses marques en vigueur, avec une raison facultative |
| `phil_verification_marks_verify` | `/verify` | `GET` | Tout membre connecté ; la règle tranche à chaque formulaire |
| `phil_verification_marks_grant` | `/verify/grant` | `POST` | Un vérificateur : un membre et une déclaration précise |
| `phil_verification_marks_recognize` | `/verify/recognize` | `POST` | Un porte-parole : un membre et la clé de l'organisation |
| `phil_verification_marks_verify_revoke` | `/verify/revoke` | `POST` | Le vérificateur ou le porte-parole que la règle laisse révoquer cette marque, avec une raison |

Un domaine s'écrit sous sa forme ASCII, comme la bibliothèque le garde. Un défi ou une marque qui n'est pas celle du
membre répond 404, comme s'il n'existait pas, pour que les pages ne disent jamais qui prouve quoi. Un membre dont la
bibliothèque refuse l'identifiant, comme une adresse courriel, est envoyé se connecter comme un visiteur.

## Une connexion récente pour accorder et révoquer

Une marque qu'un vérificateur accorde ou révoque parle au nom de l'application. Les trois formulaires de `/verify` —
accorder, reconnaître, révoquer — demandent une connexion des deux dernières heures, `IS_AUTHENTICATED_RECENTLY` de
Symfony, dont la fenêtre est `security.recent_authentication_lifetime` (7200 secondes par défaut). Une session restée
ouverte plus longtemps, ou un membre seulement retenu par un témoin, est refusé avant que le formulaire soit lu, et rien
ne change : le pare-feu renvoie le membre se connecter de nouveau quand son point d'entrée le peut, comme `form_login`,
sinon il répond 403. La page elle-même, et les formulaires du membre pour ses propres marques, ne demandent qu'une
connexion.

## Refus

Un formulaire que refuse la bibliothèque revient avec le formulaire, un message annoncé aux lecteurs d'écran, et son
statut :

| Refus | Statut | Clé du message |
|---|---|---|
| Le jeton n'est pas celui du bundle | 403 | `refused.untrusted` |
| La preuve n'est ni sur la page, ni dans les enregistrements, ni dans le fichier | 422 | `refused.proof_not_found` |
| Le site ou le domaine n'a pas pu être lu | 422 | `refused.unreachable` |
| Une adresse, un domaine, une déclaration, une organisation ou une raison mal formé | 422 | `refused.invalid` |
| L'annuaire ne connaît aucun membre sous le nom tapé | 422 | `refused.unknown_member` |
| Le défi du domaine n'existe plus ou a expiré | 409 | `refused.challenge` |
| Le compte tient cinquante marques en vigueur | 409 | `refused.limit` |
| La même marque a été donnée par une autre requête au même instant | 409 | `refused.exists` |
| La règle refuse le vérificateur ou le porte-parole | 403 | `refused.not_allowed` |
| La marque à révoquer n'est pas en vigueur | 404 | `refused.mark_not_found` |

## Les marques dans n'importe quel gabarit

Deux fonctions Twig, inscrites dès que Twig l'est, montrent les marques d'un sujet à côté de son nom :

```twig
{{ include('@PhilVerificationMarks/_marks.html.twig', {marks: verification_marks('member', author.id)}) }}
{% if is_automated_account('member', author.id) %}<span class="isBadge">bot</span>{% endif %}
```

`verification_marks()` donne les marques en vigueur dans l'ordre où elles ont été émises ; un sujet que refuse la
bibliothèque n'en a aucune plutôt que de casser la page. Le gabarit `_marks.html.twig` écrit une ligne par marque — le
site avec `rel="me nofollow noopener"`, le domaine, la déclaration et qui l'a confirmée, l'organisation, le compte
automatisé — avec la date depuis laquelle elle vaut. Un vérificateur que la bibliothèque a oublié est montré comme un
ancien vérificateur.

`verification_mark_organization()` donne le nom de l'organisation d'une marque d'appartenance, à partir de sa clé : le
nom que donne `OrganizationNamesInterface`, sinon la clé, `organization:o1`. Avec phil/organizations-bundle inscrit, les
organisations de son magasin sont nommées, les archivées aussi.

## Mise en page et traductions

Les pages étendent `@PhilVerificationMarks/layout.html.twig`, une page HTML entière, sauf si `layout` nomme le gabarit
de l'application, qui définit les blocs `title` et `content`. Le balisage prend les classes de la trousse UX de PHIL
(`isStack`, `isBadge`) et son `data-slot="alert"`, et ne charge aucun script.

Les messages sont dans le domaine `phil_verification_marks`, en anglais et en français. Une application qui montre les
marques à sa façon remplace `_marks.html.twig` par `templates/bundles/PhilVerificationMarksBundle/_marks.html.twig` :
les pages l'incluent aussi, elles montrent donc la version de l'application.
