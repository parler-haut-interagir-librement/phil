<!-- phil-dev source-sha256=f38f300359074f11b29ce0d486570df9f6a6a70f3c6e17ec14eaa1ddfdd4c480 -->
# Configuration

La configuration du bundle se trouve sous `phil_mentoring` ; chaque option a une valeur par défaut, le bundle ne
demande donc aucun fichier :

```yaml
# config/packages/phil_mentoring.yaml
phil_mentoring:
    max_mentees: 5
    max_suggestions: 10
```

| Option | Défaut | Bornes | Ce qu'elle fait |
|---|---|---|---|
| `max_mentees` | `5` | 1 à 100 | Le plus de mentorats qu'un profil de mentor peut déclarer mener à la fois ; une capacité plus grande est refusée. |
| `max_suggestions` | `10` | 1 à 50 | Le plus de mentors qu'une suggestion rend, quelle que soit la limite demandée. |

D'autres bornes sont fixes, pour qu'aucune requête ne croisse sans limite : une suggestion lit au plus 1 000 mentors
ouverts (`Mentoring::CANDIDATES`), une liste rend au plus 100 lignes (`Mentoring::MAX_LIST`), un profil déclare au plus
20 sujets et 10 langues, une entente au plus 10 objectifs de 200 caractères, une rencontre dure au plus 24 heures et une
note tient au plus 10 000 caractères.
