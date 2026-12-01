# Maintenance et diagnostic

Administration > Espace admin > Performances : mesures PHP, mémoire, erreurs et contrôle SQLite.

## GS et CP lus en jeu

L'app lit le **niveau d'objet (GS)**, le **CP**, la classe, le niveau et la légion de chaque membre sur le site
officiel d'AION 2 (serveur Quai, réglable dans `config.php`), comme shugo.gg ou Questlog.

- Le nom du personnage est le pseudo du membre. S'il diffère (accent, autre perso), le membre l'indique dans
  **Mon profil > Personnage en jeu** ; si aucun nom ne correspond, l'app propose les noms proches (« C'est moi »).
- Une fois lié, le GS, le CP et la classe ne se saisissent plus à la main : ils sont relus toutes les 6 h.
- Relecture en arrière-plan, sans tâche planifiée : un petit lot au plus toutes les 10 minutes, après l'affichage
  d'une page (PHP-FPM, comme chez Infomaniak). Les officiers peuvent aussi tout relire depuis **Officiers**.
- En ligne de commande : `php bin/sync.php` (fiches à relire), `php bin/sync.php --all`, `php bin/sync.php Pseudo`.
  Une tâche planifiée qui lance `php bin/sync.php` toutes les heures est possible, mais pas nécessaire.
- Les officiers voient un badge si un personnage n'est pas dans la légion en jeu, ou introuvable.
- Une fois le personnage trouvé en jeu, son profil et la liste des membres ont des liens vers **kisk.app** et
  **shugo.gg** pour voir son équipement détaillé (`aion_armory_links` dans `config.php` pour en ajouter ou en retirer).

**Limite à connaître** : NCSOFT ne publie pas d'API officielle. L'app interroge les mêmes adresses que la recherche
de personnage du site officiel (comme les autres outils communautaires), avec peu de requêtes et des pauses.
Si NCSOFT les modifie, la lecture s'arrête : l'app garde les dernières valeurs, l'erreur s'affiche chez les
officiers, et la saisie manuelle redevient possible (`'aion_sync' => false` dans `config.php` pour la forcer).


```sh
docker compose logs --tail=100 app
```

## Bot Discord

Le mode diagnostic des convocations est masqué par défaut ; l’activer et appliquer le réglage pour dépanner. Le journal conserve 50 entrées, filtrables par module et statut. La journalisation détaillée est facultative. Pour Docker, vérifier `docker compose ps` et `docker compose logs --tail 50 roster-cron`. Ne pas supprimer le volume SQLite.
