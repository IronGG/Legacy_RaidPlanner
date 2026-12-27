# Migration vers un autre hébergeur

- Vérifier les extensions PHP, HTTPS, stockage SQLite local et fréquence du planificateur.
- Arrêter les écritures et les tâches automatiques sur l’ancien serveur.
- Sauvegarder la base cohérente, le pepper associé, les fichiers importés et les secrets Discord avec leur clé de chiffrement.
- Restaurer sur le nouvel hébergement avec des permissions privées, sans réinitialiser les comptes.
- Suivre le [guide de changement de domaine](../Installation/GUIDE_DOMAINE.md) si nécessaire.
- Tester avant bascule et ne laisser qu’un seul planificateur actif.

Voir [Sauvegarde et restauration](SAUVEGARDE_RESTAURATION.md).

## Mise en sécurité Discord avant ouverture

Sur la destination uniquement, après restauration de la base et avant toute requête web ou tâche automatique, exécuter :

```sh
php bin/discord-migration.php --confirm
```

Sous Docker, utiliser un conteneur ponctuel sans démarrer les dépendances :

```sh
docker compose run --rm --no-deps --user www-data app php /var/www/app/bin/discord-migration.php --confirm
```

La commande désactive le bot général, Wars, Raids, Donjons, les interactions et créations associées, les convocations et leurs notifications/rappels, ainsi que la liaison OAuth2. L’interrupteur général actuel du site et les commandes de création sont aussi désactivés. Elle conserve les identifiants, secrets, salons, associations des membres et données de suivi. Elle est répétable et ne doit pas être exécutée lors d'une mise à jour ordinaire.

Ne pas ouvrir le site si la commande échoue. Vérifier les interrupteurs dans Administration → Bot Discord, adapter les URL et salons, puis réactiver les options voulues progressivement. Les files et références de messages existantes sont conservées : vérifier leur pertinence avant réactivation, notamment si le serveur Discord change. Les rappels Wars restent configurés mais inactifs tant que le module est coupé. Ne jamais laisser les deux installations envoyer simultanément.
