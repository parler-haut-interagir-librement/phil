<!-- phil-dev source-sha256=4cd1ad10de0f809d051eb35412e490f831af6fdd7f20379c12d3c1ecd98d0e04 -->
# La page

`ContactFormController` affiche le formulaire et, une fois qu'un message est valide et envoyé, redirige vers la même
page avec `?sent=1` — `303 See Other` — afin que recharger la page n'envoie rien deux fois.

| Réponse | Quand |
|---|---|
| `200` | La page, ou la page après le départ d'un message (`sent` est vrai, jusqu'au prochain envoi du formulaire) |
| `303` | Le message est parti |
| `422` | Un champ manque ou est incorrect, le texte du consentement a changé depuis l'affichage de la page, ou la protection a retenu la soumission |
| `503` | Le transport de courriel a refusé le message, ou a dépassé la limite de son propre limiteur de débit, avec un `Retry-After` du nombre de secondes jusqu'à ce que le limiteur en permette un autre : le formulaire reste rempli et invite à réessayer ; le refus est journalisé, jamais le message |

## Le formulaire

`ContactFormType`, vers un `ContactMessage` :

| Champ | Vérification |
|---|---|
| `name` | obligatoire, 100 caractères au plus |
| `email` | obligatoire, une adresse selon la RFC 5322 sans avertissement, telle que Symfony Mime l'écrit dans `Reply-To`, 254 caractères au plus |
| `subject` | facultatif, 150 caractères au plus |
| `message` | obligatoire, de 10 à 5000 caractères |
| `consent` | facultatif, une case jamais cochée d'avance, avec `consent.text` |

Il porte la protection de `phil/spam-protection-bundle`, avec la portée `contact_form`, et son sujet et son message sont
lus par les règles de contenu : une soumission retenue reçoit l'unique erreur de la protection, qui n'en dit jamais la
raison.

## Demander un consentement

Écrire au site ne permet pas au site d'envoyer des offres. Un site qui veut le faire le demande à part, avec
`consent.text` :

```yaml
# config/packages/phil_contact_form.yaml
phil_contact_form:
    consent:
        text: contact.offers
        version: '2026-12'

# translations/messages.en.yaml
contact.offers: 'I agree to receive the offers of Example Inc., 1 Main Street, Montréal QC H2X 1Y4, hello@example.com. I may withdraw my consent at any time.'
```

La case n'est ni cochée d'avance ni obligatoire : un message part sans elle. Le texte dit qui demande, à quelle adresse
postale et par quel moyen le joindre, pour quoi, et que le consentement se retire, comme le demande la loi canadienne
anti-pourriel (LCAP, art. 10). Il est échappé : ce n'est pas du HTML.

La valeur de la case est l'empreinte de son texte et de sa version. Si l'un des deux a changé depuis l'affichage, le
formulaire redemande. Rendez la case avec le formulaire : une case écrite à la main avec `value="1"` est refusée, et un
test fonctionnel lit la valeur dans la page.

La case cochée laisse une `ConsentProof` dans `ContactMessage::$consent` : le texte montré, dans la langue du visiteur,
la version du formulaire, l'adresse de la page sans ses paramètres et l'instant. Le courriel la porte aux destinataires.
**Le bundle ne garde rien** : gardez ce courriel au moins trois ans après le retrait du consentement, puisque la preuve
incombe à l'expéditeur (art. 13), ou enregistrez la `ConsentProof` depuis un contrôleur de l'application.

## Les gabarits

`@PhilContactForm/contact.html.twig` est une page autonome. Une application donne la sienne avec la clé `template`, en
étendant sa mise en page et en incluant le formulaire :

```twig
{% extends 'base.html.twig' %}
{% block body %}
    <h1>{{ 'contact_form.title'|trans({}, 'phil_contact_form') }}</h1>
    {% include '@PhilContactForm/_form.html.twig' %}
{% endblock %}
```

`_form.html.twig` indique si le message est parti ou a échoué, et produit le rendu du formulaire. Les libellés sont dans
le domaine de traduction `phil_contact_form`.

## Protection contre le CSRF

Quand l'application protège ses formulaires contre le CSRF, le jeton de celui-ci est **sans état** : le bundle lui donne
un identifiant à lui, `phil_contact_form`, et l'ajoute à `framework.csrf_protection.stateless_token_ids`. La page
n'ouvre aucune session et ne dépose aucun témoin. Le `token_id` que l'application fixe pour ses formulaires n'atteint
pas les types de formulaire d'un bundle : c'est pourquoi le bundle nomme le sien.

Gardez quand même la page hors de tout cache HTTP : elle porte le jeton de `phil/spam-protection-bundle`, accepté une
seule fois. Servie par un cache, elle donne à tout le monde le même jeton, et seule la première personne qui envoie le
formulaire passe. Symfony répond `Cache-Control: no-cache, private` tant que l'application ne règle rien d'autre.

Symfony accepte alors un envoi selon sa provenance : `Sec-Fetch-Site: same-origin`, sinon un `Origin` ou un `Referer` du
site ; le contrôleur Stimulus `csrf-protection` de sa recette ajoute un jeton aléatoire envoyé deux fois, pour les
navigateurs qui n'envoient aucun des trois. Ce qui fait refuser un formulaire légitime, ou perdre l'avantage :

| Piège | Ce qui arrive | Quoi faire |
|---|---|---|
| Un autre `csrf_token_id` donné au formulaire, absent de `stateless_token_ids` | Le jeton retourne dans la session : la page en ouvre une, et une page en cache porte le jeton de quelqu'un d'autre | Inscrire chaque identifiant qu'utilisent les formulaires de l'application |
| Un mandataire inverse qui ne dit pas le schéma ou l'hôte | Un navigateur sans `Sec-Fetch-Site` est refusé : son `Origin` est `https://…`, et l'application se croit en `http://…` | Envoyer les en-têtes `X-Forwarded-*` et régler `framework.trusted_proxies` |
| Un formulaire de `www.example.com` envoyé à `example.com` | `same-site` n'est pas `same-origin` : refusé, exprès, car un sous-domaine peut être en d'autres mains | Servir la page et son action depuis une seule origine |
| `Referrer-Policy: no-referrer` | Le navigateur envoie `Origin: null` ; sans `Sec-Fetch-Site`, il est refusé à moins que le contrôleur ne tourne | `same-origin` ou `strict-origin-when-cross-origin` |
| `check_header: true` | Le jeton doit aussi venir dans un en-tête, que seul JavaScript envoie une fois le contrôleur exécuté | Le laisser à `false` pour les formulaires envoyés sans JavaScript |
| Un formulaire écrit à la main, ou `render_rest: false` sans `form._token` | Aucun jeton : refusé | Produire le formulaire avec `_form.html.twig`, ou le terminer par `form_end` |
| Un test fonctionnel qui envoie sans avoir chargé la page | Aucune origine : refusé | Envoyer `HTTP_SEC_FETCH_SITE: same-origin` |

Dans une session où le jeton envoyé deux fois a déjà été accepté, Symfony refuse une requête ultérieure qui ne l'a pas :
un contrôleur chargé sur certaines pages seulement fait échouer les autres. Le refus est une erreur du formulaire
entier, à son sommet, et sa raison est dans le journal, jamais sur la page.
