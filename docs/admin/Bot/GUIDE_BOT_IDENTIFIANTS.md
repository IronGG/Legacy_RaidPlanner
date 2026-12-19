# Configuration sécurisée des identifiants Discord

Dans Administration → Bot Discord → Configuration, renseigner l’Application ID et la clé publique du portail Discord. Saisir le nouveau token uniquement pour une première installation ou un remplacement. Confirmer avec le mot de passe de l’administrateur. Enregistrer puis tester la connexion Discord. Un token ancien est chiffré lors de cet enregistrement, même si le champ token reste vide. La commande CLI `php bin/discord.php setup` utilise également le chiffrement.

Le fichier privé `data/discord.php` contient le token chiffré et la clé cron existante. `data/discord.key` contient la clé de chiffrement propre à l’installation. Sauvegarder ces fichiers de façon sécurisée, idéalement séparément, hors du dossier public. Ne jamais les inclure dans les correctifs ou partager les sauvegardes avec les membres. La perte de la clé empêche le déchiffrement. Le chiffrement ne protège pas contre une compromission complète du serveur. Les anciens backups peuvent encore contenir le token en clair.

Les installations locale et production doivent utiliser des applications Discord distinctes, des tokens et clés distincts. Configurer les salons et le mode local dans les onglets existants. L’URL des interactions reste à configurer dans le portail Discord. Le cron doit être programmé sur l’hébergement ; la commande CLI de setup permet de retrouver son URL, à conserver privée. Aucune migration SQLite n’est requise.

## Identifiants OAuth2

| Identifiant | Usage |
|---|---|
| Application ID / Client ID | Identifiant public de l’application |
| Public Key | Vérification des interactions signées |
| Token | Authentification du bot auprès de Discord |
| Client Secret | Échange du code OAuth2 contre un jeton utilisateur |

Le Client Secret est distinct du token et de la clé publique. Le renseigner dans le formulaire Liaison Discord OAuth2 ; un champ vide conserve le secret existant. Il est chiffré dans `data/discord.php` sous `oauth_secret_encrypted` avec la clé de l’installation. Ne jamais le publier. Voir le [guide d’installation](GUIDE_BOT_INSTALLATION.md) pour les redirections et le remplacement du bot.

Sous Docker, le service `roster-cron` utilise les mêmes identifiants privés et le même volume que le site ; aucun token supplémentaire n’est nécessaire. Voir le guide du planificateur.
