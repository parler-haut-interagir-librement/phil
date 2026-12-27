<!-- phil-dev source-sha256=d88a015d9eaaf8e3d4f3e85365d095f6215a7086c11a6b90e49a1fdd6116cb0a -->
# Vie privée

## Ce qui est gardé

| Table | Sur une personne |
|---|---|
| `phil_editorial_item` | L'identifiant de l'auteur ou de l'autrice, et ce qu'un titre dit de quelqu'un. |
| `phil_editorial_batch` | Rien, sauf ce qu'un titre dit de quelqu'un. |
| `phil_editorial_feed_token` | L'identifiant du compte, le moment où son adresse a été créée, et l'empreinte de son secret. |

Le bundle ne garde aucun historique de qui a changé quoi.

## Export et effacement

Avec `phil/privacy-bundle`, le module `editorial_calendar` répond aux demandes :

- **Export** : les éléments dont la personne est l'auteur ou l'autrice, et le moment où son adresse secrète a été créée.
- **Effacement** : les éléments restent, sous l'auteur `erased` ; l'adresse secrète est supprimée. Supprimez vous-même un
  élément dont le titre nomme la personne.

Le sujet de la demande doit être l'identifiant gardé : l'auteur des éléments et, pour l'adresse secrète, ce que
`CalendarAccess::person()` retourne. Quand vos comptes se connectent avec une adresse courriel, cette méthode retourne
l'adresse par défaut : écrivez un `CalendarAccess` qui retourne l'identifiant de vos demandes de vie privée.
