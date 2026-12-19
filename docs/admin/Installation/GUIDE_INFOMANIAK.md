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

SQLite, cURL, Sodium et GD/FreeType sont annoncés disponibles. Vérifier également mbstring, ZIP, fileinfo, allow_url_fopen et la configuration PHP web. La collecte AION 2 utilise le même planificateur HTTPS, sans cron CLI supplémentaire.

## Déploiement

1. Transférer l’archive propre par SFTP dans le dossier du projet.
2. Dans le Manager, configurer le dossier cible du site sur `public/`, PHP 8.4 et HTTPS.
   Dans les paramètres PHP, vérifier un délai d’exécution d’au moins 60 secondes, une limite de fichier de 26 Mio et une limite POST de 28 Mio.
3. En SSH, rejoindre le dossier du projet et suivre le [guide générique](GUIDE_PRODUCTION.md) : « Initialisation » pour une installation neuve, « Mise à jour d’une installation existante » sinon.
   Ne pas oublier `php bin/privacy.php "Nom affiché" adresse@exemple.ch` (responsable de la page « Protection des données », gardé hors de git).
4. Configurer le bot de production et l’endpoint `https://legacy.majorsystems.ch/discord.php`.
5. Configurer le [planificateur](../Bot/GUIDE_BOT_CRON.md) toutes les 15 minutes.
6. Vérifier les droits, les journaux, les sauvegardes et les tests fonctionnels.

> [!NOTE]
> Le domaine correspond à cette installation. Voir [Changement de domaine](GUIDE_DOMAINE.md).

Références Infomaniak : [version PHP](https://faq.infomaniak.com/2053), [extensions et modules](https://faq.infomaniak.com/2116), [limites PHP](https://faq.infomaniak.com/2158), [planificateur web](https://faq.infomaniak.com/2161).

## Commandes Discord

Les commandes d’équipement, d’intégration et de création de salles passent par `public/discord.php`, déjà configuré dans Discord. Le traitement des annonces conserve le cron HTTPS existant. Après installation ou changement de réglages, utiliser **Bot Discord → Commandes Discord**, enregistrer les choix puis synchroniser sur le serveur voulu. Le contrôle final des commandes et des publications doit se faire avec le bot de test avant la mise en service.
