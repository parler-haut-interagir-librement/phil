<!-- phil-dev source-sha256=66f315733a5b83bb3c39cad7484ff45befe1246df9831e2b952b43bdc06e2cd5 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `LiveChat` | Le service : `start()`, `isAvailable()`, `visitorChat()`, `visitorSay()`, `visitorThread()`, `visitorClose()`, `transcript()`, `sendTranscript()`, `queue()`, `chat()`, `activeOf()`, `take()`, `agentSay()`, `transfer()`, `close()`, `closeIdle()` et `purge()`. |
| `Chat` | Un clavardage gardé : sa conversation, son visiteur, l'empreinte du jeton, le nom, le statut, l'agent, les moments, les transcriptions envoyées et la version. |
| `ChatStatus` | `Waiting`, `Offline`, `Active` ou `Closed` ; `isQueued()`. |
| `VisitorPass` | Ce que `start()` remet au visiteur : le clavardage, le participant du visiteur et le jeton, caché des vidages. |
| `VisitorName` | `normalize()`, le nettoyage et la borne du nom d'un visiteur. |
| `LiveChatLimits` | La file, les clavardages par agent, les transcriptions par clavardage, l'inactivité, la rétention et la longueur de la transcription. |
| `Transcript`, `TranscriptLine`, `Speaker` | Les messages d'un clavardage, par auteur : visiteur, équipe ou effacé. |
| `PlainTextTranscript` | Une transcription en texte brut, dans un fuseau horaire et avec les libellés de l'application. |
| `AlwaysAvailable` | La disponibilité par défaut : toujours. |
| `KeepInQueue` | Le relais hors ligne par défaut : le clavardage attend seulement dans la file. |
| `InMemoryLiveChatStore` | Les clavardages en mémoire, pour les tests et les scripts. |
| `Contract\LiveChatStoreInterface` | Où les clavardages sont gardés, chaque changement sur la version d'où il part. |
| `Contract\AvailabilityInterface` | Si un agent peut répondre à un moment donné. |
| `Contract\OfflineHandoffInterface` | Ce que devient un clavardage ouvert quand personne ne répond. |
| `Contract\TranscriptMailerInterface` | Envoie une transcription à l'adresse que le visiteur a donnée. |
| `Event\ChatRequested`, `Event\ChatTaken`, `Event\ChatTransferred`, `Event\ChatClosed`, `Event\TranscriptSent` | Ce qui est arrivé à un clavardage, par identifiants. |
| `Exception\LiveChatExceptionInterface` | Chaque exception du paquet. |
| `Exception\ChatNotFound` | Aucun clavardage, ou un jeton qui ne l'ouvre pas. |
| `Exception\ChatNotOpen` | Un clavardage fermé, ou qu'aucun agent n'a encore pris. |
| `Exception\ChatAlreadyTaken` | Un autre agent a pris le clavardage d'abord. |
| `Exception\NotAssigned` | Un autre agent tient le clavardage. |
| `Exception\AgentAtCapacity` | L'agent mène autant de clavardages que les limites le permettent. |
| `Exception\QueueFull` | La file contient autant de clavardages que les limites le permettent. |
| `Exception\TranscriptLimitReached` | La transcription a été envoyée autant de fois que les limites le permettent. |
| `Exception\InvalidVisitor` | Un nom trop long, ou une adresse refusée. |
| `Exception\InvalidAgent` | Un agent nommé comme un visiteur, ou un transfert au même agent. |
| `Exception\ChatChanged` | Le clavardage a changé à chaque tentative ; on peut réessayer sans risque. |
| `Exception\InvalidLimit` | Une limite sous 1. |
