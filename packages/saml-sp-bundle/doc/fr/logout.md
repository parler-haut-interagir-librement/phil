<!-- phil-dev source-sha256=0a992009d3120b839b67f7f0dece3abaa3d388dca175bd82e8e972f6f956c34b -->
# Déconnexion unique

## Depuis l'application

La déconnexion de Symfony, `/logout` dans le pare-feu, met fin à la session de l'application. Quand le jeton vient d'un
fournisseur d'identité dont `single_logout` est actif, dont les métadonnées ont un service de déconnexion, et que le
fournisseur de service a sa clé de signature, la réponse de la déconnexion devient la `LogoutRequest` signée adressée au
fournisseur d'identité : la personne y est aussi déconnectée. Le fournisseur d'identité répond sur `/saml/{idp}/slo` ;
la réponse est contrôlée par rapport à la requête, et la personne va à `logout_target_path`. Une réponse refusée est
annoncée par `SamlResponseRefused` ; la session de l'application avait déjà pris fin.

Quand le fournisseur d'identité n'a pas de service de déconnexion, la déconnexion reste locale : la personne reste
connectée chez le fournisseur d'identité, et une nouvelle connexion peut ne pas lui demander son mot de passe.

## Depuis le fournisseur d'identité

Quand une personne se déconnecte du fournisseur d'identité, ou d'une autre application de l'organisation, le
fournisseur d'identité envoie une `LogoutRequest` à `/saml/{idp}/slo`. Le bundle vérifie sa signature, met fin à la
session du navigateur qui la porte quand cette session est celle de la personne, annonce `SamlLogoutReceived`, et répond
par une `LogoutResponse` signée.

La session se termine d'abord, avant l'événement et la réponse, pour qu'un échec de l'un ou de l'autre ne la laisse
jamais ouverte. Sans clé de signature, ou quand les métadonnées du fournisseur d'identité n'ont pas de service de
déconnexion, aucune réponse ne peut être envoyée : la personne va à `logout_target_path`. Sans clé de signature, les
métadonnées de l'application ne publient pas non plus de service de déconnexion. Un écouteur qui lance une exception
fait répondre 500 au service de déconnexion, et la requête renvoyée est refusée comme un rejeu : un écouteur qui met fin
aux autres sessions de la personne attrape ce qui peut échouer, ou le confie à une file.

Une requête de déconnexion portée par le navigateur n'atteint que la session de ce navigateur, et seulement quand le
navigateur envoie son témoin de session : un témoin de session `SameSite=Lax`, le choix par défaut de Symfony, suit la
redirection de HTTP-Redirect mais non le `POST` intersite de HTTP-POST ; donnez donc au fournisseur d'identité le
service de déconnexion sur HTTP-Redirect. Pour mettre fin aux autres sessions de la personne — un autre appareil —,
écoutez `SamlLogoutReceived` : il porte l'identifiant de nom et les index de session, que le jeton de chaque session
garde dans ses attributs `phil_saml_sp.name_id` et `phil_saml_sp.session_index`.

## Liaisons

Les messages de déconnexion sont envoyés sur HTTP-Redirect quand le fournisseur d'identité l'offre, sur HTTP-POST
autrement, toujours signés. Les messages reçus sont acceptés sur les deux, signés dans la requête ou à l'intérieur ; un
message non signé, ou une requête déjà acceptée, est refusé avec 400.
