# Installation et configuration du bot Discord

## 1. Créer une application Discord

1. Ouvrir le [Discord Developer Portal](https://discord.com/developers/applications).
2. Créer une application, choisir son nom et son avatar.
3. Dans Bot, vérifier que le bot existe. Désactiver Public Bot pour une installation privée. Ne pas activer les intents privilégiés pour les interactions HTTP.
4. Dans Installation, privilégier Guild Install et le scope `bot`. Si Discord refuse un lien par défaut pour une application privée, utiliser None et générer un lien OAuth2 pour le propriétaire autorisé.
5. Inviter le bot sur le serveur avec un compte disposant de Gérer le serveur.

| Permission | Utilisation |
|---|---|
| Voir les salons | Accès aux salons configurés |
| Envoyer des messages | Annonces et rappels |
| Intégrer des liens | Présentation des messages |
| Joindre des fichiers | Images des compositions |
| Lire l’historique | Actualisation des annonces |

> [!IMPORTANT]
> Ne pas accorder Administrateur. Autoriser les mentions collectives seulement si nécessaire. Créer deux applications distinctes pour le développement et la production.

## 2. Récupérer les identifiants

- General Information : copier Application ID et Public Key.
- Bot : utiliser Reset Token pour obtenir le token lors de la première configuration. Le conserver dans un gestionnaire de secrets.
- Dans Discord, Paramètres utilisateur > Avancé : activer le mode développeur. Clic droit sur le serveur ou le salon > Copier l’identifiant.

## 3. Configurer le RaidPlanner

Administration > Espace admin > Bot Discord > Configuration.

| Champ | Valeur |
|---|---|
| Application ID | Identifiant de l’application |
| Clé publique | Public Key |
| Token | Jeton du bot, uniquement lors de l’installation ou du remplacement |
| Mot de passe | Mot de passe de l’administrateur |
| Adresse du site | Domaine HTTPS officiel en production |

Enregistrer les identifiants, vérifier l’indication de chiffrement puis tester la connexion. Laisser le token vide pour conserver le jeton existant. Voir [Sécurité des identifiants](GUIDE_BOT_IDENTIFIANTS.md).

> [!NOTE]
> La nouvelle interface sécurisée doit encore être validée sur l’installation réelle. Ne pas publier de capture contenant des secrets.

## 4. Configurer les interactions

Dans General Information, renseigner Interactions Endpoint URL avec le domaine HTTPS officiel suivi de `/discord.php`. Enregistrer : Discord vérifie un PING signé. En local, suivre le [guide des tests locaux](GUIDE_BOT_DOCKER.md) plutôt que d’exposer le site entier.

## 5. Configurer les modules

Lors de la première installation, enregistrer le salon des Wars par son identifiant pour associer le serveur. Dans **Configuration → Serveur Discord**, cliquer sur **Charger les salons et les rôles**. Choisir ensuite les salons par nom dans les modules, tester chaque salon sans mention, enregistrer les réglages puis activer les modules voulus. Les inscriptions Discord nécessitent un compte lié (manuellement ou via OAuth2 si activé). Tester les refus et les désactivations avant ouverture. Dans **Commandes Discord**, sélectionner les commandes voulues, enregistrer puis synchroniser les commandes Legacy. Les créations /raid et /donjon sont désactivées à l’installation et utilisent les salons de leurs modules. Vérifier /help, les suggestions du catalogue et les permissions sur le serveur de test.

## 6. Planifier les automatismes

Suivre le [guide du planificateur](GUIDE_BOT_CRON.md). En production, désactiver le mode local seulement après validation du domaine HTTPS. Consulter le journal Discord après chaque test.

## 7. Configurer la liaison OAuth2

Dans Discord Developer Portal > OAuth2 > Redirects, ajouter exactement `http://localhost:8080/discord_oauth.php` pour le Docker accessible sur ce port, ou `https://<domaine>/discord_oauth.php` en production (remplacer le domaine). Enregistrer. Récupérer le Client Secret de cette application ; ne pas réinitialiser le token du bot. Une rotation du Client Secret invalide le précédent.

Dans Administration > Bot Discord > Configuration > Liaison Discord OAuth2, renseigner la même URL et le Client Secret, cocher l’autorisation de liaison pour tous les membres, confirmer le mot de passe demandé et enregistrer. Vérifier le statut « Chiffré (masqué) ». L’Application ID déjà configuré doit correspondre à cette application. Le membre utilise le bouton Discord de son profil, puis autorise la demande sur Discord. Le scope `identify` permet de récupérer son identité sans recevoir son mot de passe Discord. Tester la liaison et la dissociation, puis le message privé de test dans Convocations des rosters, avant d’activer les envois automatiques.

## 8. Remplacer le bot Discord

Désactiver les automatismes, sauvegarder la base et les secrets, puis créer et inviter la nouvelle application selon les étapes précédentes. Configurer ensemble son Application ID, sa clé publique, son token et son Client Secret ; enregistrer ses URL de redirection et d’interactions dans le portail. Vérifier les salons et permissions. Les identifiants Discord des membres restent indépendants de l’application : conserver les colonnes de liaison. Les anciens messages appartiennent à l’ancien bot et peuvent nécessiter un nettoyage ou une nouvelle publication ; ne pas supposer que le nouveau bot peut les modifier. Tester la connexion, les interactions, la liaison et les messages privés avant de réactiver les modules. Synchroniser les commandes pour la nouvelle application et le serveur configurés. Révoquer les anciens secrets lorsque le remplacement est validé.

La liaison OAuth2, la dissociation et la réassociation ont été validées sous Docker le 29 novembre 2026. Le remplacement complet du bot et la production restent à vérifier.

## Convocations des rosters

Dans Administration > Bot Discord > Convocations des rosters, tester un MP vers son propre compte lié, puis activer le module et choisir les options de modification, annulation et rappel. Sous Docker, démarrer le service `roster-cron` selon le guide du planificateur. Créer une sortie de test, vérifier la réception privée et les réponses dans les deux sens sans utiliser le bouton manuel. Les envois automatiques ont été confirmés en local ; tester encore annulation et rappel avant la production.
