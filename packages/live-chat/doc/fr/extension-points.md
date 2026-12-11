<!-- phil-dev source-sha256=97aa4e6b79ea95f913343d8651a59996cb74935e51a582c948250be5839a6ffe -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les clavardages ailleurs | Implémentez `Contract\LiveChatStoreInterface` et passez-le à `LiveChat`. |
| Dire quand un agent peut répondre | Implémentez `Contract\AvailabilityInterface` et passez-le en `$availability`. |
| Relayer un clavardage hors ligne au service d'assistance | Passez un `HelpdeskHandoff` en `$offline`, avec `phil/helpdesk-bundle` ; ou implémentez `Contract\OfflineHandoffInterface`. |
| Envoyer la transcription par courriel | Implémentez `Contract\TranscriptMailerInterface` et passez-le en `$mailer`. |
| Dire aux agents qu'un visiteur attend, mettre à jour la page de l'équipe | Écoutez `Event\ChatRequested`, `Event\ChatTaken`, `Event\ChatTransferred` et `Event\ChatClosed` sur le répartiteur PSR-14. |
| Compter les transcriptions envoyées | Écoutez `Event\TranscriptSent`. |
| Changer les bornes | Passez un `LiveChatLimits` en `$limits`. |
| Écrire la transcription autrement | Lisez le `Transcript` et ses lignes, ou donnez à `PlainTextTranscript` un fuseau horaire et des libellés. |
| Figer le temps | Passez une horloge PSR-20. |

## Implémenter le magasin

- Indexez les clavardages par identifiant ; gardez le statut, l'agent, les moments, le compte des transcriptions et la
  version.
- `update()` remplace le clavardage seulement quand la version gardée est celle donnée, en une seule requête —
  `UPDATE … WHERE id = ? AND version = ?` — et dit si une ligne a changé.
- Indexez le statut et le début, pour `queue()` et `queueLength()` ; l'agent et le statut, pour `activeOf()` ; le statut
  et la dernière activité, pour `idleSince()` ; le moment de fermeture, pour `purgeClosedBefore()`.
- Triez par moment, puis par identifiant, pour que deux clavardages du même moment viennent dans un ordre stable.
- `purgeClosedBefore()` supprime les clavardages qu'il rend, et rien d'autre.
- La bibliothèque vérifie chaque identifiant, chaque borne et chaque droit avant d'appeler le magasin : le magasin garde
  ce qu'on lui donne.
