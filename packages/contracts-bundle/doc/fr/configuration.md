<!-- phil-dev source-sha256=ee6940df80fd3a41f96c718e16a78c890d6e220a209777318f7eb6f620b461ff -->
# Configuration

La configuration du bundle se trouve sous `phil_contracts` :

```yaml
# config/packages/phil_contracts.yaml
phil_contracts:
    signing_days: 30
    reminders:
        every_days: 7
        ending_days: 30
        batch: 500
    templates:
        volunteer:
            version: 3
            title: Volunteer agreement
            format: markdown
            signers: [volunteer, coordinator]
            order: sequential
            signing_days: 14
            term_months: 12
            body: |
                # Volunteer agreement

                {{ volunteer }} helps at {{ event }} from {{ start }}.
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `signing_days` | `30` | Combien de jours, de 1 à 366, les signataires ont pour signer à partir de l'envoi, sauf si un gabarit dit autrement. |
| `reminders.every_days` | `7` | Combien de jours, de 1 à 366, après son dernier lien un signataire qui n'a pas signé en reçoit un nouveau. |
| `reminders.ending_days` | `30` | Combien de jours, de 1 à 366, avant sa fin un contrat en vigueur est avisé qu'il prend fin. |
| `reminders.batch` | `500` | Combien de contrats ou de signataires chaque étape d'un passage traite au plus, de 1 à 10 000. |
| `templates` | `{}` | Les gabarits, par code : 1 à 64 lettres minuscules, chiffres, `.`, `_` ou `-`. |

Chaque gabarit :

| Option | Valeur par défaut | Effet |
|---|---|---|
| `version` | `1` | Augmentée à chaque changement du texte : un contrat garde la version d'où il a été rédigé. |
| `title` | obligatoire | Le titre du contrat, de 1 à 255 caractères. |
| `format` | `text` | `text`, `markdown` ou `html` : comment la valeur d'un champ est échappée dans le corps. |
| `body` | obligatoire | Le texte, ses champs écrits `{{ nom }}`. |
| `signers` | obligatoire | Les rôles qui signent, chacun de 1 à 32 lettres minuscules, chiffres, `_` ou `-`, dans l'ordre où un contrat séquentiel les sollicite. |
| `order` | `sequential` | `sequential` : un signataire après l'autre ; `parallel` : tous à la fois. |
| `signing_days` | `null` | Combien de jours, de 1 à 366, les signataires ont pour signer ; le `signing_days` du bundle si `null`. |
| `term_months` | `null` | Combien de mois, de 1 à 120, dure le contrat une fois signé ; aucune fin si `null`. |

Un gabarit erroné échoue à la construction du conteneur.
