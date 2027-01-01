<!-- phil-dev source-sha256=a1393abda625088aef079cbe44c9cd606627895cc70d6c4aa0223cbedeb91c83 -->
# Configuration

```yaml
# config/packages/phil_directory.yaml
phil_directory:
    genres:
        podcast: { path: podcasts, title: Podcasts }
        shop:    { path: shops/local, title: Local shops }
    relations:
        heard_on: { from: shop, to: podcast, multiple: false, title: Heard on, inverse_title: Shops heard here }
    admin_role: ROLE_ADMIN
    publish_every_change: false
    page_size: 50
    waiting_claims: 3
    claim_proof_months: 6
    sitemap_locale: '%kernel.default_locale%'
    allow_localhost: false
    words:
        new: new
        edit: edit
        editors: editors
        history: history
        publish: publish
        refuse: refuse
        confirm: confirm
        claim: claim
        claims: claims
        nearby: nearby
```

| Clé | Valeur par défaut | Signification |
|---|---|---|
| `genres` | aucune | Les genres, par clé : une lettre minuscule suivie d'au plus 63 lettres minuscules, chiffres ou traits de soulignement. Chacun a un `path`, débarrassé de ses barres obliques, et un `title`, et peut avoir `fields`, `categories`, `opening_hours`, `list_closed`, `contact_details`, `claims`, `reports`, `nearby`, `contacts`, `prices` et `listed` : voir [Ce qu'un genre ajoute](#ce-quun-genre-ajoute). |
| `relations` | aucune | Les relations entre genres, par clé — de la même forme que celle d'un genre. Chacune a un genre `from` et un genre `to`, tous deux déclarés, un `title` et un `inverse_title`, et `multiple`, `true` par défaut. Voir plus bas. |
| `admin_role` | `ROLE_ADMIN` | Le rôle qui administre le répertoire : il publie, modifie toutes les fiches et nomme des rédacteurs sur n'importe laquelle. |
| `publish_every_change` | `false` | Publie sur-le-champ la modification d'un auteur ou d'un rédacteur au lieu de la conserver comme brouillon pour un administrateur. |
| `page_size` | `50` | Le nombre de fiches qu'énumère une page d'un genre, de 1 à 500. |
| `waiting_claims` | `3` | Combien de demandes d'une personne attendent un administrateur à la fois ([Réponses, signalements et demandes](claims-and-reports.md#les-demandes)). |
| `claim_proof_months` | `6` | Combien de mois la preuve d'une demande et le motif d'un refus restent après la réponse, de 1 à 120 ; `phil:directory:purge-claims` les efface ensuite ([Ce qu'une demande garde](claims-and-reports.md#ce-quune-demande-garde)). |
| `sitemap_locale` | `%kernel.default_locale%` | La locale dont le plan du site énumère les fiches publiées. |
| `allow_localhost` | `false` | Si les pages du plan du site peuvent être sur `localhost` ou sous `.localhost`, que `phil/sitemap` refuse autrement : `true` sous `when@dev` et `when@test` seulement. |
| `words` | anglais | Les mots des adresses : `podcasts/new`, `podcasts/{id}/edit`. Un site en français écrit `ajouter`, `modifier`. |

## Les genres partagent une table

Chaque fiche se trouve dans `phil_directory_listing`, avec son genre dans une colonne indexée. Un genre n'est pas une
classe : en ajouter un demande une ligne de configuration, et une fiche garde son genre à vie. Retirer un genre de la
configuration masque ses fiches et laisse leurs lignes en place.

## Ce qu'un genre ajoute

Chaque option est facultative et propre à un genre. Le bundle qu'elle nomme n'est nécessaire qu'à un genre qui a
l'option ; le conteneur dit lequel installer lorsqu'il manque.

```yaml
phil_directory:
    genres:
        museum:
            path: museums
            title: Museums
            fields: museum
            categories: museums
            opening_hours: true
            list_closed: false
            contact_details: true
```

| Option | Valeur par défaut | Ce qu'elle ajoute | Exige |
|---|---|---|---|
| `fields` | aucune | Les champs d'un schéma de `phil_custom_fields.schemas`, dans le formulaire et sur la page | `phil/custom-fields-bundle` |
| `categories` | aucune | Les catégories sous la catégorie de cette clé, dans le formulaire, sur la page et comme filtre de la liste, `?category=` | `phil/taxonomy-bundle` |
| `opening_hours` | `false` | Les heures d'ouverture, dans le formulaire et sur la page | `phil/opening-hours-bundle` |
| `list_closed` | `true` | Si la liste du genre montre les fiches fermées | — |
| `contact_details` | `false` | Si la page montre à tout le monde l'adresse postale et les moyens de joindre la fiche ([Fiches](listings.md#ladresse-et-la-fiche-de-contact)) | — |
| `claims` | `false` | Si une personne connectée peut dire qu'une fiche est la sienne, un administrateur décidant ensuite ([Les demandes](claims-and-reports.md#les-demandes)) | — |
| `reports` | `false` | Si une personne connectée peut signaler qu'une fiche n'est plus à jour ([Les signalements](claims-and-reports.md#les-signalements)) | `phil/moderation-bundle` |
| `nearby` | `false` | Si le genre a une page de ses fiches par distance ([Les fiches par distance](nearby.md)) | — |
| `contacts` | `false` | Des cartes de contact, une par personne ou par rôle, chacune publique ou réservée ([Fiches](listings.md#les-cartes-de-contact-des-personnes-et-des-rôles)) | — |
| `prices` | `false` | Les prix, dans le formulaire et sur la page ([Fiches](listings.md#les-prix)) | `phil/money-bundle` |
| `listed` | `false` | Si une nouvelle fiche est listée tout de suite, plutôt que trouvée seulement par qui a son adresse ([Fiches](listings.md#qui-trouve-une-fiche)) | — |

- Les champs, les catégories, les heures, les cartes de contact et les prix appartiennent à la version, comme tous les
  champs : la modification d'un auteur attend comme brouillon, sauf si `publish_every_change` est actif. Toutes les
  langues les partagent.
- `listed: true` convient à un genre qui ne liste que des commerces. Une fiche qui parle d'une personne, d'un groupe ou
  d'un lieu habité est trouvée par les autres quand son auteur le dit.
- Les devises des prix sont celles de `phil_money.currencies`, dans leur ordre.
- Le formulaire offre les champs publics du schéma, et la page montre ceux que le visiteur peut voir et qui ont une
  valeur : un champ vide n'est pas montré. Un schéma qui a un champ secret est refusé, car les versions gardent les
  valeurs en clair.
- Les catégories sont une branche de l'arbre du site : `museums` est la clé de la catégorie sous laquelle elles sont, qui
  n'est pas offerte elle-même. Une fiche prend ses catégories dans `phil/taxonomy-bundle`, comme ressource `listing`, à
  la publication de la version qui les nomme ; celles qu'elle a hors de la branche ne sont pas touchées.
- Retirer une option cache ce qui est enregistré, et le laisse dans les lignes.

## Les relations entre genres

Une relation indique qu'une fiche d'un genre est liée à des fiches d'un autre : un GN se joue sur des terrains de GN, un
terrain de GN accueille plusieurs GN.

```yaml
phil_directory:
    genres:
        larp:      { path: larps, title: Larps }
        larp_site: { path: larp-sites, title: Larp sites }
    relations:
        played_at:
            from: larp
            to: larp_site
            title: Played at
            inverse_title: Larps played here
```

- La relation s'écrit sur la fiche de `from`, dans son formulaire : un choix parmi les fiches publiées de `to`,
  plusieurs sauf avec `multiple: false`. Les fiches qu'elle nomme déjà restent parmi les choix, publiées ou non, afin
  que l'enregistrement du formulaire les conserve ; une relation qui devient `multiple: false` garde la première.
- Elle est montrée sur les deux : sous `title` sur le GN, sous `inverse_title` sur chaque terrain de GN qu'elle nomme.
- Elle appartient à la version, comme chaque champ : la modification d'un auteur attend comme brouillon, sauf si
  `publish_every_change` est actif, et une page ne montre que ce qui est publié, des deux côtés.
- Quiconque peut modifier une fiche la lie à n'importe quelle fiche de l'autre genre, qui la montre alors sous son titre
  inverse : l'administrateur qui publie la modification est celui qui la vérifie. Avec `publish_every_change`, personne
  ne la vérifie.
- Deux genres peuvent avoir plusieurs relations, et un genre peut être lié à lui-même ; une fiche n'est jamais liée à
  elle-même.
- Retirer une relation de la configuration la masque ; la prochaine modification d'une fiche qui porte `related` la
  retire de ses données.
