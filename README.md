# Légion Legacy — RaidPlanner AION 2

Application PHP / SQLite de gestion de légion : profils et personnages, salles de raid et donjon, progression, checklists, Wars, rosters, portail, Journal du Daeva, équipement et intégration Discord.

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
- [Portail et transfert de contenu](docs/aide/admin/GUIDE_PORTAIL.md)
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
Les fonctionnalités optionnelles se règlent depuis Administration → Configurer le site → Fonctionnalités. Les choix enregistrés sont conservés lors d’une mise à jour. Les guides techniques détaillés sont disponibles dans `docs/admin/`.

## Maintenance AION 2

Chaque mise à jour qui ajoute ou modifie une adresse utilisée par Legacy doit la répertorier dans **Administration → Espace admin → API AION 2**. Indiquer son usage, son délai maximal et sa cadence d’appel. Si l’adresse est modifiable, connecter le réglage à la requête réellement envoyée et vérifier le comportement en cas d’indisponibilité ou de réponse HTTP 429.

## Maintenance Discord

Le service Docker `roster-cron` traite les convocations automatiquement. Le diagnostic est disponible dans Suivi, la journalisation détaillée est facultative et le journal conserve 50 événements. Les commandes sont gérées et synchronisées depuis l’onglet Commandes Discord. En cas de transfert d’hébergement, suivre le [guide de migration](docs/admin/Maintenance/GUIDE_MIGRATION.md) avant de démarrer la destination. Les annulations, rappels et la production restent à valider.
