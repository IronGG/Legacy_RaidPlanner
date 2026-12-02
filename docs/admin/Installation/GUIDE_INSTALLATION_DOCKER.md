# Installation Docker

## Lancer l'app

### Avec Docker (le plus simple)

```bash
docker compose up -d --build
docker compose exec app php bin/install.php TonPseudo
```

Ouvre http://localhost:8080/activate.php?pseudo=TonPseudo et entre le code affiché par la commande.
La base SQLite vit dans le volume `guildraid-data`.

Facultatif en local : `docker compose exec app php bin/privacy.php "Nom affiché" adresse@exemple.ch` renseigne le
responsable affiché sur la page « Protection des données » (fichier `data/privacy.php`, jamais versionné).

### Sous Windows, sans Docker

1. Installe PHP une fois : `winget install --id PHP.PHP.8.3 -e`, puis ferme et rouvre le terminal.
2. Double-clique sur `start.bat` (ou lance-le dans le terminal). Il charge les extensions nécessaires,
   crée la base et ton compte admin au premier lancement, puis ouvre l'app sur http://localhost:8080.

### Sans Docker (Linux / macOS / autre)

PHP 8.1 ou plus avec les extensions `pdo_sqlite` et `mbstring` (activées par défaut avec XAMPP).

```bash
php bin/install.php TonPseudo
php -S localhost:8080 -t public
```

Sur un hébergement PHP classique : la racine web doit pointer sur `public/`. Les dossiers `src/`, `data/`, `seed/`
et `bin/` contiennent aussi un `.htaccess` qui bloque l'accès si ce n'est pas possible.


## Mise à jour

```sh
docker compose up -d --build
docker compose logs --tail=100 app
```
Ne jamais supprimer le volume de données pour une mise à jour.
