# Changement de domaine

1. Sauvegarder la configuration et la base. Préparer le DNS et le certificat HTTPS du nouveau domaine.
2. Pointer la racine web vers `public/` et vérifier la redirection HTTPS.
3. Actualiser l’adresse du site dans Bot Discord > Configuration et vérifier la valeur de secours `discord.site_url` dans `config.php` si utilisée.
4. Modifier l’Interactions Endpoint URL dans Discord : nouveau domaine suivi de `/discord.php`.
5. Modifier l’URL du planificateur, désactiver l’ancienne tâche et vérifier la clé.
6. Vérifier les cookies, sessions, proxies de confiance et éventuelles références absolues dans le code ou les réglages.
7. Actualiser les annonces actives et republier si nécessaire les anciennes compositions ou rappels contenant des liens obsolètes.
8. Tester connexion, inscriptions, PING signé, cron et liens depuis un autre appareil.

> [!WARNING]
> Ne pas supposer que toutes les références au domaine sont déjà centralisées : l’audit du code complet reste à effectuer. Ne pas rediriger aveuglément les POST signés Discord vers un autre domaine.
