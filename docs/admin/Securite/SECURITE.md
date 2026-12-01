# Sécurité — Déploiement et contrôles

Docker local : `docker compose up -d --build` (ne pas utiliser down -v).
Le port HTTP local reste inchangé. En production, configurer HTTPS et redirection HTTP au niveau de l'hébergeur.
Si TLS est terminé par un proxy, définir LEGACY_TRUSTED_PROXIES dans l'environnement PHP avec les IP exactes des proxies autorisés, séparées par des virgules. Le proxy doit écraser X-Forwarded-Proto et empêcher l'accès direct au backend. Ne pas faire confiance à toutes les IP. Vérifier le cookie Secure sur HTTPS avant ouverture.

Le cron conserve la compatibilité avec ?key= ; préférer X-Cron-Key si le planificateur le permet. Les journaux Apache Docker omettent les paramètres URL ; vérifier séparément les journaux du proxy/hébergeur. Ne pas publier la clé.

Tester les URL /data/guildraid.sqlite, /config.php, /src/auth.php, /.git/config, /.user.ini : aucune donnée ne doit être accessible. Tester aussi les icônes personnalisées et les avatars.
Vérifier connexion, déconnexion, salles, Wars, polling et sauvegardes. Tester une restauration sur une instance isolée, avec la base et le pepper correspondant, jamais sur la base active. Vérifier les journaux sans exposer de secrets.

Les contrôles de production, la restauration réelle, l'audit API/téléversements complet et Discord restent à valider séparément. La roadmap n'est pas modifiée avant validation.

## Identifiants Discord

Le jeton est chiffré avec Sodium XChaCha20-Poly1305 dans `data/discord.php`, qui conserve également la clé cron et les identifiants enregistrés. La clé de chiffrement propre à l’installation se trouve dans `data/discord.key`. Sauvegarder les deux fichiers de façon sécurisée, idéalement séparément ; ne jamais les distribuer dans un ZIP de correctif. La perte de la clé empêche le déchiffrement. Les anciennes sauvegardes peuvent contenir le jeton en clair. Le chiffrement ne protège pas contre une compromission complète du serveur. Les deux fichiers doivent rester hors de la racine publique.

Vérifier que `/data/discord.php`, `/data/discord.key` et `/data/discord.lock` ne sont pas accessibles via HTTP, sans afficher leur contenu dans les journaux. Vérifier les permissions du stockage privé, Sodium, la confirmation du mot de passe et le refus des requêtes non autorisées. Limiter les permissions du bot aux salons nécessaires, sans permission Administrateur. En cas de fuite, réinitialiser le jeton dans Discord puis le remplacer dans le site. Les tests de production restent à effectuer.
