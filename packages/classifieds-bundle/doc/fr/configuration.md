<!-- phil-dev source-sha256=85003f4342fa64462c065e0f9bd70f1edec76a094631c80e174d6c02348f562b -->
# Configuration

La configuration du bundle se trouve sous `phil_classifieds` :

```yaml
# config/packages/phil_classifieds.yaml
phil_classifieds:
    lifetime_days: 30
    edit_hours: 24
    currencies: [CAD, USD]
    photos:
        max: 8
    categories:
        games:
            label: 'category.games'
            fields:
                condition:
                    type: choice
                    label: 'field.condition'
                    required: true
                    choices: { new: 'condition.new', used: 'condition.used' }
                players: { type: number, label: 'field.players', min: 1, max: 100 }
                complete: { type: flag, label: 'field.complete' }
        toys:
            label: 'category.toys'
            notice:
                links:
                    en: 'https://recalls-rappels.canada.ca/en'
                    fr: 'https://recalls-rappels.canada.ca/fr'
        knives:
            label: 'category.knives'
            minimum_age: 18
    meeting_places:
        police_station:
            label: 'place.police_station'
            address: '495, boulevard Louis-XIV, Québec'
            neutral_zone: true
            note: 'place.police_station_note'
            link: 'https://www.ville.quebec.qc.ca/citoyens/police/intervention/services/zone-rencontre-neutre.aspx'
```

Une erreur dans les catégories ou les lieux de rencontre, une devise qui n'existe pas ou un nombre hors de ses bornes
arrête la construction du conteneur, avec un message qui dit quoi corriger. Mettez entre guillemets un libellé fait
seulement de chiffres, comme celui d'une taille : `choices: { 38: '38', 39: '39' }`.

## La vie d'une annonce

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. Les entités restent mappées. |
| `kind` | `classifieds` | Le genre d'annonce, distinct des autres genres du site. |
| `lifetime_days` | `30` | Combien de temps une annonce reste publiée : 1 à 365 jours. |
| `reminder_days` | `3` | Combien de jours avant l'expiration l'auteur reçoit un rappel, moins que `lifetime_days` ; `0` pour aucun rappel. |
| `extension_days` | `30` | Combien de jours ajoute une prolongation : 1 à 365. |
| `max_extensions` | `3` | Combien de fois une annonce peut être prolongée ou relancée : 0 à 52. |
| `edit_hours` | `24` | Combien de temps l'auteur peut modifier une annonce après sa publication ou sa dernière relance : 1 à 8 760 heures ; `0` sans limite. |
| `moderation` | `after_publication` | `after_publication`, ou `before_publication` pour qu'une personne lise d'abord chaque annonce. |
| `reports_to_hide` | `3` | Combien de signalements de membres cachent une annonce jusqu'à la décision de la modération : 1 à 100. |
| `minimum_age` | aucun | L'âge le plus jeune qui peut répondre à une annonce. |
| `max_open_responses` | `50` | Combien de réponses en attente et acceptées prend une annonce. |
| `closed_days` | `7` | Combien de temps reste la page d'une annonce vendue, donnée ou échangée, marquée ainsi : 0 à 90 jours. |
| `retention_days` | `365` | Combien de temps est gardée une annonce terminée, ou jamais soumise : 91 à 3 650 jours. |

## Les prix et les photos

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `currencies` | `[CAD]` | Les devises des prix ; la première est celle d'une recherche qui n'en nomme pas. |
| `photos.max` | `8` | Combien de photos prend une annonce : 0 à 24. |
| `photos.max_bytes` | `10485760` | La photo la plus lourde acceptée, en octets : au plus 52 428 800. |
| `photos.collection` | `classifieds` | La collection de `phil/media-bundle` qui garde les photos, et rien d'autre : des lettres minuscules, des chiffres, `_` ou `-`, en commençant par une lettre. |
| `photos.format` | `original` | Le format de `phil/media-bundle` dans lequel elles sont montrées. |

Les photos sont toujours servies en rendus WebP, `original` compris : la position et l'appareil, qu'un fichier peut
contenir, ne sortent pas avec elles.

## Les catégories

Chaque catégorie a une clé — des lettres minuscules, des chiffres, des traits d'union et des traits de soulignement, en
commençant par une lettre — et ces options. Un libellé est un message du catalogue de l'application, ou du texte simple.

| Option | Ce qu'elle fait |
|---|---|
| `label` | Le nom montré ; la clé s'il n'est pas donné. |
| `minimum_age` | L'âge le plus jeune qui peut répondre à une annonce de la catégorie. |
| `fields` | Ses champs, par leur clé : 20 au plus. |
| `notice.links` | L'adresse `https` de la liste officielle des rappels, par langue, ou une adresse pour toutes. |
| `notice.text` | La phrase de l'avertissement ; celle du bundle si elle n'est pas donnée. |

Chaque champ a un `type` :

| Type | Valeur d'une annonce | Recherche | Options |
|---|---|---|---|
| `choice` | Un des `choices`, ou plusieurs avec `multiple: true` | Un ou plusieurs d'entre eux | `choices`, `multiple` |
| `number` | Un nombre entier | Un nombre, ou un intervalle | `min`, `max` |
| `flag` | Oui ou non | Oui ou non | |

Avec `required: true`, l'auteur doit le remplir. Tout champ peut avoir un `label`.

Une catégorie retirée de la configuration garde ses annonces : elles se montrent sans ses champs, et leur auteur choisit
une autre catégorie en les modifiant.

## Les lieux de rencontre

Les lieux publics que le site propose pour la remise, par leur clé, 100 au plus ; aucun par défaut. Une clé suit la règle
de celles des catégories.

| Option | Ce qu'elle fait |
|---|---|
| `label` | Le nom montré, un message du catalogue de l'application ou du texte simple d'au plus 120 caractères ; la clé s'il n'est pas donné. |
| `address` | Obligatoire : son adresse, au plus 200 caractères. |
| `neutral_zone` | `true` pour une zone de rencontre neutre, qu'une ville ou sa police réserve à ces échanges ; la page le dit. |
| `note` | Ses heures ou ses règles, un message du catalogue de l'application ou du texte simple d'au plus 500 caractères. |
| `link` | L'adresse `https` de la page qui le présente. |

Lisez les règles d'un lieu avant de le proposer, et répétez-les dans sa `note`. La zone de l'exemple, à Québec, est
ouverte jour et nuit et permet 10 minutes de stationnement, mais [la ville](https://www.ville.quebec.qc.ca/citoyens/police/intervention/services/zone-rencontre-neutre.aspx)
précise qu'elle n'est pas surveillée en tout temps (page lue le 24 décembre 2026).
