# Sécurité — Déploiement et contrôles

Docker local : `docker compose up -d --build` (ne pas utiliser down -v).
Le port HTTP local reste inchangé. En production, configurer HTTPS et redirection HTTP au niveau de l'hébergeur.
Si TLS est terminé par un proxy, définir LEGACY_TRUSTED_PROXIES dans l'environnement PHP avec les IP exactes des proxies autorisés, séparées par des virgules. Le proxy doit écraser X-Forwarded-Proto et empêcher l'accès direct au backend. Ne pas faire confiance à toutes les IP. Vérifier le cookie Secure sur HTTPS avant ouverture.

Le cron conserve la compatibilité avec ?key= ; préférer X-Cron-Key si le planificateur le permet. Les journaux Apache Docker omettent les paramètres URL ; vérifier séparément les journaux du proxy/hébergeur. Ne pas publier la clé.

Tester les URL /data/guildraid.sqlite, /config.php, /src/auth.php, /.git/config, /.user.ini : aucune donnée ne doit être accessible. Tester aussi les icônes personnalisées et les avatars.
Vérifier connexion, déconnexion, salles, Wars, polling et sauvegardes. Tester une restauration sur une instance isolée, avec la base et le pepper correspondant, jamais sur la base active. Vérifier les journaux sans exposer de secrets.

Les contrôles de production, la restauration réelle, l'audit API/téléversements complet et Discord restent à valider séparément. La roadmap n'est pas modifiée avant validation.
