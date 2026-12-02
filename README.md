# Légion Legacy — RaidPlanner AION 2

Application PHP / SQLite de gestion de légion : profils et personnages, salles de raid et donjon, progression, checklists, Wars, rosters et intégration Discord.

## Démarrage Docker
```bash
docker compose up -d --build
docker compose exec app php bin/install.php TonPseudo
```
La seconde commande est destinée à l’installation initiale ou à une récupération administrative maîtrisée, pas à chaque mise à jour. Ouvrir http://localhost:8080 et suivre le parcours d’activation. Les données persistent dans le volume `guildraid-data`. Ne pas supprimer ce volume lors d’une mise à jour.

## Documentation
Le centre d’aide du site est accessible après connexion. Les guides sont classés par droits.
- [Membres](docs/aide/membres/GUIDE_MEMBRES.md)
- [Rosters](docs/aide/officiers/GUIDE_ROSTERS_GESTION.md)
- [Administration](docs/aide/admin/GUIDE_ADMINISTRATION.md)
- [Bot Discord](docs/aide/admin/GUIDE_BOT_ADMIN.md)
- [Installation Docker](docs/admin/Installation/GUIDE_INSTALLATION_DOCKER.md)
- [Sauvegarde et restauration](docs/admin/Maintenance/SAUVEGARDE_RESTAURATION.md)
- [Validation et maintenance](docs/admin/Maintenance/GUIDE_VALIDATION.md)

## Déploiement
La racine web doit être `public/`. Préserver les données, les avatars, les images importées et les secrets. Utiliser les guides techniques existants pour HTTPS, hébergement, cron et Discord. Ne jamais publier les identifiants privés.

- Installation neuve et mise à jour pas à pas : [Installation en production](docs/admin/Installation/GUIDE_PRODUCTION.md).
- Sur le serveur, renseigner une fois le responsable de la page « Protection des données » :
  `php bin/privacy.php "Nom affiché" adresse@exemple.ch` (enregistré dans `data/privacy.php`, jamais versionné).

## État
Référence SQLite 40. Rosters déclarés validés par le responsable du projet ; diagnostic du profil en surveillance. Tableau tactique en attente. Les guides techniques détaillés existants restent disponibles dans `docs/admin/`.

## Maintenance Discord

Le service Docker `roster-cron` traite les convocations automatiquement. Le diagnostic et la journalisation détaillée sont désactivés par défaut ; le journal conserve 50 événements. En cas de transfert d’hébergement, suivre le [guide de migration](docs/admin/Maintenance/GUIDE_MIGRATION.md) avant de démarrer la destination. Les annulations, rappels et la production restent à valider.
