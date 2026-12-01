# Architecture du RaidPlanner

## Structure

```
config.php            réglages
bin/install.php       création de la base + premier admin
bin/discord.php       bot Discord : setup (jeton), test, post, cron
public/discord.php    ancien point d’entrée Discord ; public/cron.php : automatisations
seed/membres.json     membres extraits de l'Excel (import au premier lancement)
data/                 base SQLite (créée automatiquement)
src/                  logique : base, authentification, salles, rendu
public/               pages web (racine du site) + assets
```


## Modules

`src/bootstrap.php` charge les services communs. `src/view.php` gère la navigation. Les modules rooms, wars, characters, raid_progress et checklist portent la logique métier. Les pages dans public appellent ces services. CSS et JS sont séparés dans public/assets.
