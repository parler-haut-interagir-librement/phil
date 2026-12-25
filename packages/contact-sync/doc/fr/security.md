<!-- phil-dev source-sha256=75a9682ae58709560ce1cb0893a2f2edad573ced7504ee9c42419e12ead87e16 -->
# Sécurité

## Où vont les requêtes

Un `AddressBook` est une adresse HTTPS avec un nom d'hôte, vérifiée par `phil/url` : le HTTP simple, une adresse IP,
`localhost`, une requête ou un fragment sont refusés. Chaque requête va au schéma, à l'hôte et au port du carnet, et
le client ne suit jamais une redirection : les identifiants ne partent que vers l'hôte du carnet.

Chaque chemin que donne le serveur doit rester dans le carnet : la même origine, sous le chemin du carnet une fois les
segments `.` et `..` résolus, sans requête. Une réponse qui nomme un autre chemin est refusée en entier avec
`CardDavError`, pour qu'un serveur ne puisse faire lire ou écrire le client hors du carnet. Les chemins que passe
l'application sont vérifiés de la même façon.

## Identifiants

`Credentials::basic()` reçoit un nom d'utilisateur et un mot de passe d'application, `Credentials::bearer()` un jeton.
Le secret est un paramètre sensible, absent des traces d'appel, et de `var_dump()` et `print_r()`, qui ne montrent que
le schéma. Aucun message du paquet ne contient un identifiant, une adresse ni une fiche.

## Le XML des réponses

Les réponses sont lues avec `Dom\XMLDocument`, sans accès au réseau. Une réponse qui déclare une DTD ou une entité est
refusée avant que son texte soit lu, quel que soit son encodage : aucune entité n'est jamais développée ni chargée.

## Limites

| Limite | Valeur |
|---|---|
| Silence avant d'abandonner le serveur | 10 secondes |
| Une requête entière | 60 secondes |
| Une réponse, lue morceau par morceau et abandonnée au-delà | 16 Mio (`CardDavClient::MAX_ANSWER_BYTES`) |
| Fiches lues par un rapport | 50 (`CardDavClient::BATCH`) |
| Pages de changements lues par un tirage | 20 par défaut (`maxPages`) |
| Changements et retraits réunis par un tirage, et fiches lues, y compris celles que le serveur ajoute sans qu'on les demande | 50 000 par défaut (`maxCards`) |
| Octets réunis par un tirage, des changements, puis des fiches | 64 Mio par défaut (`maxBytes`) |
| Une vCard | 1 Mio et 5 000 lignes (`VCardReader::MAX_BYTES`, `MAX_LINES`) |
| Un jeton de synchronisation | 1 024 caractères ASCII imprimables |
| Un `UID` qui nomme une nouvelle fiche | 200 lettres, chiffres, points, tirets et soulignés |

Le lecteur de vCards et la lecture des réponses sont fuzzés : voir [Tests](testing.md).
