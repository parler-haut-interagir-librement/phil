<!-- phil-dev source-sha256=bcdeb74af102cdf2c3c6f73f3b6bdbdc252b07bf56af00321c336da8dcd94377 -->
# Consentement aux témoins

Déclarez les catégories qu'utilise un site, et lisez le consentement là où il compte.

```yaml
phil_privacy:
    consent:
        version: '2026-11'
        categories:
            session: { necessary: true, labels: { en: Session, fr: Session } }
            analytics:
                labels: { en: Measurement, fr: Mesure d'audience }
                descriptions: { en: Counts visits, fr: Compte les visites }
            videos:
                labels: { en: Videos, fr: Vidéos }
```

Ce qu'écrit chaque catégorie dans le navigateur est déclaré dans l'inventaire des témoins, `config/privacy/cookies.yaml`
([cookie-inventory.md](cookie-inventory.md)) : la bannière, la page des choix et la politique des témoins en sont
tirées, et un test fonctionnel échoue sur un témoin qu'il ne déclare pas. Un cadre d'un autre site attend sa catégorie
avec `privacy_embed()` ([third-party-frames.md](third-party-frames.md)).

```twig
{{ privacy_consent_banner() }}

{% if privacy_consent('analytics') %}
    <script src="/analytics.js" defer></script>
{% else %}
    <template data-privacy-consent="analytics"><script src="/analytics.js" defer></script></template>
{% endif %}
```

| Fonction | Renvoie |
|---|---|
| `privacy_consent(category)` | Si la catégorie peut s'exécuter. Une catégorie nécessaire toujours ; une catégorie inconnue jamais. |
| `privacy_consent_pending()` | S'il faut encore demander à la personne. |
| `privacy_consent_banner()` | La bannière, s'il le faut, avec ce qu'écrit chaque catégorie. |
| `privacy_cookie_policy()` | L'inventaire des témoins par catégorie, pour la politique de confidentialité du site. |
| `privacy_embed(url, category, options)` | Un cadre d'un autre site, chargé une fois sa catégorie accordée. |

## Les règles

- **Refusé par défaut.** Sans choix, chaque catégorie qui n'est pas nécessaire est refusée, et rien n'est écrit dans le
  navigateur du visiteur avant qu'il réponde.
- **Refuser est aussi simple qu'accepter.** Les deux sont un clic sur un bouton du même formulaire, de la même classe,
  sur la bannière et sur la page.
- **Retirer en tout temps.** La page `phil_privacy_consent` est ouverte à tous, connectés ou non. Mettez-y un lien
  depuis le pied de page.
- **Le Global Privacy Control est respecté.** Un navigateur qui envoie `Sec-GPC: 1` voit refuser chaque catégorie
  facultative, quoi que dise un témoin, et son utilisateur n'est pas sollicité. La page le dit, et ses cases sont
  désactivées. Chaque occurrence de l'en-tête est lue, coupée sur ses virgules et débarrassée de ses espaces :
  `Sec-GPC: 0, 1`, ou un second `Sec-GPC: 1` après un `Sec-GPC: 0`, est le signal ; une valeur vide n'en est pas un.
  `ConsentContext::sendsGlobalPrivacyControl()` donne la réponse pour n'importe quelle requête. Avec
  phil/well-known-bundle, le site l'énonce aussi à `/.well-known/gpc.json`, dès que `phil_well_known.gpc.last_update`
  est réglé.
- **Un choix vaut pour une version du texte.** Changez `consent.version` et chaque choix antérieur cesse de compter :
  tout le monde est sollicité de nouveau.

## Le témoin et la preuve

Le choix est gardé dans un témoin du site (`consent.cookie_name`), pendant `consent.lifetime` : sans `Domain`,
`HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS. Il contient un identifiant (un UUID v7), la version, les catégories
accordées, la date, et un HMAC-SHA-256 sous une clé dérivée du secret de l'application par HKDF. Une valeur mal
formée, modifiée ou trop longue se lit comme aucun choix.

Chaque décision laisse aussi une preuve datée dans `phil_privacy_consent_proof` : l'identifiant du choix, la version du
texte, ce qui a été accordé, la date et si le signal était présent. Elle ne nomme personne et ne contient aucune
adresse. Sans base de données, la preuve est une ligne de journal. Retirez les anciennes preuves par une règle de
conservation sur le stockage `phil_privacy_consent_proof`.

Une page qui lit le consentement reçoit `Vary: Cookie, Sec-GPC`, pour qu'un cache partagé ne remette pas la page d'une
personne à une autre.

## Les pages dans un cache partagé, et ESI

Dans une page gardée par un mandataire inverse, c'est le fragment qui lit le consentement qui reçoit le `Vary`, et non
la page autour. Donnez à ce fragment `Cache-Control: private, no-store` : le mandataire garde la page et redemande le
fragment à chaque fois. Le `HttpCache` de Symfony porte les deux en-têtes sur la page assemblée ; avec un autre
mandataire, vérifiez qu'aucun cache devant lui ne garde cette page.

N'appelez pas `privacy_consent_banner()` dans un fragment : sans JavaScript, son formulaire ramène à l'adresse du
fragment.

## Sans JavaScript, et avec

Chaque décision est un simple `POST` qui revient à la page par un `303` : `accept`, `refuse`, `save` avec les cases
cochées, ou `grant` avec une `category`, ajoutée à celles déjà accordées, qui est le bouton d'un cadre bloqué. Chacune
est protégée par un jeton CSRF sans état, pour qu'un visiteur à qui l'on ne demande que son avis sur les témoins ne
reçoive pas de session.

Le contrôleur Stimulus `phil--privacy-bundle--consent` envoie le même formulaire en arrière-plan. La bannière se ferme,
l'événement `phil--privacy-bundle--consent:changed` donne les catégories en vigueur, et les
`<template data-privacy-consent>` d'une catégorie nouvellement accordée sont placés dans la page. Un consentement retiré
recharge la page, la seule façon d'arrêter ce qu'un script a commencé. Une requête qui échoue retombe sur le formulaire
simple.

## Retirer un consentement

Un navigateur garde un témoin par nom, domaine et chemin : un témoin qu'un script a posé sous `/shop`, ou pour tout le
domaine, survit à un `Set-Cookie` qui l'expire sous `/`. Une décision qui reprend une catégorie — accordée par le choix
précédent, refusée par celui-ci — expire chacun de ses témoins sur la même réponse dans chaque variante que déclare
l'inventaire : chaque `path`, `/` toujours compris, avec chaque `domain` et avec l'hôte seul (voir
[L'inventaire des témoins](cookie-inventory.md)). Un témoin d'une catégorie refusée que le navigateur a envoyé quand
même est expiré de la même façon, retiré ou non ; une famille (`_pk_id.*`) est connue par les noms que le navigateur a
envoyés. Les témoins d'une catégorie nécessaire, celui de la session compris, ne sont jamais touchés.

Le stockage local et le stockage de session sont hors de portée du serveur : la réponse JSON nomme ce que les
catégories refusées y gardent, sous `forget`, et le contrôleur Stimulus le retire — un nom qui finit par `*` est un
préfixe.

Les autres onglets du site apprennent la décision par un `BroadcastChannel`, `phil-privacy-consent` : un consentement
retiré les recharge et vide ce qu'ils gardent dans le stockage de session, une catégorie accordée s'y anime. Un onglet
que le navigateur a gelé ou mis dans son cache de navigation manque le message ; à son retour (`pageshow` depuis ce
cache, `resume`), il relit le choix depuis la page des choix, qui répond `{"granted": […]}` à
`Accept: application/json`. Pour qu'une page où l'on ne demande plus rien écoute quand même, `privacy_consent_banner()`
y rend `consent/sync.html.twig`, un élément caché qui porte le contrôleur.

## Votre propre balisage

Remplacez `templates/bundles/PhilPrivacy/consent/banner.html.twig` et `consent/page.html.twig`, ou donnez aux pages
votre mise en page avec `pages.layout`. Les textes sont dans le domaine de traduction `phil_privacy`, en anglais et en
français. Un remplacement garde le refus aussi visible que l'acceptation.
