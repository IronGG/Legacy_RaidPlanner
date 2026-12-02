# Déploiement sur Infomaniak

Configuration communiquée par l’équipe de déploiement, non vérifiée directement sur le serveur.

| Paramètre | Valeur |
|---|---|
| Hébergement | Web mutualisé, Apache |
| PHP CLI | 8.4.27 |
| SSH | Disponible |
| Dossier | `sites/Legacy.majorsystems.ch` |
| Racine web | `public/` dans ce dossier |
| Domaine actuel | https://legacy.majorsystems.ch/ |
| Planificateur | URL toutes les 15 minutes |
| Docker | Local uniquement |

SQLite, cURL, Sodium et GD/FreeType sont annoncés disponibles. Vérifier également mbstring et la configuration PHP web.

## Déploiement

1. Transférer l’archive propre par SFTP dans le dossier du projet.
2. Dans le Manager, configurer le dossier cible du site sur `public/`, PHP 8.4 et HTTPS.
3. En SSH, rejoindre le dossier du projet et suivre le [guide générique](GUIDE_PRODUCTION.md) : « Initialisation » pour une installation neuve, « Mise à jour d’une installation existante » sinon.
   Ne pas oublier `php bin/privacy.php "Nom affiché" adresse@exemple.ch` (responsable de la page « Protection des données », gardé hors de git).
4. Configurer le bot de production et l’endpoint `https://legacy.majorsystems.ch/discord.php`.
5. Configurer le [planificateur](../Bot/GUIDE_BOT_CRON.md) toutes les 15 minutes.
6. Vérifier les droits, les journaux, les sauvegardes et les tests fonctionnels.

> [!NOTE]
> Le domaine est un exemple propre à cette installation, pas une constante du moteur. Voir [Changement de domaine](GUIDE_DOMAINE.md).
