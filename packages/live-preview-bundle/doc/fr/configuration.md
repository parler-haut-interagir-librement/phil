<!-- phil-dev source-sha256=727669985ec37658db9e38bd5e064d728cb1b719d04fd3d9605a1ae1093d02af -->
# Configuration

La configuration du bundle se trouve sous `phil_live_preview` :

```yaml
# config/packages/phil_live_preview.yaml
phil_live_preview:
    attribute: EDIT
    debounce: 400
    devices:
        phone: { width: 390, height: 844 }
        wide: { label: 'Wide screen', width: 1920, height: 1080 }
    checks:
        accessibility: true
        title: { min: 10, max: 60 }
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun, et un gabarit qui appelle une fonction Twig du bundle échoue alors. |
| `attribute` | `EDIT` | L'attribut demandé à vos voters : qui l'a sur un contenu peut en voir l'aperçu. |
| `debounce` | `400` | Le temps d'attente du panneau après le dernier changement, en millisecondes, de 100 à 10000. |
| `max_bytes` | `1048576` | La taille de la saisie qu'un aperçu lit, en octets, de 1024 à 16777216. |
| `max_fields` | `2000` | Le nombre de champs qu'un aperçu lit, jusqu'à 10000. |
| `devices` | `phone`, `tablet`, `desktop` | Les tailles offertes en plus de la pleine largeur, par nom ; les vôtres les remplacent toutes. |
| `devices.*.label` | `null` | Le nom affiché de la taille ; sans lui, son nom de configuration, traduit pour les trois tailles par défaut. |
| `devices.*.width`, `devices.*.height` | requis | La taille en pixels CSS, de 120 à 7680. |
| `checks.accessibility` | `true` si installé | Énumère ce que `phil/accessibility-check` trouve dans la page. |
| `checks.title.enabled` | `true` | Vérifie le `title` de la page. |
| `checks.title.min`, `checks.title.max` | `10`, `60` | La longueur attendue du titre, en caractères ; `min` ne dépasse pas `max`. |

Les tailles par défaut sont 390 × 844 pour `phone`, 820 × 1180 pour `tablet` et 1280 × 800 pour `desktop`.

## Qui peut voir un aperçu

Le droit d'aperçu est le droit de modifier : le bundle demande `attribute`, `EDIT` par défaut, à vos voters, sur le
contenu que `PreviewTarget::subject()` retourne. Quand aucun voter ne répond, l'aperçu est refusé. Écrivez-y le nom que
vos voters donnent à ce droit, si ce n'est pas `EDIT`. La question se pose aussi pour un contenu nouveau : votre voter
reçoit un objet qui n'est pas enregistré et n'a pas encore d'auteur.

Pour ouvrir aussi l'aperçu à qui peut lire un contenu, demandez plutôt ce droit :

```yaml
# config/packages/phil_live_preview.yaml
phil_live_preview:
    attribute: VIEW
```

Une personne qui peut lire un contenu sans pouvoir le modifier peut alors le voir rendu par votre site avec sa propre
saisie, jamais enregistrée.
