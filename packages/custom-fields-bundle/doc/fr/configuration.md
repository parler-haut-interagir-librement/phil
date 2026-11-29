<!-- phil-dev source-sha256=b4f371b6cf306f3ca1bd1c41b83680c45743de9dcf4ab252d0f1716ddddc4cce -->
# Configuration

La configuration du bundle se trouve sous `phil_custom_fields` ; chaque option a une valeur par défaut, et le bundle
fonctionne sans aucune :

```yaml
# config/packages/phil_custom_fields.yaml
phil_custom_fields:
    schemas:
        course:
            fields: '%kernel.project_dir%/config/custom_fields/course.json'
            kits: '%kernel.project_dir%/config/custom_fields/course.kits.json'
        learner:
            fields: '%kernel.project_dir%/config/custom_fields/learner.json'
    staff_permission: ROLE_ADMIN
    max_definition_bytes: 4000000
    max_related: 10000
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `schemas` | aucune | Les schémas gardés dans des fichiers JSON, par nom : lettres minuscules, chiffres, `_`, `-` et `.`, à partir d'une lettre, 64 caractères au plus. Voir [Schémas](schemas.md). |
| `schemas.<name>.fields` | obligatoire | Le fichier JSON de l'ensemble de champs du schéma, au format de `JsonCodec`. |
| `schemas.<name>.kits` | `null` | Le fichier JSON de ses trousses, au même format ; un schéma sans trousses l'omet. |
| `staff_permission` | `ROLE_ADMIN` | La permission de l'audience du personnel — un rôle, ou un attribut que l'un de vos voters décide — ; `null` laisse chaque page choisir son audience. Voir [Visibilité](visibility.md). |
| `max_definition_bytes` | `4000000` | Le plus gros fichier JSON d'un ensemble de champs ou de trousses lu, de 64 octets à 64 Mo. |
| `max_related` | `10000` | Le plus grand nombre d'enregistrements d'une relation qu'une validation lit pour les agrégats des formules, de 1 à 1 000 000. |

Un nom de schéma hors du motif, un schéma sans `fields` ou une borne hors de son intervalle empêche le conteneur de se
construire, avec l'option nommée.
