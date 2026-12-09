<!-- phil-dev source-sha256=ff9919560031032ac0b92a8b5fdeda9f6889db2a10817737a170ddd897cd6812 -->
# Le registre des anonymisations

Au Québec, une entreprise dont les fins sont accomplies détruit le renseignement personnel, ou l'anonymise pour
l'utiliser à des fins sérieuses et légitimes (article 23 de la *Loi sur la protection des renseignements personnels
dans le secteur privé*, chapitre P-39.1). Le *Règlement sur l'anonymisation des renseignements personnels* (chapitre
A-2.1, r. 0.1) dit comment, et demande un registre de ce qui a été anonymisé. Le bundle tient ce registre ; il ne calcule
aucun risque et n'anonymise rien.

La destruction reste la voie par défaut, et ne demande aucun registre : le calendrier de conservation purge ce qui a
servi ([retention.md](retention.md)). Une copie faite avec `phil:privacy:anonymize` n'est pas non plus un renseignement
anonymisé : elle garde ses clés, et reste un renseignement personnel
([anonymization.md](anonymization.md#au-québec-la-copie-reste-un-renseignement-personnel)). N'activez le registre que
lorsque l'entreprise anonymise vraiment des renseignements pour les garder.

## Ce que demande le Québec

| Article du r. 0.1 | Ce qu'il demande | Ce que garde le bundle |
|---|---|---|
| 3 | Les fins auxquelles servira le renseignement anonymisé, établies avant de l'anonymiser. | `--purposes`, obligatoire. |
| 4 | Le processus est supervisé par une personne compétente en la matière. | `--supervisor`, obligatoire : qui est cette personne. |
| 5 | Les identifiants directs sont d'abord retirés, puis une analyse préliminaire des risques de réidentification est faite. | Rien : le travail de la personne compétente. |
| 6 | Des techniques d'anonymisation reconnues par les meilleures pratiques, avec des mesures de protection et de sécurité proportionnées à la sensibilité, aux fins et à la diffusion du renseignement. | `--techniques` : les techniques employées et les mesures, obligatoires une fois l'analyse inscrite. |
| 7 | Une analyse des risques de réidentification — individualisation, corrélation, inférence — montre qu'il est raisonnable de prévoir, en tout temps, que la personne ne peut plus être identifiée, directement ou indirectement. | `--analysed` : la date où l'analyse a été complétée. Sans elle, la ligne n'est pas un renseignement anonymisé. |
| 8 | L'analyse est réévaluée périodiquement, au regard des avancées technologiques et des renseignements disponibles. | `--reassessed` : la date de la dernière réévaluation ; la suivante, une période après la dernière analyse, et un rappel une fois venue. |
| 9 | Un registre : une description des renseignements, les fins, les techniques et les mesures, et la date de l'analyse et de ses mises à jour. | La table `phil_privacy_anonymization` ; `phil:privacy:anonymizations` l'affiche. |

L'analyse elle-même appartient à la personne compétente : ce qui compte comme une prévision raisonnable, les techniques
qui suffisent, le moment où le renseignement n'est plus anonymisé. Le bundle garde ce qu'elle inscrit, et dit quand une
ligne n'a pas d'analyse ou a une réévaluation due.

## L'activer

```yaml
# config/packages/phil_privacy.yaml
phil_privacy:
    anonymization_register:
        enabled: true
        reassess_every: P1Y         # from the last analysis to the next reassessment
        reminder_frequency: 1 day   # how often the schedule warns about the reassessments due
```

Le registre demande l'horloge et un stockage : la table du bundle sur la connexion Doctrine DBAL, ou un service de
l'application nommé par `anonymization_register.store`. Une partie manquante fait échouer la construction. La table
vient avec le prochain `doctrine:migrations:diff` ([installation.md](installation.md#les-tables)).

Le règlement ne fixe aucune période pour les réévaluations ; `P1Y` est un défaut, pas une règle. La personne compétente
peut fixer la date de chaque ligne avec `--next-reassessment`.

## Inscrire une ligne

Une ligne est inscrite une fois les fins établies, avant que le renseignement soit anonymisé, puis complétée :

```bash
bin/console phil:privacy:anonymization --information="Orders of 2025, by postal area" \
    --purposes="Yearly sales study" --supervisor="Jane Roe, statistician"
# Line 0193… recorded, not anonymized: until the analysis of the re-identification risks is recorded (section 7),
# the information stays personal.

bin/console phil:privacy:anonymization --id=0193… \
    --techniques="Postal code cut to its first three characters; groups under 10 people suppressed" \
    --analysed=2026-11-20
# Line 0193… recorded, anonymized; next reassessment on 2027-11-20 (section 8).
```

Avec `--id`, les options données remplacent les valeurs de la ligne et les autres restent. `--analysed` ou
`--reassessed` fixe la prochaine réévaluation `reassess_every` après la date donnée, celle de la réévaluation quand les
deux le sont, sauf si `--next-reassessment`
la donne ; une mise à jour qui n'inscrit aucune nouvelle analyse garde la date déjà fixée. Une ligne est refusée quand il
lui manque ses fins ou sa personne compétente, quand elle inscrit une analyse sans ses techniques, une réévaluation sans
analyse, une analyse datée après maintenant, ou une prochaine réévaluation qui ne vient pas après la dernière analyse.

| Option | Ce qu'elle inscrit |
|---|---|
| `--id` | La ligne à mettre à jour ; une nouvelle ligne sans elle. |
| `--information` | Une description des renseignements personnels anonymisés. |
| `--purposes` | Ce à quoi servent les renseignements anonymisés (article 3). |
| `--supervisor` | La personne compétente qui supervise le processus (article 4). |
| `--techniques` | Les techniques employées, et les mesures de protection et de sécurité (article 6). |
| `--analysed` | La date où l'analyse des risques de réidentification a été complétée (article 7). |
| `--reassessed` | La date de la dernière mise à jour de cette analyse (article 8). |
| `--next-reassessment` | La date de la prochaine réévaluation. |

## L'état d'une ligne

| État | Quand |
|---|---|
| `not_anonymised` | Aucune analyse n'est inscrite : le renseignement est toujours personnel, au mieux dépersonnalisé. |
| `anonymised` | Une analyse est inscrite, et sa prochaine réévaluation n'est pas venue. |
| `reassessment_due` | La date de la prochaine réévaluation est venue : tant qu'elle n'est pas inscrite, l'entreprise ne peut pas montrer que le renseignement est toujours anonymisé. |

Une réévaluation qui trouve que le renseignement peut de nouveau être réidentifié met fin à son usage anonymisé :
l'entreprise le détruit, ou l'anonymise de nouveau avec une autre analyse. Le registre n'en décide pas.

## Afficher le registre et les rappels

```bash
bin/console phil:privacy:anonymizations                # Markdown, the copy to hand to the Commission
bin/console phil:privacy:anonymizations --format=json
bin/console phil:privacy:anonymizations --due          # only the reassessments that have come; fails when there is one
```

Avec `symfony/scheduler` et un bus de messages, le calendrier `phil_privacy` avertit dans le journal, à
`reminder_frequency`, pour chaque ligne dont la réévaluation est venue, en nommant la ligne par son identifiant
seulement ; l'avertissement revient à chaque passage jusqu'à ce que la réévaluation soit inscrite. Sans journal, le
rappel est retiré du calendrier, et `--due`, lancé par cron, donne la même réponse par son code de sortie.

## Ce qui n'est pas couvert

- Calculer un risque, retirer des identifiants ou appliquer une technique : `ip-anonymizer` offre des techniques, le
  `SmallNumberSuppression` d'`analytics-bundle` masque les petits nombres, et aucun ne rend à lui seul un renseignement
  anonymisé.
- Dépublier un jeu de données dont la réévaluation échoue : le travail du code qui le publie.
- Le registre des traitements de l'application
  ([export-and-erasure.md](export-and-erasure.md#le-registre-des-traitements)), qui est un autre registre.
