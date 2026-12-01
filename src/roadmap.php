<?php
function roadmap_default(): array {
    $groups = [
        'Fondations'=>['Comptes et permissions','Profils et avatars officiels','Gestion multi-personnages','Administration dynamique'],
        'PvE'=>['Catalogues des raids et donjons','Salles et compositions','Progression individuelle et collective','Clears hebdomadaires','Checklists'],
        'PvP & Abysses'=>['Wars et gestion des troupes','Publication des compositions','Progression PvP','Abysses'],
        'Performances'=>['Tableau de bord','Analyse des pages lentes','Optimisation PHP et SQLite','Tests de charge'],
        'Sécurité'=>['Audit des accès et protections','Sauvegarde et restauration','Nettoyage des sources'],
        'Release officielle'=>['Installation sur serveur','HTTPS et tests réels','Documentation et diffusion'],
        'Bot Discord'=>['Bot facultatif et indépendant','Notifications et rappels','Liaison des comptes','Inscriptions depuis Discord']];
    $phases=[];
    foreach ($groups as $name=>$titles) {
        $tasks=[];
        foreach ($titles as $i=>$title) {
            $done=in_array($name,['Fondations','PvE'],true)||($name==='PvP & Abysses'&&$i<2)||($name==='Performances'&&$i===0);
            $tasks[]=['title'=>$title,'status'=>$done?'done':'todo','visible'=>true,'notes'=>'','finished'=>null];
        }
        $phases[]=['title'=>$name,'tasks'=>$tasks];
    }
    return roadmap_refresh(roadmap_normalize(['phases'=>$phases]));
}
function roadmap_load(): array {
    $row=q('SELECT content, revision FROM roadmap_state WHERE id=1')->fetch();
    if (!$row) return [roadmap_default(),0];
    $data=json_decode($row['content'],true,512,JSON_THROW_ON_ERROR);
    $original = $data;
    unset($data['version'],$data['releases']);
    $rev = (int)$row['revision'];
    $updated = roadmap_refresh(roadmap_normalize($data));
    if ($updated !== $original) {
        $saved = q('UPDATE roadmap_state SET content=?, revision=revision+1 WHERE id=1 AND revision=?', [json_encode($updated, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE), $rev]);
        if ($saved->rowCount() !== 1) return roadmap_load();
        ++$rev;
    }
    return [$updated,$rev];
}
function roadmap_labels(): array { return ['todo'=>'Prévu','doing'=>'En cours','done'=>'Terminé','later'=>'Reporté']; }
function roadmap_text($v,int $max,bool $required=true): string {
    if (!is_string($v)||strlen($v)>$max||($required&&trim($v)==='')) throw new InvalidArgumentException('Texte invalide.');
    return trim($v);
}
function roadmap_index($v,array $items): int {
    if (!is_string($v)||!ctype_digit($v)||!isset($items[(int)$v])) throw new InvalidArgumentException('Élément inconnu.');
    return (int)$v;
}
function roadmap_move(array &$items,int $i,int $direction): void {
    $j=$i+$direction; if(isset($items[$j])) [$items[$i],$items[$j]]=[$items[$j],$items[$i]];
}

function roadmap_normalize(array $data): array {
    if (isset($data['future_initialized'])) return $data;
    $future = [];
    foreach ($data['phases'] as &$phase) {
        $phase['future'] = $phase['title'] === 'Bot Discord';
        if ($phase['title'] === 'PvP & Abysses') {
            foreach ($phase['tasks'] as $i => $task) {
                if ($task['title'] === 'Progression PvP') {
                    $task['status'] = 'later';
                    $future[] = $task;
                    unset($phase['tasks'][$i]);
                }
            }
            $phase['tasks'] = array_values($phase['tasks']);
        }
    }
    unset($phase);
    if ($future) $data['phases'][] = ['title'=>'Progression PvP','future'=>true,'tasks'=>$future];
    $data['future_initialized'] = true;
    return $data;
}
function roadmap_move_phase(array &$phases, int $i, int $direction): void {
    for ($j=$i+$direction; isset($phases[$j]); $j+=$direction) {
        if (!empty($phases[$j]['future']) === !empty($phases[$i]['future'])) {
            [$phases[$i],$phases[$j]]=[$phases[$j],$phases[$i]]; return;
        }
    }
}

function roadmap_refresh(array $data): array {
    if (empty($data['activities_initialized'])) {
    $add = static function(string $phase, bool $future, array $tasks) use (&$data): void {
        $index = null;
        foreach ($data['phases'] as $i => $p) {
            if ($p['title'] === $phase) { $index = $i; break; }
        }
        if ($index === null) {
            $index = count($data['phases']);
            $data['phases'][] = ['title'=>$phase,'future'=>$future,'tasks'=>[]];
        }
        foreach ($tasks as $title => $status) {
            foreach ($data['phases'] as $p) {
                foreach ($p['tasks'] as $task) {
                    if ($task['title'] === $title) continue 3;
                }
            }
            $data['phases'][$index]['tasks'][] = ['title'=>$title,'status'=>$status,'visible'=>true,'notes'=>'','finished'=>null];
        }
    };
    $add('Interface & activités', false, [
        'Harmonisation graphique des pages'=>'done',
        'Largeur standard de 1 150 px'=>'done',
        'Menu Activités et espace Daeva'=>'done',
        'Prochaines aventures et inscriptions aux Wars'=>'done',
        'Checklist personnelle et réinitialisations'=>'done',
        'Refonte des formulaires de création de salles'=>'done',
        'Illustrations dynamiques et sélecteurs des formulaires'=>'todo',
    ]);
    $add('PvP & Abysses', false, [
        'Catalogue et création des salles Abysses'=>'done',
        'Troupe de 20 joueurs et quatre groupes'=>'done',
        'Interface des salles Abysses'=>'done',
        'Inscriptions et choix du personnage'=>'todo',
        'Modification des rôles et déplacement des joueurs'=>'todo',
        'Chef de troupe et paramètres des salles'=>'todo',
        'Tests complets des Abysses'=>'todo',
    ]);
    foreach ($data['phases'] as &$phase) {
        if ($phase['title'] !== 'PvP & Abysses') continue;
        foreach ($phase['tasks'] as &$task) {
            if ($task['title'] === 'Abysses' && $task['status'] === 'todo') $task['status'] = 'doing';
        }
        unset($task);
    }
    unset($phase);
    $add('Organisation de la légion', false, [
        'Annonces de légion'=>'todo',
        'Centre de notifications'=>'todo',
        'Calendrier général des sorties'=>'todo',
        'Modèles de salles'=>'todo',
    ]);
    $add('Performances', false, ['Gestion automatique du cache CSS et JavaScript'=>'todo','Analyse des créations de salles lentes'=>'todo']);
    $add('Évolutions communautaires', true, [
        'Recherche avancée des membres (à vérifier)'=>'todo',
        'Statistiques personnelles'=>'todo',
        'Guides communautaires'=>'todo',
        'Sondages'=>'todo',
        'Galerie de légion'=>'todo',
        'Succès communautaires'=>'todo',
    ]);
    // Positionner les nouvelles phases avant les travaux de stabilisation.
    foreach (['Interface & activités','Organisation de la légion'] as $title) {
        $from = $to = null;
        foreach ($data['phases'] as $i => $p) {
            if ($p['title'] === $title) $from = $i;
            if ($p['title'] === 'Performances') $to = $i;
        }
        if ($from !== null && $to !== null && $from > $to && empty($data['phases'][$from]['future'])) {
            $phase = array_splice($data['phases'],$from,1);
            array_splice($data['phases'],$to,0,$phase);
        }
    }
    $data['activities_initialized'] = true;
    }
    if (empty($data['abyss_validation_initialized'])) {
        $validated = ['Abysses','Catalogue et création des salles Abysses','Troupe de 20 joueurs et quatre groupes','Interface des salles Abysses','Inscriptions et choix du personnage','Modification des rôles et déplacement des joueurs','Chef de troupe et paramètres des salles','Tests complets des Abysses'];
        foreach ($data['phases'] as &$phase) {
            foreach ($phase['tasks'] as &$task) {
                if (in_array($task['title'], $validated, true)) {
                    $task['status'] = 'done';
                    $task['finished'] = $task['finished'] ?? date('Y-m-d');
                }
            }
            unset($task);
        }
        unset($phase);
        $data['abyss_validation_initialized'] = true;
    }
    if (empty($data['security_plan_initialized'])) {
        $sections = [
        'Authentification et sessions' => ['Audit initial des sources', 'Correction de la protection CSRF', 'Vérification du stockage des mots de passe', 'Renforcement de la durée et de l’expiration des sessions', 'Protection contre les tentatives de connexion répétées', 'Vérification de la déconnexion et de la révocation des sessions'],
        'Comptes et identité des membres' => ['Sécurisation de la procédure d’inscription', 'Vérification de la propriété des personnages', 'Contrôle de la validation des nouveaux membres', 'Sécurisation des codes d’activation et de récupération', 'Protection contre l’usurpation et les doublons de comptes'],
        'Permissions et contrôle des accès' => ['Audit de la hiérarchie des permissions', 'Vérification des accès administrateurs et officiers', 'Protection des actions sur les raids et donjons', 'Protection des actions sur les Abysses et Wars', 'Protection des profils, personnages et données personnelles', 'Tests de contournement des permissions', 'Tests avec plusieurs comptes de rang différent'],
        'Protection des données et des requêtes' => ['Vérification des protections contre les injections SQL', 'Vérification des protections contre les attaques XSS', 'Validation des données reçues côté serveur', 'Sécurisation des téléversements d’avatars', 'Audit et limitation des requêtes API', 'Protection contre les doubles actions et inscriptions'],
        'Serveur et infrastructure' => ['Vérification de la configuration HTTPS', 'Renforcement de la configuration Docker', 'Protection des secrets et variables d’environnement', 'Vérification de l’isolation des fichiers privés', 'Sécurisation des tâches automatiques et du cron', 'Vérification des sauvegardes et tests de restauration'],
        'Sécurité de l’intégration Discord' => ['Suppression des anciennes associations automatiques par pseudo', 'Suppression de la création automatique de profils depuis Discord', 'Liaison sécurisée des comptes via OAuth2', 'Authentification et isolation de l’API du bot', 'Protection contre le rejeu des interactions', 'Vérification des permissions et de la révocation des accès', 'Journalisation et désactivation d’urgence du bot'],
        'Validation finale' => ['Tests de sécurité en conditions réelles', 'Vérification des journaux et de la confidentialité des erreurs', 'Tests de non-régression des fonctionnalités', 'Audit final avant ouverture aux membres'],
    ];
        $position = count($data['phases']);
        foreach ($data['phases'] as $i => $phase) {
            if ($phase['title'] === 'Sécurité') { $position = $i + 1; break; }
        }
        foreach ($sections as $name => $titles) {
            $index = null;
            foreach ($data['phases'] as $i => $phase) {
                if ($phase['title'] === 'Sécurité · '.$name) { $index = $i; break; }
            }
            if ($index === null) {
                $index = $position++;
                array_splice($data['phases'], $index, 0, [['title'=>'Sécurité · '.$name,'future'=>false,'tasks'=>[]]]);
            }
            $existing = array_column($data['phases'][$index]['tasks'], 'title');
            foreach ($titles as $title) {
                if (in_array($title, $existing, true)) continue;
                $initial = $title === 'Audit initial des sources';
                $data['phases'][$index]['tasks'][] = ['title'=>$title,'status'=>$initial?'done':'todo','visible'=>false,'notes'=>$initial?'Premier examen statique uniquement. Les corrections restent soumises à validation.':'À valider avant intervention avec le responsable technique.','finished'=>$initial?date('Y-m-d'):null];
            }
        }
        $data['security_plan_initialized'] = true;
    }
    if (empty($data['security_progress_initialized'])) {
        $updates = [
            'Correction de la protection CSRF' => ['doing', 'Correctif installé et actions normales validées. Tests de rejet des jetons absents ou invalides à terminer.'],
            'Vérification du stockage des mots de passe' => ['doing', 'Changement de mot de passe validé en interface. Vérification du stockage et tests des erreurs à terminer.'],
            'Renforcement de la durée et de l’expiration des sessions' => ['doing', 'Décision : conserver les durées actuelles. Vérifier les expirations existantes sans les modifier.'],
            'Protection contre les tentatives de connexion répétées' => ['doing', 'Limites de 10 échecs par compte et 20 par IP sur 15 minutes validées par le testeur. Déblocage automatique et concurrence à confirmer.'],
            'Vérification de la déconnexion et de la révocation des sessions' => ['doing', 'Révocation validée sous Docker : après changement du mot de passe, la fenêtre privée revient à la connexion, la session courante reste active. Déconnexion explicite à vérifier.'],
            'Sécurisation de la procédure d’inscription' => ['doing', 'Inscription testée : compte automatiquement actif, rôle membre et statut non vérifié. Contrôles serveur à auditer.'],
            'Vérification de la propriété des personnages' => ['doing', 'Personnage déjà associé refusé dans le formulaire. Propriété des personnages libres et contrôles serveur à vérifier.'],
            'Contrôle de la validation des nouveaux membres' => ['later', "Constat : un compte inscrit est automatiquement actif et peut participer aux activités sans vérification. Les pages officiers et administrateurs restent interdites selon le test. Un personnage déjà associé est refusé dans le formulaire.\nRisques : inscriptions extérieures, usurpation de personnages libres, participation non autorisée.\nProtection compensatoire : les officiers peuvent supprimer les comptes indésirables ; permissions et révocation à auditer.\nA — Validation obligatoire : profil et paramètres uniquement avant vérification.\nB — Lecture seule : consultation autorisée, création et participation interdites.\nC — Invitation : code individuel délivré par un officier.\nD — Maintien du fonctionnement actuel avec acceptation des risques.\nDécision provisoire : maintien actuel ; concertation avec les officiers avant release. Contrôles serveur, compatibilité Discord et conservation des comptes existants."],
            'Protection contre l’usurpation et les doublons de comptes' => ['doing', 'Refus visuel du personnage déjà associé validé. Vérifier les alts, les inscriptions simultanées et les contrôles serveur.'],
        ];
        foreach ($data['phases'] as &$phase) {
            if (strpos($phase['title'], 'Sécurité · ') !== 0) continue;
            foreach ($phase['tasks'] as &$task) {
                if (!isset($updates[$task['title']])) continue;
                [$status, $note] = $updates[$task['title']];
                if ($task['status'] !== 'done') {
                    $task['status'] = $status;
                    $task['finished'] = null;
                }
                $old = trim($task['notes'] ?? '');
                if ($old === 'À valider avant intervention avec le responsable technique.') $old = '';
                $combined = $old === '' ? $note : $old . "\n\n" . $note;
                if (strlen($combined) <= 4000) $task['notes'] = $combined;
                $task['visible'] = false;
            }
            unset($task);
        }
        unset($phase);
        $data['security_progress_initialized'] = true;
    }
    if (empty($data['security_functional_review_initialized'])) {
        $completed = ['Audit initial des sources', 'Correction de la protection CSRF', 'Vérification du stockage des mots de passe', 'Renforcement de la durée et de l’expiration des sessions', 'Protection contre les tentatives de connexion répétées', 'Vérification de la déconnexion et de la révocation des sessions'];
        foreach ($data['phases'] as &$phase) {
            foreach ($phase['tasks'] as &$task) {
                $title = $task['title'];
                if ($phase['title'] === 'Sécurité · Authentification et sessions' && in_array($title, $completed, true)) {
                    $task['status'] = 'done';
                    $task['finished'] = $task['finished'] ?? date('Y-m-d');
                } elseif ($phase['title'] === 'Sécurité' && $title === 'Audit des accès et protections' && $task['status'] === 'todo') {
                    $task['status'] = 'doing';
                } elseif ($phase['title'] === 'Sécurité · Validation finale' && $title === 'Tests de sécurité en conditions réelles') {
                    $note = 'Contrôles complémentaires reportés ici : rejet CSRF absent/invalide, stockage des mots de passe, erreurs de la modale, expiration des sessions sans changer leur durée, déblocage après 15 minutes, concurrence des connexions et déconnexion explicite.';
                    $old = trim($task['notes'] ?? '');
                    $combined = $old === '' ? $note : $old . "\n\n" . $note;
                    if (strpos($old, $note) === false && strlen($combined) <= 4000) $task['notes'] = $combined;
                }
            }
            unset($task);
        }
        unset($phase);
        $data['security_functional_review_initialized'] = true;
    }
    if (empty($data['security_v14_initialized'])) {
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Sécurité · Comptes et identité des membres') continue;
            foreach ($phase['tasks'] as &$task) {
                if ($task['title'] !== 'Sécurisation des codes d’activation et de récupération') continue;
                $task['status'] = 'done';
                $task['finished'] = '2026-11-27';
                $note = 'V14 — Validée sous Docker le 27/11/2026 : révocation immédiate des sessions et invalidation de l’ancien mot de passe dès la réinitialisation, code valable 7 jours et à usage unique, protection contre les activations simultanées, activation et reconnexion validées.';
                $old = trim($task['notes'] ?? '');
                if ($old === 'À valider avant intervention avec le responsable technique.') $old = '';
                $combined = $old === '' ? $note : $old . "\n\n" . $note;
                if (strlen($combined) <= 4000) $task['notes'] = $combined;
            }
            unset($task);
        }
        unset($phase);
        $data['security_v14_initialized'] = true;
    }
    if (empty($data['security_v15_initialized'])) {
        $updates = [
            'Audit de la hiérarchie des permissions' => ['done', 'Hiérarchie membre, raid lead, officier et administrateur validée. Modification des autres comptes réservée aux rangs autorisés.'],
            'Vérification des accès administrateurs et officiers' => ['done', 'Restrictions de modification des profils, du statut vérifié et de réinitialisation des accès validées. Contrôle des permissions dans la transaction de réinitialisation.'],
            'Protection des profils, personnages et données personnelles' => ['doing', 'Permissions de modification des profils, personnages, progression raid et disponibilités validées. Audit transversal des accès directs aux données à poursuivre.'],
            'Tests avec plusieurs comptes de rang différent' => ['done', 'Tests fonctionnels V15 validés avec les différents rangs ; non-régression de la réinitialisation V14 confirmée.'],
        ];
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Sécurité · Permissions et contrôle des accès') continue;
            foreach ($phase['tasks'] as &$task) {
                if (!isset($updates[$task['title']])) continue;
                [$status, $detail] = $updates[$task['title']];
                if ($task['status'] !== 'done' || $status === 'done') {
                    $task['status'] = $status;
                    $task['finished'] = $status === 'done' ? ($task['finished'] ?? '2026-11-27') : null;
                }
                $note = 'V15 — Validée sous Docker le 27/11/2026 : '.$detail;
                $old = trim($task['notes'] ?? '');
                if ($old === 'À valider avant intervention avec le responsable technique.') $old = '';
                $combined = $old === '' ? $note : $old . "\n\n" . $note;
                if (strpos($old, $note) === false && strlen($combined) <= 4000) $task['notes'] = $combined;
            }
            unset($task);
        }
        unset($phase);
        $data['security_v15_initialized'] = true;
    }
    if (empty($data['security_v16_initialized'])) {
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Sécurité · Permissions et contrôle des accès') continue;
            foreach ($phase['tasks'] as &$task) {
                if ($task['title'] !== 'Protection des profils, personnages et données personnelles') continue;
                $task['status'] = 'done';
                $task['finished'] = '2026-11-27';
                $note = 'V16 — Validée sous Docker le 27/11/2026 : contrôles des personnages et de la progression raid renforcés, réponses Wars et synchronisation AION sécurisées. Tous les tests fonctionnels du correctif sont validés par le responsable.';
                $old = trim($task['notes'] ?? '');
                $combined = $old === '' ? $note : $old . "\n\n" . $note;
                if (strpos($old, $note) === false && strlen($combined) <= 4000) $task['notes'] = $combined;
            }
            unset($task);
        }
        unset($phase);
        $data['security_v16_initialized'] = true;
    }
    if (empty($data['security_v17_initialized'])) {
        $updates = [
            'Vérification des protections contre les injections SQL' => 'Requêtes préparées conservées et tests fonctionnels du correctif validés.',
            'Vérification des protections contre les attaques XSS' => 'Échappement HTML confirmé dans le titre et la description des salles, filtrage des URL et CSP renforcés.',
            'Validation des données reçues côté serveur' => 'Contrôles des paramètres malformés et des réponses de rafraîchissement renforcés ; audit API et téléversements restant distincts.',
        ];
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Sécurité · Protection des données et des requêtes') continue;
            foreach ($phase['tasks'] as &$task) {
                if (!isset($updates[$task['title']])) continue;
                $task['status'] = 'done';
                $task['finished'] = $task['finished'] ?? '2026-11-27';
                $note = 'V17 — Validée sous Docker le 27/11/2026 : '.$updates[$task['title']];
                $old = trim($task['notes'] ?? '');
                $combined = $old === '' ? $note : $old . "\n\n" . $note;
                if (strpos($old, $note) === false && strlen($combined) <= 4000) $task['notes'] = $combined;
            }
            unset($task);
        }
        unset($phase);
        $data['security_v17_initialized'] = true;
    }
    if (empty($data['security_v18_initialized'])) {
        $updates = [
            'Sécurité · Serveur et infrastructure' => [
                'Renforcement de la configuration Docker' => ['done', 'Reconstruction et démarrage du conteneur validés.'],
                'Vérification de l’isolation des fichiers privés' => ['done', 'Les cinq URL privées testées sont inaccessibles sous Docker.'],
                'Vérification de la configuration HTTPS' => ['doing', 'Compatibilité HTTP locale validée ; HTTPS et proxies à vérifier chez l’hébergeur.'],
                'Sécurisation des tâches automatiques et du cron' => ['doing', 'Contrôle de la clé renforcé ; exécution réelle et configuration de production à vérifier.'],
            ],
            'Sécurité · Validation finale' => [
                'Tests de non-régression des fonctionnalités' => ['done', 'Tous les tests fonctionnels V18 sous Docker validés, dont actualisation automatique.'],
                'Tests de sécurité en conditions réelles' => ['doing', 'Série de correctifs de sécurité essentielle validée en local ; contrôles complémentaires et production restant à vérifier.'],
                'Vérification des journaux et de la confidentialité des erreurs' => ['doing', 'Configuration renforcée ; journaux et erreurs à contrôler en production.'],
            ],
        ];
        foreach ($data['phases'] as &$phase) {
            foreach ($phase['tasks'] as &$task) {
                $update = $updates[$phase['title']][$task['title']] ?? null;
                if ($update === null) continue;
                [$status, $detail] = $update;
                if ($task['status'] !== 'done' || $status === 'done') {
                    $task['status'] = $status;
                    $task['finished'] = $status === 'done' ? ($task['finished'] ?? '2026-11-27') : null;
                }
                $note = 'V18 — Validée sous Docker le 27/11/2026 : '.$detail;
                $old = trim($task['notes'] ?? '');
                $combined = $old === '' ? $note : $old . "\n\n" . $note;
                if (strpos($old, $note) === false && strlen($combined) <= 4000) $task['notes'] = $combined;
            }
            unset($task);
        }
        unset($phase);
        $data['security_v18_initialized'] = true;
    }
    // Intégrer les avancées sans écraser les autres phases ni les réglages de visibilité.
    if (empty($data['bot_modules_initialized'])) {
        $merge = static function(string $name, bool $future, array $items) use (&$data): void {
            $index = null;
            foreach ($data['phases'] as $i => $phase) {
                if ($phase['title'] === $name) { $index = $i; break; }
            }
            if ($index === null) {
                $index = count($data['phases']);
                $data['phases'][] = ['title'=>$name,'future'=>$future,'tasks'=>[]];
            }
            $data['phases'][$index]['future'] = $future;
            foreach ($items as $title => [$status, $note]) {
                $found = false;
                foreach ($data['phases'][$index]['tasks'] as &$task) {
                    if ($task['title'] !== $title) continue;
                    $task['status'] = $status;
                    $task['finished'] = $status === 'done' ? ($task['finished'] ?? '2026-11-28') : null;
                    $old = trim($task['notes'] ?? '');
                    if (strpos($old, $note) === false && strlen($old."\n\n".$note) <= 4000) $task['notes'] = trim($old."\n\n".$note);
                    $found = true;
                    break;
                }
                unset($task);
                if (!$found) $data['phases'][$index]['tasks'][] = ['title'=>$title,'status'=>$status,'visible'=>true,'notes'=>$note,'finished'=>$status === 'done' ? '2026-11-28' : null];
            }
        };
        $merge('Bot Discord', false, [
            'Bot facultatif et indépendant'=>['done','Bot Discord privé, administration dédiée et modules indépendants.'],
            'Notifications et rappels'=>['done','Annonces Wars, mentions configurables et rappels compacts validés en local.'],
            'Liaison des comptes'=>['done','Association manuelle des identifiants Discord ; OAuth2 non retenu pour le moment.'],
            'Inscriptions depuis Discord'=>['doing','Wars fonctionnelles en local ; Raids et Donjons implémentés, tests réels à effectuer.'],
            'Compositions officielles Wars sur Discord'=>['done','Images HD des troupes, publication et suppression des messages.'],
            'Administration des modules Wars, Raids et Donjons'=>['done','Réglages indépendants et messages de test validés.'],
            'Annonces automatiques des Donjons'=>['done','Publication avec illustration du catalogue et rôles demandés observée sur Discord.'],
            'Annonces automatiques des Raids'=>['done','Publication avec illustration, difficulté, restrictions et rôles observée sur Discord.'],
            'Mode local centralisé'=>['doing','Réglage implémenté ; vérifier les liens en production et après actualisation.'],
            'Inscriptions et désinscriptions Raids et Donjons'=>['doing','Boutons et sélection du personnage implémentés ; tunnel arrêté, tests reportés.'],
            'Tests globaux Discord et non-régression'=>['todo','Vérifier inscriptions, réserve, rôles, comptes non liés, permissions, désactivation, rejeu, salles closes et actualisation sans doublons.'],
        ]);
        $merge('PvE', false, [
            'Sélection multi-personnages dans les salles'=>['done','Correctifs de sélection et présentation des personnages validés en local.'],
        ]);
        $merge('PvP & Abysses', false, [
            'Horaires de présence et filtrage des Wars'=>['done','Horaires configurables et filtrage des membres à placer.'],
            'Cartes compactes et personnages des Wars'=>['done','Présentation des groupes et sélection des personnages harmonisées.'],
        ]);
        $merge('Release officielle', false, [
            'Documentation et diffusion'=>['doing','Guides Discord partiellement actualisés ; revue globale après les tests.'],
            'Validation du bot Discord en production'=>['todo','Domaine HTTPS, cron, permissions Discord et désactivation du mode local.'],
        ]);
        $merge('Évolutions futures du bot Discord', true, [
            'Gestion des salles Raids et Donjons depuis Discord'=>['later','Modification des rôles et paramètres par le créateur ; développement reporté.'],
            'Création des salles Raids et Donjons depuis Discord'=>['later','Commandes et formulaires privés ; développement reporté.'],
            'Bot Discord conversationnel avec intelligence artificielle'=>['later','Projet facultatif après les priorités du site.'],
        ]);
        $merge('Évolutions communautaires', true, [
            'Tableau tactique interactif'=>['later','Maquette disponible ; attendre les retours de la Légion avant développement.'],
        ]);
        $data['bot_modules_initialized'] = true;
    }
    // Ajouter le suivi des rosters une seule fois, sans écraser les réglages existants.
    if (empty($data['rosters_plan_initialized'])) {
        $items = [
            'Interface et design des rosters' => ['done', 'Cartes horizontales, troupes de cinq, avatars officiels, couronne du Raid Leader et onglets validés.'],
            'SQLite et permissions des rosters' => ['done', 'Création, modification, suppression réservée aux officiers avec confirmation nominative et journalisation.'],
            'Gestion des membres des rosters' => ['done', 'Main et alts, déplacements, échanges, GS moyen, protection des doublons et troupes occupées, croix de retrait et rôle automatique.'],
            'Planification des raids de roster' => ['todo', 'Prochaine étape : réutiliser les salles, importer la composition, choisir raid et difficulté, mode privé par défaut ou recrutement, filtres et contrôle des accès directs. Aucune publication Discord.'],
            'Présences et remplaçants des rosters' => ['todo', 'Présent, absent, incertain, en attente ; places réservées et remplaçants temporaires sans modifier le roster permanent.'],
            'Progression et clears des rosters' => ['todo', 'Réutiliser les clears existants et conserver un historique des compositions.'],
            'Tests et sécurisation des rosters' => ['todo', 'Permissions, confidentialité, concurrence SQLite, responsive et non-régression.'],
            'Documentation des rosters' => ['todo', 'Guides membres, Raid Leaders, officiers et documentation technique ; validation finale sous Docker.'],
        ];
        $index = null;
        foreach ($data['phases'] as $i => $phase) {
            if ($phase['title'] === 'Rosters') { $index = $i; break; }
        }
        if ($index === null) {
            $index = count($data['phases']);
            $data['phases'][] = ['title'=>'Rosters','future'=>false,'tasks'=>[]];
        }
        foreach ($items as $title => [$status, $note]) {
            foreach ($data['phases'][$index]['tasks'] as $task) {
                if ($task['title'] === $title) continue 2;
            }
            $data['phases'][$index]['tasks'][] = ['title'=>$title,'status'=>$status,'visible'=>true,'notes'=>$note,'finished'=>$status === 'done' ? '2026-11-28' : null];
        }
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Évolutions futures du bot Discord') continue;
            foreach ($phase['tasks'] as $task) {
                if ($task['title'] === 'Intégration des rosters au bot Discord') continue 2;
            }
            $phase['tasks'][] = ['title'=>'Intégration des rosters au bot Discord','status'=>'later','visible'=>true,'notes'=>'Reportée : aucune annonce ni rappel de roster avant validation spécifique.','finished'=>null];
        }
        unset($phase);
        $data['rosters_plan_initialized'] = true;
    }
    // Actualisation ponctuelle du 29 novembre 2026 ; conserve les réglages ultérieurs.
    if (empty($data['roadmap_20261129_initialized'])) {
        $updates = [
            'Rosters' => [
                'Planification des raids de roster' => ['done', 'Création privée, import de la composition, choix du raid et de la difficulté ; recrutement configurable. Filtres 4E suivis séparément.'],
                'Présences et remplaçants des rosters' => ['doing', 'Réponses de présence et gestion des places implémentées ; validation complète des remplacements à poursuivre.'],
                '4E — Filtres et affichage des rosters' => ['todo', 'Prochaine étape : filtres, lisibilité et cohérence des affichages.'],
            ],
            'Bot Discord' => [
                'Inscriptions depuis Discord' => ['done', 'Wars, raids et donjons : inscriptions et choix du personnage.'],
                'Inscriptions et désinscriptions Raids et Donjons' => ['done', 'Interactions disponibles dans la version actuelle.'],
                'Gestion des compositions depuis Discord' => ['done', 'Gestion des placements et réservistes.'],
                'Gestion des salles Raids et Donjons depuis Discord' => ['done', 'Prolongation, fermeture, réouverture, annulation et finalisation avec ou sans clear.'],
                'Harmonisation du Bot Discord et migration SQLite V40' => ['done', 'Migration des paramètres et journaux vers les noms bot_.'],
            ],
            'Performances' => [
                'Audit des performances' => ['done', 'Audit réalisé selon le bilan du projet ; aucune optimisation forcée.'],
            ],
        ];
        // Déplacer la gestion Discord déjà prévue, sans dupliquer ni perdre ses réglages.
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Évolutions futures du bot Discord') continue;
            foreach ($phase['tasks'] as $i => $task) {
                if ($task['title'] !== 'Gestion des salles Raids et Donjons depuis Discord') continue;
                foreach ($data['phases'] as &$target) {
                    if ($target['title'] !== 'Bot Discord') continue;
                    if (!in_array($task['title'], array_column($target['tasks'], 'title'), true)) $target['tasks'][] = $task;
                    unset($phase['tasks'][$i]);
                    break;
                }
                unset($target);
            }
            $phase['tasks'] = array_values($phase['tasks']);
        }
        unset($phase);
        foreach ($updates as $name => $items) {
            foreach ($data['phases'] as &$phase) {
                if ($phase['title'] !== $name) continue;
                foreach ($items as $title => [$status, $note]) {
                    $found = false;
                    foreach ($phase['tasks'] as &$task) {
                        if ($task['title'] !== $title) continue;
                        $task['status'] = $status;
                        $task['finished'] = $status === 'done' ? ($task['finished'] ?? '2026-11-29') : null;
                        $old = trim($task['notes'] ?? '');
                        if (!str_contains($old, $note) && strlen($old."\n\n".$note) <= 4000) $task['notes'] = trim($old."\n\n".$note);
                        $found = true;
                        break;
                    }
                    unset($task);
                    if (!$found) $phase['tasks'][] = ['title'=>$title,'status'=>$status,'visible'=>true,'notes'=>$note,'finished'=>$status === 'done' ? '2026-11-29' : null];
                }
                break;
            }
            unset($phase);
        }
        $data['roadmap_20261129_initialized'] = true;
    }
    if (empty($data['roster_ergonomics_initialized'])) {
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Rosters') continue;
            foreach ($phase['tasks'] as &$task) {
                if ($task['title'] === '4E — Filtres et affichage des rosters') {
                    $task['title'] = 'Rosters — Filtres et ergonomie';
                    if ($task['status'] === 'todo') $task['status'] = 'doing';
                }
                $task['notes'] = str_replace('Filtres 4E suivis séparément.', 'Filtres et ergonomie suivis séparément.', $task['notes'] ?? '');
            }
            unset($task);
        }
        unset($phase);
        $data['roster_ergonomics_initialized'] = true;
    }
    // Validation utilisateur du 29 novembre : clôture des rosters et des guides.
    if (empty($data['rosters_docs_validated_20261129'])) {
        $validated = [
            'Rosters' => [
                'Présences et remplaçants des rosters',
                'Rosters — Filtres et ergonomie',
                'Progression et clears des rosters',
                'Tests et sécurisation des rosters',
                'Documentation des rosters',
            ],
            'Release officielle' => ['Documentation et diffusion'],
        ];
        foreach ($data['phases'] as &$phase) {
            foreach ($phase['tasks'] as &$task) {
                if ($phase['title'] === 'Rosters' && $task['title'] === '4E — Filtres et affichage des rosters') {
                    $task['title'] = 'Rosters — Filtres et ergonomie';
                }
                if (!in_array($task['title'], $validated[$phase['title']] ?? [], true)) continue;
                if ($phase['title'] === 'Release officielle') $task['title'] = 'Documentation';
                $task['status'] = 'done';
                $task['finished'] = $task['finished'] ?? '2026-11-29';
                $note = $phase['title'] === 'Release officielle'
                    ? 'Documentation validée par le responsable ; diffusion publique non vérifiée.'
                    : 'Étape validée par le responsable le 29 novembre 2026.';
                $old = trim($task['notes'] ?? '');
                if (!str_contains($old, $note) && strlen($old."\n\n".$note) <= 4000) {
                    $task['notes'] = trim($old."\n\n".$note);
                }
            }
            unset($task);
        }
        unset($phase);
        $data['rosters_docs_validated_20261129'] = true;
    }
    // Bilan des convocations validées localement le 29 novembre 2026.
    if (empty($data['roster_discord_validated_20261129'])) {
        $items = [
            'Liaison des comptes'=>['done','Liaison OAuth2, association manuelle, dissociation et réassociation validées sous Docker.'],
            'Intégration des rosters au bot Discord'=>['done','Convocations privées, réponses Présent / Incertain / Absent, synchronisation bidirectionnelle et modification de sortie validées en local.'],
            'Traitement automatique des convocations'=>['done','Déclenchement après réponse HTTP et service Docker roster-cron ; envoi automatique confirmé.'],
            'Annulations et rappels des convocations'=>['todo','Fonctions implémentées ; tests réels encore à confirmer.'],
            'Documentation des convocations et OAuth2'=>['done','Guides techniques, administrateurs et membres actualisés.'],
        ];
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] === 'Évolutions futures du bot Discord') {
                $phase['tasks'] = array_values(array_filter($phase['tasks'], static fn($t)=>$t['title'] !== 'Intégration des rosters au bot Discord'));
            }
            foreach ($phase['tasks'] as &$task) {
                if ($task['title'] === 'Nettoyage Siel et migration SQLite V40') $task['title'] = 'Harmonisation du Bot Discord et migration SQLite V40';
                if ($task['title'] === 'Liaison sécurisée des comptes via OAuth2') {
                    $task['status']='done'; $task['finished']=$task['finished'] ?? '2026-11-29';
                }
            }
            unset($task);
        }
        unset($phase);
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Bot Discord') continue;
            $phase['future']=false;
            foreach ($items as $title=>[$status,$note]) {
                $index=array_search($title,array_column($phase['tasks'],'title'),true);
                if ($index===false) { $index=count($phase['tasks']); $phase['tasks'][]=['title'=>$title,'visible'=>true]; }
                $phase['tasks'][$index]['status']=$status;
                $phase['tasks'][$index]['notes']=$note;
                $phase['tasks'][$index]['finished']=$status==='done' ? ($phase['tasks'][$index]['finished'] ?? '2026-11-29') : null;
            }
        }
        unset($phase);
        $data['roster_discord_validated_20261129']=true;
    }
    // Normaliser les libellés historiques, y compris les roadmaps déjà enregistrées.
    foreach ($data['phases'] as &$phase) {
        $phase['title'] = preg_replace('/\bsiel\b/iu', 'Bot Discord', $phase['title']);
        foreach ($phase['tasks'] as &$task) {
            if ($task['title'] === 'Nettoyage Siel et migration SQLite V40') $task['title'] = 'Harmonisation du Bot Discord et migration SQLite V40';
            $task['title'] = preg_replace('/\bsiel\b/iu', 'Bot Discord', $task['title']);
            $task['notes'] = preg_replace('/\bsiel\b/iu', 'Bot Discord', $task['notes'] ?? '');
        }
        unset($task);
        $seenMigration = false;
        foreach ($phase['tasks'] as $i=>$task) {
            if ($task['title'] !== 'Harmonisation du Bot Discord et migration SQLite V40') continue;
            if ($seenMigration) unset($phase['tasks'][$i]);
            $seenMigration = true;
        }
        $phase['tasks'] = array_values($phase['tasks']);
    }
    unset($phase);
    if (empty($data['bot_admin_review_20261129'])) {
        $items = [
            'Ergonomie de l’administration du Bot Discord'=>['doing','Sept onglets harmonisés, interrupteurs et encadrés présents ; validation visuelle à confirmer.'],
            'Diagnostic et journal du Bot Discord'=>['doing','Diagnostic et journal détaillé désactivés par défaut, 50 événements, filtres et pagination ; tests Docker à confirmer.'],
            'Mise en sécurité Discord lors d’une migration'=>['doing','Commande CLI explicite disponible ; test sur copie SQLite avant production.'],
            'Documentation illustrée du Bot Discord'=>['done','Guides actualisés et captures réelles de navigation ; contrôle du rendu en local à effectuer.'],
        ];
        foreach ($data['phases'] as &$phase) {
            if ($phase['title'] !== 'Bot Discord') continue;
            foreach ($items as $title=>[$status,$note]) {
                if (!in_array($title,array_column($phase['tasks'],'title'),true)) $phase['tasks'][]=['title'=>$title,'status'=>$status,'visible'=>true,'notes'=>$note,'finished'=>$status==='done'?'2026-11-29':null];
            }
        }
        unset($phase);
        $data['bot_admin_review_20261129']=true;
    }
    return $data;
}
