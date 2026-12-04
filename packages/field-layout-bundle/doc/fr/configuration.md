<!-- phil-dev source-sha256=bb57897541a8e50e3410557f80a83cc4961f748e6e5e928bfc7a6d1713c32cf7 -->
# Configuration

La configuration du bundle se trouve sous `phil_field_layout` :

```yaml
# config/packages/phil_field_layout.yaml
phil_field_layout:
    layouts:
        course: '%kernel.project_dir%/config/field_layouts/course.yaml'
        session: { file: '%kernel.project_dir%/config/field_layouts/session.json' }
        learner: { class: App\Form\LearnerLayout, context: [is_staff] }
    permissions:
        is_staff: ROLE_ADMIN
    cache: cache.system
    max_definition_bytes: 1048576
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `layouts` | `{}` | Les mises en page de la configuration, par nom. Un texte, ou `file`, est un fichier YAML (`.yaml`, `.yml`) ou JSON (`.json`) dont la définition déclare son propre contexte ; `class` est une classe qui déclare la mise en page par `#[LayoutTab]` et `#[Place]`, avec les variables de contexte de ses conditions dans `context`. Un nom est une lettre minuscule, puis jusqu'à 63 lettres minuscules, chiffres, `_`, `-` ou `.`. |
| `permissions` | `{}` | Variables de contexte accordées par Symfony Security, par nom : vraies quand l'attribut est accordé à la personne, fausses autrement et sans Security. |
| `cache` | `cache.system` | Le pool de cache qui garde les définitions décodées des fichiers entre les requêtes, sous leur chemin, leur taille et leur date de modification ; `null`, ou un pool que l'application n'a pas, lit chaque fichier une fois par requête. |
| `max_definition_bytes` | `1048576` | Le plus gros fichier de définition lu, de 64 octets à 64 000 000. |

Voir [Mises en page](layouts.md) pour les définitions et [Contexte](context.md) pour les variables de contexte.
