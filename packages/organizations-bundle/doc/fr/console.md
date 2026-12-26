<!-- phil-dev source-sha256=6e814b3cc364e0f1b1cf590944668e8d1ad300ac3e76bb734f340c82432c4b92 -->
# Console

Avec `symfony/console`, le bundle enregistre cinq commandes. Elles affichent des identifiants, des *slugs*, des noms
et des rôles, rien d'autre d'un membre.

## `phil:organizations:list`

```sh
bin/console phil:organizations:list --status=active --limit=50 --after=acme
```

Les organisations par *slug*, une page à la fois : identifiant, *slug*, nom, statut et domaine vérifié. `--status` vaut
`active` ou `archived`, les deux quand il est omis ; `--limit` va de 1 à 1000, 100 par défaut ; `--after` est le *slug*
après lequel la page commence.

## `phil:organizations:show`

```sh
bin/console phil:organizations:show acme-guild
```

Une organisation par identifiant ou par *slug* : son nom, son statut, sa création et son domaine, le nombre de membres,
de propriétaires et d'équipes qu'elle compte, le nombre d'invitations encore utilisables, et ses propriétaires — avec un
avertissement quand elle a moins de propriétaires que `recommended_owners`. La commande échoue sur une organisation
inconnue.

## `phil:organizations:check-owners`

```sh
bin/console phil:organizations:check-owners --limit=100
```

Les organisations qui ont moins de propriétaires que recommandé, celles qui n'en ont aucun d'abord. La commande **échoue
quand l'une n'a aucun propriétaire** — son dernier propriétaire a été effacé —, afin qu'une exécution planifiée alerte
l'opérateur ; avoir moins de propriétaires que recommandé n'est qu'un avertissement.

## `phil:organizations:purge-invitations`

```sh
bin/console phil:organizations:purge-invitations --retention=30
```

Supprime les invitations expirées ou révoquées depuis plus longtemps que la durée de conservation, en jours,
`purge_retention` par défaut. Exécutez-la chaque jour depuis le planificateur ou cron.

## `phil:organizations:sync-access`

```sh
bin/console phil:organizations:sync-access acme-guild other-guild
bin/console phil:organizations:sync-access --all
bin/console phil:organizations:sync-access acme-guild --tenant=east
```

Avec `phil/access-bundle` seulement. Ramène le modèle d'accès à ce que disent les adhésions, pour les organisations
nommées par identifiant ou *slug*, ou pour toutes : les droits qui manquent sont donnés, ceux qui restent après un départ
sont retirés. Chaque organisation est comparée sous son verrou, avec ses équipes et ses unités, et la commande affiche
combien de tuples elle a écrits et supprimés. La lancer deux fois ne change rien de plus.

Lancez-la une fois après [la mise à niveau vers la 0.5](upgrading.md#de-la-04-à-la-05), et après avoir restauré la
sauvegarde de l'une des deux bases de données. Les relations des rôles appartiennent au bundle : un tuple qu'une
application a écrit elle-même sur `organization#admin` est supprimé.

Quand les tuples sont partitionnés par locataire, la commande travaille dans son locataire, et `--all` est refusé : une
organisation ne dit pas de quel locataire elle est. Un rôle sorti de la configuration n'accorde rien ; ses tuples sont
supprimés tant qu'une adhésion le nomme encore.
