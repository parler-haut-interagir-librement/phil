<!-- phil-dev source-sha256=fd2424edd3c61b03aed4a7238c6b392b8c1d9ba3a56f9a60d5c2f5e72d757d00 -->
# Soumettre

## Ce qui est mis en file

`IndexNow::queue()` prend un `PagePublished` ou un `PageRetired` et met en file l'adresse canonique de la page quand
toutes ces conditions tiennent :

| Condition | Pourquoi |
|---|---|
| L'événement dit que la page peut être indexée | Une page marquée `noindex` n'est jamais annoncée, en ligne ou retirée. |
| Un site déclaré a l'hôte de l'adresse | Les moteurs ne prennent que les adresses de l'hôte auquel la clé appartient. |
| La clé du site répond de l'adresse | Un fichier de clé dans un dossier ne répond que des adresses de ce dossier, de même schéma et de même port. |
| La file tient moins de 100 000 adresses | Un point d'accès longtemps en panne ne doit pas remplir la mémoire ; une file pleine journalise un avertissement. |

Une page retirée est annoncée comme une page publiée : les moteurs reviennent, constatent son départ et la retirent.
Seule l'adresse canonique est annoncée, puisque c'est elle que portent les événements ; une copie servie à une autre
adresse ne l'est pas.

`queueUrl()` met en file une adresse dont l'application sait qu'elle a changé sans événement, aux mêmes conditions.
Les deux disent si l'adresse est en file. Une adresse déjà en file y reste une fois, peu importe combien de fois elle
revient.

## Les requêtes

`flush()` soumet les adresses en file :

- une requête par hôte, avec la clé de ce site, et l'emplacement de sa clé quand le fichier n'est pas à la racine ;
- 10 000 adresses au plus par requête, la limite du protocole ; au-delà, plusieurs requêtes ;
- chaque adresse une fois, écrite sous sa forme canonique.

Le corps est le JSON que nomme le protocole, posté en UTF-8 :

```json
{"host":"example.org","key":"a1b2c3d4e5f6a7b8","urlList":["https://example.org/fr/news/opening"]}
```

`HttpSubmissionSender` ne suit aucune redirection et attend dix secondes au plus par défaut, pour chaque requête.

## Les réponses

Chaque requête finit en un `SubmissionResult` : l'hôte, le nombre d'adresses, l'`Outcome` et le code d'état.

| Code | `Outcome` | Pris | Ensuite |
|---|---|---|---|
| 200 | `Accepted` | oui | — |
| 202 | `KeyPending` | oui, le fichier de clé reste à vérifier | — |
| 400 | `BadRequest` | non | abandonné |
| 403 | `KeyInvalid` | non : le fichier de clé manque ou ne tient pas la clé | abandonné |
| 422 | `UrlsRefused` | non : une adresse n'est pas de l'hôte, ou la clé n'en répond pas | abandonné |
| 429 | `Throttled` | non | remis en file |
| autre | `Failed` | non | remis en file |
| aucun | `Unreachable` | non | remis en file |

Ce qui est remis en file part au prochain envoi du même processus, après les adresses qui attendaient. Ce qui est
abandonné serait refusé de nouveau : le journal dit à l'application quoi corriger, le plus souvent un fichier de clé.

Toutes les requêtes vont au même point d'accès : un envoi s'arrête donc au premier `Throttled` ou `Unreachable`, et le
reste demeure en file, sans requête ni résultat. L'appel suivant réessaie aussitôt : un processus qui dure, comme un
worker Messenger, attend avant de vider la file de nouveau quand un résultat est `isRetryable()`. `phil/indexnow-bundle`
le fait.

## Quand vider la file

La file rassemble les changements d'une rafale pour qu'ils fassent une requête. Elle vit dans la mémoire du processus :
celui qui a mis les adresses en file est celui qui les envoie, et ce qui est encore en file à sa fin est perdu.
L'application choisit quand :

- une fois chaque réponse envoyée, depuis l'événement `kernel.terminate` de Symfony, pour que le visiteur ne l'attende
  jamais ;
- à la fin d'une commande de console qui publie des pages ;
- dans le worker Messenger dont les gestionnaires les publient, après un message.

Une tâche planifiée est un autre processus, dont la file est vide : elle retrouve elle-même les pages changées depuis son
dernier passage, donne chacune à `queueUrl()`, puis vide la file. Elle rassemble plus de changements et fait moins de
requêtes.

`phil/indexnow-bundle` vide la file après chaque réponse, chaque commande de console et chaque message qu'un
travailleur Messenger traite.

Les moteurs demandent qu'une même adresse ne soit pas soumise de nombreuses fois par jour : un envoi toutes les
quelques minutes suffit.

## Le journal

Chaque requête écrit une ligne : `info` quand le point d'accès a pris les adresses, `warning` sinon, avec le contexte
`host`, `urls` (le nombre), `outcome` et `status`. Ni les adresses ni rien d'un visiteur n'est journalisé.
