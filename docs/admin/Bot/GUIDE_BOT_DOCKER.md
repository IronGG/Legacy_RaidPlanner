# Tests locaux du bot Discord — Docker, Nginx et Cloudflare

## Interactions entrantes : test local sous Windows

Les publications sortantes ne nécessitent aucun tunnel. Les clics Discord nécessitent un point d’entrée HTTPS joignable par Discord. En local, exposer uniquement les POST vers `/discord.php`, jamais le site complet. Ne pas ouvrir de port sur le routeur.

### Préparation

Configurer les identifiants depuis Bot Discord > Configuration, selon le [guide d’installation](GUIDE_BOT_INSTALLATION.md). Vérifier également l’identifiant du serveur autorisé (`guild_id`) dans la configuration effective. Ne pas modifier les autres réglages inutilement. Vérifier Sodium :

```powershell
docker compose exec app php -r "var_dump(function_exists('sodium_crypto_sign_verify_detached'));"
```

Résultat attendu : `bool(true)`. Vérifier le point d’entrée local :

```powershell
curl.exe -i http://localhost:8080/discord.php
curl.exe -i -X POST http://localhost:8080/discord.php
```

Résultats attendus : 405 puis 401 (signature absente). Ne jamais désactiver la vérification des signatures pour tester.

### Installer Cloudflared et préparer Nginx (une seule fois)

```powershell
winget install --id Cloudflare.cloudflared --exact
cloudflared --version
docker pull nginx:stable-alpine
New-Item -ItemType Directory -Force "$env:USERPROFILE\discord-test"
@'
server {
    listen 80;
    server_tokens off;
    client_max_body_size 1m;
    location = /discord.php {
        if ($request_method != POST) {
            return 405;
        }
        proxy_pass http://host.docker.internal:8080/discord.php;
        proxy_connect_timeout 3s;
        proxy_read_timeout 10s;
    }
    location / {
        return 403;
    }
}
'@ | Set-Content -Encoding ascii "$env:USERPROFILE\discord-test\default.conf"
docker run -d --name discord-test-proxy -p 127.0.0.1:8081:80 -v "${env:USERPROFILE}\discord-test\default.conf:/etc/nginx/conf.d/default.conf:ro" nginx:stable-alpine
```

Si le conteneur existe déjà, utiliser `docker start discord-test-proxy` au lieu de le recréer. Le proxy écoute uniquement sur la boucle locale ; le port 8080 du RaidPlanner peut rester accessible sur le réseau local selon le pare-feu Windows.

### Vérifier le filtrage avant toute exposition

```powershell
curl.exe -i http://127.0.0.1:8081/
curl.exe -i http://127.0.0.1:8081/index.php
curl.exe -i http://127.0.0.1:8081/discord.php
curl.exe -i -X POST http://127.0.0.1:8081/discord.php
```

Attendu dans cet ordre : 403, 403, 405, 401. Si un résultat diffère, ne pas lancer le tunnel avant correction.

### Ouvrir le tunnel temporaire

Dans une fenêtre PowerShell dédiée :

```powershell
cloudflared tunnel --url http://127.0.0.1:8081
```

Conserver la fenêtre ouverte. Copier l’adresse HTTPS `trycloudflare.com` affichée. Dans une autre fenêtre, remplacer l’exemple ci-dessous par cette adresse réelle :

```powershell
$url = 'https://EXEMPLE.trycloudflare.com'
curl.exe -i "$url/"
curl.exe -i "$url/index.php"
curl.exe -i "$url/discord.php"
curl.exe -i -X POST "$url/discord.php"
```

Attendu : 403, 403, 405, 401. Ces huit contrôles locaux et publics vérifient le filtrage testé, pas l’ensemble de la sécurité du site.

Dans le portail Discord, General Information, renseigner Interactions Endpoint URL avec l’adresse HTTPS suivie de `/discord.php`, puis enregistrer. Discord envoie un PING signé auquel le site doit répondre. L’adresse temporaire change à chaque relance ; ne jamais l’utiliser comme URL du site dans bot Discord. Le bouton d’ouverture du RaidPlanner reste grisé en local.

### Tester les inscriptions

Lier manuellement le compte Discord au profil du membre. Dans Administration > Bot Discord > Wars, activer et enregistrer « Inscriptions depuis Discord », puis actualiser l’annonce. Tester le choix du personnage et de l’heure (pour Présent), la confirmation privée et la synchronisation avec le site. Vérifier aussi les modifications de statut, les personnages secondaires, le refus d’un compte non lié, d’une War close et d’un clic sur une ancienne annonce après désactivation du réglage. Ces derniers cas doivent être confirmés individuellement avant la validation finale de sécurité.

Pour suivre les requêtes :

```powershell
docker logs --tail 20 -f discord-test-proxy
```

Un HTTP 200 ne garantit pas à lui seul la réussite d’une inscription.

### Fermer le tunnel après les tests

Dans la fenêtre Cloudflare, faire Ctrl+C. Si la fenêtre est introuvable :

```powershell
Get-Process cloudflared -ErrorAction SilentlyContinue
```

Identifier le PID du tunnel de test, puis utiliser `Stop-Process -Id <PID>` en remplaçant `<PID>` par le nombre affiché. Ne pas arrêter un autre tunnel éventuel.

```powershell
Get-Process cloudflared -ErrorAction SilentlyContinue
docker stop discord-test-proxy
docker ps
Get-Service *cloudflared*
docker inspect -f '{{.HostConfig.RestartPolicy.Name}}' discord-test-proxy
```

Attendu pour cette installation : aucun processus Cloudflared, proxy absent de `docker ps`, RaidPlanner toujours actif, aucun service Cloudflared et politique de redémarrage `no`. Le proxy et Cloudflared restent installés ; aucune désinstallation nécessaire. Ces contrôles confirment l’absence de service et de redémarrage automatique Docker, mais ne couvrent pas d’éventuelles tâches planifiées ou entrées de démarrage ajoutées séparément.

### Reprendre les tests plus tard

```powershell
docker start discord-test-proxy
cloudflared tunnel --url http://127.0.0.1:8081
```

Refaire les contrôles du filtrage si la configuration a changé et vérifier la nouvelle adresse publique avant de l’enregistrer dans Discord. Un seul endpoint est configuré par application : utiliser une application distincte pour les tests locaux et ne jamais remplacer celui de production par le tunnel de test. Le même tunnel sert à tous les modules ; inutile d’en créer un par salon. Les publications restent possibles tunnel fermé, mais les clics Discord ne fonctionnent plus. Les futurs modules Raids et Donjons devront chacun faire l’objet d’un test fonctionnel d’inscription.

## Service automatique des convocations

Après installation du correctif, exécuter `docker compose up -d --build`, puis `docker compose ps`. Vérifier `app` et `roster-cron`. Consulter `docker compose logs --tail 50 roster-cron` en cas de problème. Ne pas supprimer le volume SQLite. Voir le [guide du planificateur](GUIDE_BOT_CRON.md). Si un ancien proxy de test existe déjà, conserver son nom réel dans les commandes plutôt que créer un second proxy sur le même port.
