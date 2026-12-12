<?php
declare(strict_types=1);

const MEMBER_FIELDS = [
    'pseudo', 'classe', 'role', 'gs', 'cp', 'connaissance', 'meilleure_etape', 'objectif', 'jours',
    'creneau', 'helper', 'inscription', 'clear_semaine', 'shot_caller', 'notes', 'verifie',
];

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $path = cfg('db_path');
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec(defined('DISCORD_INTERACTION_REQUEST') ? 'PRAGMA busy_timeout = 350' : 'PRAGMA busy_timeout = 5000');
    migrate($pdo);
    return $pdo;
}

/** Schéma versionné via PRAGMA user_version : ajoute une étape pour chaque évolution. */
function migrate(PDO $pdo): void
{
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version < 1) {
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec(<<<SQL
            CREATE TABLE members (
                id                 INTEGER PRIMARY KEY,
                pseudo             TEXT NOT NULL UNIQUE COLLATE NOCASE,
                password_hash      TEXT,
                activation_hash    TEXT,
                activation_expires INTEGER,
                is_officer         INTEGER NOT NULL DEFAULT 0,
                classe             TEXT NOT NULL DEFAULT 'Autre',
                role               TEXT,
                gs                 INTEGER,
                cp                 INTEGER,
                connaissance       TEXT,
                meilleure_etape    TEXT,
                objectif           TEXT,
                jours              TEXT NOT NULL DEFAULT '',
                creneau            TEXT,
                helper             INTEGER NOT NULL DEFAULT 0,
                inscription        TEXT NOT NULL DEFAULT 'À confirmer',
                clear_semaine      INTEGER NOT NULL DEFAULT 0,
                shot_caller        INTEGER NOT NULL DEFAULT 0,
                notes              TEXT,
                verifie            INTEGER NOT NULL DEFAULT 0,
                created_at         INTEGER NOT NULL,
                updated_at         INTEGER NOT NULL
            );
            CREATE TABLE rooms (
                id               INTEGER PRIMARY KEY,
                slug             TEXT NOT NULL UNIQUE,
                title            TEXT NOT NULL,
                etape            TEXT,
                objectif         TEXT,
                leader_id        INTEGER REFERENCES members(id) ON DELETE SET NULL,
                capacity         INTEGER NOT NULL,
                reserve_capacity INTEGER NOT NULL,
                starts_at        INTEGER,
                join_opened_at   INTEGER NOT NULL,
                join_until       INTEGER NOT NULL,
                min_gs           INTEGER,
                allow_cleared    INTEGER NOT NULL DEFAULT 0,
                notes            TEXT,
                status           TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','done','cancelled')),
                outcome          TEXT,
                version          INTEGER NOT NULL DEFAULT 1,
                created_at       INTEGER NOT NULL,
                closed_at        INTEGER
            );
            CREATE INDEX rooms_status ON rooms(status);
            CREATE TABLE room_members (
                room_id    INTEGER NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
                member_id  INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
                slot       TEXT NOT NULL CHECK (slot IN ('main','reserve')),
                slot_since INTEGER NOT NULL,
                late       INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (room_id, member_id)
            );
            CREATE INDEX room_members_member ON room_members(member_id);
            CREATE TABLE room_log (
                id      INTEGER PRIMARY KEY,
                room_id INTEGER NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
                ts      INTEGER NOT NULL,
                message TEXT NOT NULL
            );
            CREATE TABLE auth_attempts (
                ip TEXT NOT NULL,
                ts INTEGER NOT NULL
            );
            CREATE INDEX auth_attempts_ip ON auth_attempts(ip, ts);
        SQL);
        seed_members($pdo);
        $pdo->exec('PRAGMA user_version = 1');
        $pdo->exec('COMMIT');
    }
    if ($version < 2) {
        // listes déroulantes en base, éditables depuis le site
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec(<<<SQL
            CREATE TABLE options (
                id         INTEGER PRIMARY KEY,
                list       TEXT NOT NULL,
                value      TEXT NOT NULL,
                position   INTEGER NOT NULL DEFAULT 0,
                active     INTEGER NOT NULL DEFAULT 1,
                icon       TEXT,
                color      TEXT,
                required   INTEGER NOT NULL DEFAULT 0,
                updated_at INTEGER NOT NULL,
                UNIQUE (list, value COLLATE NOCASE)
            );
        SQL);
        seed_options($pdo);
        $pdo->exec('PRAGMA user_version = 2');
        $pdo->exec('COMMIT');
    }
    if ($version < 3) {
        // lien avec le personnage en jeu (lecture automatique du GS et du CP)
        $pdo->exec('BEGIN IMMEDIATE');
        foreach ([
            'perso TEXT',             // nom du personnage en jeu, si différent du pseudo
            'aion_char_id TEXT',      // identifiant du personnage sur le site officiel
            'aion_level INTEGER',
            'aion_legion TEXT',       // légion indiquée par la fiche officielle
            'synced_at INTEGER',      // dernière lecture réussie
            'sync_status TEXT',       // ok, not_found, error
            'sync_message TEXT',
            'sync_tried_at INTEGER',  // dernière tentative
        ] as $col) {
            $pdo->exec("ALTER TABLE members ADD COLUMN $col");
        }
        $pdo->exec("CREATE TABLE kv (key TEXT PRIMARY KEY, value TEXT NOT NULL)");
        $pdo->exec("INSERT INTO kv (key, value) VALUES ('aion_tick', '0')");
        $pdo->exec('PRAGMA user_version = 3');
        $pdo->exec('COMMIT');
    }
    if ($version < 4) {
        // places numérotées dans le groupe, avec un rôle recherché par place (NULL = tous rôles)
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec(<<<SQL
            CREATE TABLE room_slots (
                room_id  INTEGER NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
                position INTEGER NOT NULL,
                role     TEXT,
                PRIMARY KEY (room_id, position)
            );
            ALTER TABLE room_members ADD COLUMN position INTEGER;
        SQL);
        foreach ($pdo->query('SELECT id, capacity FROM rooms')->fetchAll() as $r) {
            for ($i = 0; $i < (int) $r['capacity']; $i++) {
                $pdo->prepare('INSERT INTO room_slots (room_id, position) VALUES (?, ?)')->execute([$r['id'], $i]);
            }
            $mains = $pdo->prepare("SELECT member_id FROM room_members WHERE room_id = ? AND slot = 'main' ORDER BY slot_since, rowid");
            $mains->execute([$r['id']]);
            foreach ($mains->fetchAll(PDO::FETCH_COLUMN) as $i => $mid) {
                $pdo->prepare('UPDATE room_members SET position = ? WHERE room_id = ? AND member_id = ?')->execute([$i, $r['id'], $mid]);
            }
        }
        $pdo->exec('CREATE UNIQUE INDEX room_members_position ON room_members(room_id, position) WHERE position IS NOT NULL');
        $pdo->exec('PRAGMA user_version = 4');
        $pdo->exec('COMMIT');
    }
    if ($version < 5) {
        // Réserve volontaire : le joueur ne monte pas automatiquement dans le groupe
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec('ALTER TABLE room_members ADD COLUMN voluntary INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('PRAGMA user_version = 5');
        $pdo->exec('COMMIT');
    }
    if ($version < 6) {
        // Type de salle : raid (étape, objectif, délai d'inscription, clear de la semaine) ou donjon (rien de tout ça)
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec("ALTER TABLE rooms ADD COLUMN kind TEXT NOT NULL DEFAULT 'raid' CHECK (kind IN ('raid','donjon'))");
        $pdo->exec('PRAGMA user_version = 6');
        $pdo->exec('COMMIT');
    }
    if ($version < 7) {
        // Raid lead : gère toutes les salles et consulte les profils, sans rien modifier
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec('ALTER TABLE members ADD COLUMN is_raid_lead INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('PRAGMA user_version = 7');
        $pdo->exec('COMMIT');
    }
    if ($version < 8) {
        // Chef de légion : seul à donner ou retirer le rang d'officier, et à agir sur les officiers
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec('ALTER TABLE members ADD COLUMN is_leader INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('PRAGMA user_version = 8');
        $pdo->exec('COMMIT');
    }
    if ($version < 9) {
        // Wars de légion : inscriptions (rôle + statut), troupes, groupes et places organisés par les officiers
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec(<<<SQL
            CREATE TABLE wars (
                id           INTEGER PRIMARY KEY,
                starts_at    INTEGER NOT NULL UNIQUE,
                message      TEXT,
                cancelled    INTEGER NOT NULL DEFAULT 0,
                published_at INTEGER,
                version      INTEGER NOT NULL DEFAULT 1,
                updated_by   TEXT,
                updated_at   INTEGER NOT NULL,
                created_at   INTEGER NOT NULL
            );
            CREATE TABLE war_signups (
                war_id     INTEGER NOT NULL REFERENCES wars(id) ON DELETE CASCADE,
                member_id  INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
                role       TEXT,
                status     TEXT NOT NULL CHECK (status IN ('present','late','tentative','bench','absent')),
                signed_at  INTEGER NOT NULL,
                updated_at INTEGER NOT NULL,
                PRIMARY KEY (war_id, member_id)
            );
            CREATE TABLE war_troops (
                id       INTEGER PRIMARY KEY,
                war_id   INTEGER NOT NULL REFERENCES wars(id) ON DELETE CASCADE,
                position INTEGER NOT NULL,
                name     TEXT NOT NULL
            );
            CREATE INDEX war_troops_war ON war_troops (war_id, position);
            CREATE TABLE war_groups (
                id       INTEGER PRIMARY KEY,
                troop_id INTEGER NOT NULL REFERENCES war_troops(id) ON DELETE CASCADE,
                position INTEGER NOT NULL,
                size     INTEGER NOT NULL DEFAULT 5 CHECK (size BETWEEN 1 AND 12)
            );
            CREATE INDEX war_groups_troop ON war_groups (troop_id, position);
            CREATE TABLE war_places (
                war_id    INTEGER NOT NULL REFERENCES wars(id) ON DELETE CASCADE,
                group_id  INTEGER NOT NULL REFERENCES war_groups(id) ON DELETE CASCADE,
                slot      INTEGER NOT NULL,
                member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
                PRIMARY KEY (group_id, slot),
                UNIQUE (war_id, member_id)
            );
            SQL);
        $pdo->exec('PRAGMA user_version = 9');
        $pdo->exec('COMMIT');
    }
    if ($version < 10) {
        // Bot Discord : compte Discord lié à chaque membre, message Discord de chaque war
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->exec(<<<SQL
            ALTER TABLE members ADD COLUMN discord_id TEXT;
            ALTER TABLE members ADD COLUMN discord_name TEXT;
            CREATE UNIQUE INDEX members_discord ON members (discord_id) WHERE discord_id IS NOT NULL;
            ALTER TABLE wars ADD COLUMN discord_channel_id TEXT;
            ALTER TABLE wars ADD COLUMN discord_message_id TEXT;
            ALTER TABLE wars ADD COLUMN discord_dirty INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE wars ADD COLUMN discord_synced_at INTEGER;
            ALTER TABLE wars ADD COLUMN discord_error TEXT;
            ALTER TABLE wars ADD COLUMN discord_reminded_at INTEGER;
            SQL);
        $pdo->exec('PRAGMA user_version = 10');
        $pdo->exec('COMMIT');
    }
    if ($version < 11) {
        $pdo->beginTransaction();
        $cols = $pdo->query('PRAGMA table_info(members)')->fetchAll();
        if (!in_array('aion_avatar', array_column($cols, 'name'), true)) $pdo->exec('ALTER TABLE members ADD COLUMN aion_avatar TEXT');
        $pdo->exec('ALTER TABLE members ADD COLUMN character_removed INTEGER NOT NULL DEFAULT 0');
        $pdo->exec("CREATE TABLE member_characters (id INTEGER PRIMARY KEY, member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE, name TEXT NOT NULL COLLATE NOCASE, classe TEXT NOT NULL, role TEXT, gs INTEGER, cp INTEGER, UNIQUE(member_id,name))");
        $pdo->exec('PRAGMA user_version = 11');
        $pdo->commit();
    }

    if ($version < 12) {
        $pdo->beginTransaction();
        foreach (['aion_char_id TEXT','aion_avatar TEXT','aion_level INTEGER','aion_legion TEXT','synced_at INTEGER'] as $column) {
            $pdo->exec('ALTER TABLE member_characters ADD COLUMN ' . $column);
        }
        $pdo->exec('PRAGMA user_version = 12');
        $pdo->commit();
    }

    if ($version < 13) {
        $pdo->beginTransaction();
        $pdo->exec("CREATE TABLE raid_catalog (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, subtitle TEXT NOT NULL DEFAULT '', description TEXT NOT NULL DEFAULT '', enabled INTEGER NOT NULL DEFAULT 1, settings TEXT NOT NULL)");
        $pdo->exec("CREATE TABLE raid_progress (member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE, character_id INTEGER NOT NULL DEFAULT 0, raid_id INTEGER NOT NULL REFERENCES raid_catalog(id), data TEXT NOT NULL, clear_semaine INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(member_id,character_id,raid_id))");
        $settings = json_encode(['connaissance'=>DEFAULT_OPTIONS['connaissance'],'meilleure_etape'=>DEFAULT_OPTIONS['etape'],'objectif'=>DEFAULT_OPTIONS['objectif'],'helper'=>true,'shot_caller'=>true,'clear_semaine'=>true], JSON_THROW_ON_ERROR);
        $pdo->prepare('INSERT INTO raid_catalog(id,name,subtitle,description,settings) VALUES(1,?,?,?,?)')->execute(['Ludra','Forge abyssale',"Ludra de la Tempête, un ancien dragon rebelle ressuscité par l’énergie des Abysses.",$settings]);
        $insert = $pdo->prepare('INSERT INTO raid_progress VALUES(?,0,1,?,?)');
        foreach ($pdo->query('SELECT * FROM members WHERE character_removed=0')->fetchAll() as $row) {
            $data = array_intersect_key($row,array_flip(['connaissance','meilleure_etape','objectif','helper','shot_caller']));
            $insert->execute([$row['id'],json_encode($data,JSON_THROW_ON_ERROR),$row['clear_semaine']]);
        }
        $pdo->exec('PRAGMA user_version = 13');
        $pdo->commit();
    }

    if ($version < 14) {
        $pdo->beginTransaction();
        // Conserver les lignes existantes : privilégier la progression principale, puis compléter avec les personnages secondaires.
        $rows=$pdo->query('SELECT * FROM raid_progress ORDER BY member_id,raid_id,character_id')->fetchAll();
        $merged=[];
        foreach ($rows as $r) {
            $k=$r['member_id'].':'.$r['raid_id'];
            if (!isset($merged[$k])) $merged[$k]=[$r['member_id'],$r['raid_id'],[],0];
            foreach ((json_decode($r['data'],true) ?: []) as $field=>$value) {
                if (!isset($merged[$k][2][$field]) || $merged[$k][2][$field]==='') $merged[$k][2][$field]=$value;
            }
            $merged[$k][3]=max($merged[$k][3],(int)$r['clear_semaine']);
        }
        $st=$pdo->prepare('INSERT INTO raid_progress VALUES(?,0,?,?,?) ON CONFLICT(member_id,character_id,raid_id) DO UPDATE SET data=excluded.data,clear_semaine=excluded.clear_semaine');
        foreach ($merged as [$member,$raid,$data,$clear]) $st->execute([$member,$raid,json_encode($data,JSON_THROW_ON_ERROR),$clear]);
        $pdo->exec('PRAGMA user_version = 14');
        $pdo->commit();
    }

    if ($version < 15) {
        $pdo->beginTransaction();
        $pdo->exec("ALTER TABLE raid_catalog ADD COLUMN image TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE raid_catalog ADD COLUMN position INTEGER NOT NULL DEFAULT 0");
        $pdo->exec("ALTER TABLE raid_catalog ADD COLUMN upcoming INTEGER NOT NULL DEFAULT 0");
        $pdo->exec("UPDATE raid_catalog SET position=id");
        $pdo->exec("UPDATE raid_catalog SET image='assets/Background/raid-ludra.jpg' WHERE id=1");
        $pdo->exec('PRAGMA user_version = 15');
        $pdo->commit();
    }
    if ($version < 16) {
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE room_members ADD COLUMN character_id INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE war_signups ADD COLUMN character_id INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('PRAGMA user_version = 16');
        $pdo->commit();
    }
    if ($version < 17) {
        $pdo->beginTransaction();
        $pdo->exec('CREATE TABLE IF NOT EXISTS raid_weekly_signups (member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE, character_id INTEGER NOT NULL, raid_id INTEGER NOT NULL REFERENCES raid_catalog(id) ON DELETE CASCADE, PRIMARY KEY(member_id,character_id,raid_id))');
        $pdo->exec('PRAGMA user_version = 17');
        $pdo->commit();
    }

    if ($version < 18) {
        $pdo->beginTransaction();
        $pdo->exec("CREATE TABLE checklist_tasks (id INTEGER PRIMARY KEY AUTOINCREMENT, frequency TEXT NOT NULL CHECK(frequency IN ('daily','weekly')), label TEXT NOT NULL, position INTEGER NOT NULL)");
        $pdo->exec("CREATE TABLE checklist_checks (member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE, character_id INTEGER NOT NULL, task_id INTEGER NOT NULL REFERENCES checklist_tasks(id) ON DELETE CASCADE, period INTEGER NOT NULL, PRIMARY KEY(member_id,character_id,task_id))");
        $pdo->exec('PRAGMA user_version = 18');
        $pdo->commit();
    }

    if ($version < 19) {
        $pdo->beginTransaction();
        $pdo->exec('CREATE TABLE raid_difficulty_clears (member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE, character_id INTEGER NOT NULL, raid_id INTEGER NOT NULL REFERENCES raid_catalog(id) ON DELETE CASCADE, difficulty_id TEXT NOT NULL, PRIMARY KEY(member_id,character_id,raid_id,difficulty_id))');
        $update=$pdo->prepare('UPDATE raid_catalog SET settings=? WHERE id=?');
        foreach($pdo->query('SELECT id,settings FROM raid_catalog')->fetchAll() as $raid) {
            $settings=json_decode($raid['settings'],true) ?: [];
            $settings['difficulty_ids']=array_map(fn($label)=>bin2hex(random_bytes(16)), $settings['difficulties']??[]);
            $update->execute([json_encode($settings,JSON_THROW_ON_ERROR),$raid['id']]);
        }
        $pdo->exec('PRAGMA user_version = 19');
        $pdo->commit();
    }
    if ($version < 20) {
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE rooms ADD COLUMN raid_id INTEGER');
        $pdo->exec('ALTER TABLE rooms ADD COLUMN difficulty_id TEXT');
        $pdo->exec('PRAGMA user_version = 20');
        $pdo->commit();
    }
    if ($version < 21) {
        $pdo->beginTransaction();
        $pdo->exec("CREATE TABLE room_troop_leaders (
            room_id INTEGER NOT NULL,
            troop INTEGER NOT NULL CHECK(troop IN (1,2)),
            member_id INTEGER NOT NULL,
            PRIMARY KEY(room_id,troop), UNIQUE(room_id,member_id),
            FOREIGN KEY(room_id,member_id) REFERENCES room_members(room_id,member_id) ON DELETE CASCADE
        )");
        $pdo->exec("CREATE TRIGGER room_troop_leader_move AFTER UPDATE OF slot, position ON room_members
            WHEN NEW.slot <> 'main' OR NEW.position IS NULL OR NEW.position / 5 <> OLD.position / 5
            BEGIN DELETE FROM room_troop_leaders WHERE room_id=NEW.room_id AND member_id=NEW.member_id; END");
        $pdo->exec('PRAGMA user_version = 21');
        $pdo->commit();
    }
    if ($version < 22) {
        $pdo->beginTransaction();
        try {
            $pdo->exec('DROP TRIGGER room_troop_leader_move');
            $pdo->exec('ALTER TABLE room_troop_leaders RENAME TO room_troop_leaders_old');
            $pdo->exec("CREATE TABLE room_troop_leaders (
                room_id INTEGER NOT NULL, troop INTEGER NOT NULL CHECK(troop > 0), member_id INTEGER NOT NULL,
                PRIMARY KEY(room_id,troop), UNIQUE(room_id,member_id),
                FOREIGN KEY(room_id,member_id) REFERENCES room_members(room_id,member_id) ON DELETE CASCADE
            )");
            $pdo->exec('INSERT INTO room_troop_leaders SELECT * FROM room_troop_leaders_old');
            $pdo->exec('DROP TABLE room_troop_leaders_old');
            $pdo->exec("CREATE TRIGGER room_troop_leader_move AFTER UPDATE OF slot, position ON room_members
                WHEN NEW.slot <> 'main' OR NEW.position IS NULL OR NEW.position / 5 <> OLD.position / 5
                BEGIN DELETE FROM room_troop_leaders WHERE room_id=NEW.room_id AND member_id=NEW.member_id; END");
            $pdo->exec('PRAGMA user_version = 22');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    if ($version < 23) {
        $pdo->beginTransaction();
        try {
            $pdo->exec("CREATE TABLE dungeon_catalog (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL COLLATE NOCASE UNIQUE,
                subtitle TEXT NOT NULL DEFAULT '', description TEXT NOT NULL DEFAULT '',
                enabled INTEGER NOT NULL DEFAULT 1 CHECK(enabled IN (0,1)),
                settings TEXT NOT NULL DEFAULT '{}', image TEXT NOT NULL DEFAULT '',
                position INTEGER NOT NULL DEFAULT 0,
                upcoming INTEGER NOT NULL DEFAULT 0 CHECK(upcoming IN (0,1))
            )");
            $pdo->exec('PRAGMA user_version = 23');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    if ($version < 24) {
        $pdo->beginTransaction();
        try {
            $pdo->exec("ALTER TABLE dungeon_catalog ADD COLUMN instance_id INTEGER REFERENCES options(id) ON DELETE RESTRICT");
            $pdo->exec("INSERT OR IGNORE INTO options(list,value,position,updated_at) VALUES ('instance','Expédition',0,0),('instance','Transcendance',1,0)");
            $pdo->exec("INSERT OR IGNORE INTO options(list,value,position,updated_at) SELECT DISTINCT 'instance',trim(subtitle),2,0 FROM dungeon_catalog WHERE trim(subtitle)<>''");
            $pdo->exec("UPDATE dungeon_catalog SET instance_id=(SELECT id FROM options WHERE list='instance' AND value=trim(dungeon_catalog.subtitle) COLLATE NOCASE)");
            $pdo->exec('PRAGMA user_version = 24');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    if ($version < 25) {
        $pdo->beginTransaction();
        try {
            $pdo->exec("ALTER TABLE raid_catalog ADD COLUMN instance_id INTEGER REFERENCES options(id) ON DELETE RESTRICT");
            $pdo->exec("INSERT OR IGNORE INTO options(list,value,position,updated_at) SELECT DISTINCT 'instance',trim(subtitle),2,0 FROM raid_catalog WHERE trim(subtitle)<>''");
            $pdo->exec("UPDATE raid_catalog SET instance_id=(SELECT id FROM options WHERE list='instance' AND value=trim(raid_catalog.subtitle) COLLATE NOCASE)");
            $pdo->exec('PRAGMA user_version = 25');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    if ($version < 26) {
        $pdo->beginTransaction();
        try {
            $pdo->exec("ALTER TABLE rooms ADD COLUMN dungeon_id INTEGER REFERENCES dungeon_catalog(id) ON DELETE SET NULL");
            $pdo->exec("ALTER TABLE rooms ADD COLUMN dungeon_name TEXT");
            $pdo->exec("ALTER TABLE rooms ADD COLUMN dungeon_instance TEXT");
            $pdo->exec("ALTER TABLE rooms ADD COLUMN dungeon_difficulty TEXT");
            $pdo->exec("ALTER TABLE rooms ADD COLUMN dungeon_difficulty_id TEXT");
            $pdo->exec('PRAGMA user_version = 26');
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    }

    if ($version < 27) {
        $pdo->beginTransaction();
        try {
            $pdo->exec('ALTER TABLE members ADD COLUMN last_seen_at INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('PRAGMA user_version = 27');
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    }

    if ($version < 28) {
        $pdo->beginTransaction();
        try {
            $pdo->exec('CREATE TABLE roadmap_state (id INTEGER PRIMARY KEY CHECK(id = 1), content TEXT NOT NULL, revision INTEGER NOT NULL DEFAULT 1)');
            $pdo->exec('PRAGMA user_version = 28');
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    }

    if ($version < 29) {
        $pdo->beginTransaction();
        try {
            $pdo->exec("ALTER TABLE members ADD COLUMN avatar_key TEXT NOT NULL DEFAULT ''");
            $pdo->exec('PRAGMA user_version = 29');
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    }

    if ($version < 30) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 30) {
                $pdo->exec("CREATE TABLE abyss_activities (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL UNIQUE COLLATE NOCASE,
                    description TEXT NOT NULL DEFAULT '',
                    active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
                    position INTEGER NOT NULL DEFAULT 0
                )");
                $st = $pdo->prepare('INSERT INTO abyss_activities (name, position) VALUES (?, ?)');
                foreach (['Farm abyssal', 'PvP de groupe', 'Boss des Abysses', 'Capture d’objectifs'] as $i => $name) {
                    $st->execute([$name, $i]);
                }
                $pdo->exec('PRAGMA user_version = 30');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    if ($version < 31) {
        $pdo->exec('PRAGMA foreign_keys = OFF');
        try {
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 31) {
                    $schema = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='rooms'")->fetchColumn();
                    $schema = str_replace("CHECK (kind IN ('raid','donjon'))", "CHECK (kind IN ('raid','donjon','abyss'))", $schema, $changed);
                    if ($changed !== 1) { throw new RuntimeException('Unexpected rooms schema'); }
                    $schema = preg_replace('/^CREATE TABLE rooms\s*\(/i', 'CREATE TABLE rooms_new (', $schema, 1, $renamed);
                    if ($renamed !== 1) { throw new RuntimeException('Unexpected rooms table name'); }
                    $objects = $pdo->query("SELECT sql FROM sqlite_master WHERE tbl_name='rooms' AND type IN ('index','trigger') AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
                    $pdo->exec($schema);
                    $pdo->exec('INSERT INTO rooms_new SELECT * FROM rooms');
                    $pdo->exec('DROP TABLE rooms');
                    $pdo->exec('ALTER TABLE rooms_new RENAME TO rooms');
                    foreach ($objects as $sql) { $pdo->exec($sql); }
                    $pdo->exec("CREATE TABLE room_abyss_activities (
                        room_id INTEGER NOT NULL REFERENCES rooms(id) ON DELETE CASCADE,
                        activity_id INTEGER REFERENCES abyss_activities(id) ON DELETE SET NULL,
                        activity_name TEXT NOT NULL,
                        PRIMARY KEY(room_id, activity_name)
                    )");
                    if ($pdo->query('PRAGMA foreign_key_check')->fetch()) { throw new RuntimeException('Foreign key check failed'); }
                    $pdo->exec('PRAGMA user_version = 31');
                }
                $pdo->exec('COMMIT');
            } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        } finally { $pdo->exec('PRAGMA foreign_keys = ON'); }
    }

    if ($version < 32) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 32) {
                $pdo->exec("CREATE TABLE personal_checklist_tasks (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
                    character_id INTEGER NOT NULL,
                    label TEXT NOT NULL CHECK(length(label) BETWEEN 1 AND 160),
                    frequency TEXT NOT NULL CHECK(frequency IN ('daily','weekly','none')),
                    done_period INTEGER
                )");
                $pdo->exec('CREATE INDEX personal_checklist_owner ON personal_checklist_tasks(member_id,character_id)');
                $pdo->exec("CREATE TRIGGER personal_checklist_character_delete AFTER DELETE ON member_characters BEGIN DELETE FROM personal_checklist_tasks WHERE member_id=OLD.member_id AND character_id=OLD.id; END");
                $pdo->exec("CREATE TRIGGER personal_checklist_main_remove AFTER UPDATE OF character_removed ON members WHEN NEW.character_removed=1 AND OLD.character_removed<>1 BEGIN DELETE FROM personal_checklist_tasks WHERE member_id=NEW.id AND character_id=0; END");
                $pdo->exec('PRAGMA user_version = 32');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    if ($version < 33) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 33) {
                $pdo->exec("ALTER TABLE war_signups ADD COLUMN arrival_time TEXT");
                $pdo->exec("ALTER TABLE wars ADD COLUMN arrival_options TEXT NOT NULL DEFAULT '20:00,20:30,20:45'");
                $pdo->exec('PRAGMA user_version = 33');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    if ($version < 34) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 34) {
                $pdo->exec('ALTER TABLE raid_difficulty_clears ADD COLUMN clear_count INTEGER NOT NULL DEFAULT 1 CHECK(clear_count >= 1)');
                $pdo->exec('PRAGMA user_version = 34');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    if ($version < 35) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 35) {
                // Conserve le responsable de la première troupe désignée dans chaque salle.
                $pdo->exec('DELETE FROM room_troop_leaders WHERE troop <> (SELECT MIN(l.troop) FROM room_troop_leaders l WHERE l.room_id=room_troop_leaders.room_id)');
                $pdo->exec('UPDATE room_troop_leaders SET troop=1');
                $pdo->exec('CREATE UNIQUE INDEX room_single_raid_leader ON room_troop_leaders(room_id)');
                $pdo->exec('DROP TRIGGER room_troop_leader_move');
                // Une position temporairement vide pendant un échange ne retire pas le RL.
                $pdo->exec("CREATE TRIGGER room_troop_leader_move AFTER UPDATE OF slot ON room_members
                    WHEN NEW.slot <> 'main'
                    BEGIN DELETE FROM room_troop_leaders WHERE room_id=NEW.room_id AND member_id=NEW.member_id; END");
                $pdo->exec('PRAGMA user_version = 35');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    if ($version < 37) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 36) {
                $pdo->exec(<<<'SQL'
CREATE TABLE rosters (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, leader_id INTEGER REFERENCES members(id) ON DELETE SET NULL, character_id INTEGER NOT NULL DEFAULT 0, troops INTEGER NOT NULL CHECK(troops BETWEEN 1 AND 8));
CREATE INDEX roster_leader_idx ON rosters(leader_id);
CREATE TABLE roster_slots (roster_id INTEGER NOT NULL REFERENCES rosters(id) ON DELETE CASCADE, position INTEGER NOT NULL CHECK(position BETWEEN 1 AND 40), role TEXT NOT NULL DEFAULT '', PRIMARY KEY(roster_id,position));
CREATE TABLE roster_members (roster_id INTEGER NOT NULL REFERENCES rosters(id) ON DELETE CASCADE, member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE, character_id INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(roster_id,member_id));
CREATE INDEX roster_member_idx ON roster_members(member_id,roster_id);
CREATE TABLE roster_audit (id INTEGER PRIMARY KEY, roster_id INTEGER NOT NULL, roster_name TEXT NOT NULL, actor_id INTEGER, action TEXT NOT NULL, created_at INTEGER NOT NULL);
SQL);
                $pdo->exec('PRAGMA user_version = 36');
            }
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 37) {
                $pdo->exec('ALTER TABLE roster_members ADD COLUMN position INTEGER');
                $pdo->exec('CREATE UNIQUE INDEX roster_member_position ON roster_members(roster_id,position)');
                $pdo->exec('PRAGMA user_version = 37');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    if ($version < 38) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 38) {
                // Conserve le nom du roster même après sa suppression.
                $pdo->exec(<<<'SQL'
CREATE TABLE roster_raids (
    room_id INTEGER PRIMARY KEY REFERENCES rooms(id) ON DELETE CASCADE,
    roster_id INTEGER REFERENCES rosters(id) ON DELETE SET NULL,
    roster_name TEXT NOT NULL,
    visibility TEXT NOT NULL DEFAULT 'private' CHECK(visibility IN ('private','recruitment'))
);
CREATE INDEX roster_raids_roster_idx ON roster_raids(roster_id);
SQL);
                $pdo->exec('PRAGMA user_version = 38');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    if ($version < 39) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 39) {
                // Les réponses sont propres au raid, indépendantes des déplacements et du roster permanent.
                $pdo->exec(<<<'SQL'
CREATE TABLE roster_raid_presence (
    room_id INTEGER NOT NULL REFERENCES roster_raids(room_id) ON DELETE CASCADE,
    member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
    status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','present','uncertain','absent')),
    responded_at INTEGER,
    PRIMARY KEY(room_id,member_id)
);
INSERT INTO roster_raid_presence (room_id,member_id)
SELECT rm.room_id,rm.member_id FROM room_members rm
JOIN roster_raids rr ON rr.room_id=rm.room_id
JOIN roster_members m ON m.roster_id=rr.roster_id AND m.member_id=rm.member_id;
SQL);
                $pdo->exec('PRAGMA user_version = 39');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    if ($version < 40) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 40) {
                // Conserve les paramètres, annonces et rappels déjà enregistrés.
                $pdo->exec("INSERT OR IGNORE INTO kv(key,value) SELECT 'bot_' || substr(key,6),value FROM kv WHERE substr(key,1,5)='siel_'");
                $pdo->exec("DELETE FROM kv WHERE substr(key,1,5)='siel_'");
                $pdo->exec("CREATE TABLE IF NOT EXISTS bot_log (id INTEGER PRIMARY KEY, at INTEGER, action TEXT, war_id INTEGER, result TEXT, actor TEXT)");
                if ($pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='siel_log'")->fetchColumn()) {
                    $pdo->exec("INSERT INTO bot_log(at,action,war_id,result,actor) SELECT at,action,war_id,result,actor FROM siel_log ORDER BY id");
                    $pdo->exec('DROP TABLE siel_log');
                }
                $pdo->exec("UPDATE roadmap_state SET content=replace(content,'siel_modules_initialized','bot_modules_initialized') WHERE instr(content,'siel_modules_initialized')>0");
                $pdo->exec('PRAGMA user_version = 40');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    if ($version < 41) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 41) {
                $pdo->exec(<<<'SQL'
                    CREATE TABLE discord_jobs (
                        id INTEGER PRIMARY KEY,
                        job_key TEXT NOT NULL UNIQUE,
                        module TEXT NOT NULL,
                        action TEXT NOT NULL,
                        target TEXT NOT NULL,
                        state TEXT NOT NULL DEFAULT 'pending'
                            CHECK (state IN ('pending','running','done','failed','uncertain')),
                        available_at INTEGER NOT NULL,
                        attempts INTEGER NOT NULL DEFAULT 0,
                        revision INTEGER NOT NULL DEFAULT 1,
                        coalesce INTEGER NOT NULL CHECK (coalesce IN (0,1)),
                        replay_safe INTEGER NOT NULL CHECK (replay_safe IN (0,1)),
                        lease_token TEXT,
                        lease_until INTEGER,
                        updated_at INTEGER NOT NULL
                    );
                    CREATE INDEX discord_jobs_ready ON discord_jobs(module,state,available_at,id);
                    CREATE INDEX discord_jobs_leases ON discord_jobs(module,state,lease_until);
                    SQL);
                $pdo->exec('PRAGMA user_version = 41');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    if ($version < 42) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 42) {
                $pdo->exec(<<<'SQL'
                    CREATE TABLE discord_interaction_replays (
                        interaction_id TEXT PRIMARY KEY NOT NULL,
                        expires_at INTEGER NOT NULL
                    );
                    CREATE INDEX discord_interaction_replay_expiry ON discord_interaction_replays(expires_at);
                    SQL);
                $pdo->exec('PRAGMA user_version = 42');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    if ($version < 43) {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 43) {
                $pdo->exec('ALTER TABLE discord_jobs ADD COLUMN enqueued_at INTEGER NOT NULL DEFAULT 0');
                $pdo->exec('ALTER TABLE discord_jobs ADD COLUMN last_result TEXT');
                $pdo->exec('UPDATE discord_jobs SET enqueued_at=MIN(available_at,updated_at) WHERE enqueued_at=0');
                $pdo->exec('CREATE INDEX discord_jobs_waiting ON discord_jobs(state,available_at,enqueued_at)');
                $pdo->exec('PRAGMA user_version = 43');
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

}

/** Remplit les listes avec les valeurs de l'Excel, plus toute valeur déjà utilisée en base. */
function seed_options(PDO $pdo): void
{
    $st = $pdo->prepare('INSERT OR IGNORE INTO options (list, value, position, icon, color, required, updated_at) VALUES (?,?,?,?,?,?,?)');
    foreach (DEFAULT_OPTIONS as $list => $values) {
        $pos = 0;
        foreach ($values as $v) {
            $st->execute([$list, $v, $pos++, $list === 'classe' ? (DEFAULT_CLASS_ICONS[$v] ?? FALLBACK_ICON) : null,
                $list === 'role' ? (DEFAULT_ROLE_COLORS[$v] ?? null) : null,
                ($list === 'role' && in_array($v, DEFAULT_REQUIRED_ROLES, true)) ? 1 : 0, time()]);
        }
        foreach (OPTION_LISTS[$list]['columns'] as [$table, $col]) {
            // Table créée par une migration plus récente : rien à reprendre pour l'instant
            if (!$pdo->query('SELECT 1 FROM sqlite_master WHERE type = \'table\' AND name = ' . $pdo->quote($table))->fetchColumn()) continue;
            foreach ($pdo->query("SELECT DISTINCT $col FROM $table WHERE $col IS NOT NULL AND $col <> ''")->fetchAll(PDO::FETCH_COLUMN) as $v) {
                $st->execute([$list, $v, $pos++, $list === 'classe' ? FALLBACK_ICON : null, null, 0, time()]);
            }
        }
    }
}

/** Import initial du recensement (fichier généré depuis l'Excel). */
function seed_members(PDO $pdo): void
{
    $path = cfg('seed_path');
    if (!$path || !is_file($path)) {
        return;
    }
    $rows = json_decode((string) file_get_contents($path), true) ?: [];
    $now = time();
    $st = $pdo->prepare('INSERT OR IGNORE INTO members
        (pseudo, classe, role, gs, cp, connaissance, meilleure_etape, objectif, jours, creneau, helper,
         inscription, clear_semaine, shot_caller, notes, verifie, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($rows as $r) {
        $st->execute([
            $r['pseudo'], $r['classe'] ?? 'Autre',
            $r['role'] ?? null, $r['gs'] ?? null, $r['cp'] ?? null, $r['connaissance'] ?? null,
            $r['meilleure_etape'] ?? null, $r['objectif'] ?? null, implode(',', $r['jours'] ?? []),
            $r['creneau'] ?? null, (int) ($r['helper'] ?? 0), $r['inscription'] ?? 'À confirmer',
            (int) ($r['clear_semaine'] ?? 0), (int) ($r['shot_caller'] ?? 0), $r['notes'] ?? null,
            (int) ($r['verifie'] ?? 0), $now, $now,
        ]);
    }
}

function db_is_busy(PDOException $e): bool
{
    // Les codes étendus SQLite conservent le code principal dans l'octet de poids faible.
    return in_array((int) ($e->errorInfo[1] ?? 0) & 255, [5, 6], true);
}

/** Transaction en écriture exclusive (évite qu'une salle dépasse sa capacité lors de joins simultanés). */
function tx(callable $fn): mixed
{
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $result = $fn($pdo);
        $pdo->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

/** Requête préparée avec typage des paramètres (les entiers restent des entiers pour SQLite). */
function q(string $sql, array $params = []): PDOStatement
{
    $perfTimer = function_exists("perf_profile_timer") ? perf_profile_timer() : null;
    try {
    $st = db()->prepare($sql);
    foreach (array_values($params) as $i => $v) {
        $type = match (true) {
            is_int($v)  => PDO::PARAM_INT,
            is_bool($v) => PDO::PARAM_BOOL,
            $v === null => PDO::PARAM_NULL,
            default     => PDO::PARAM_STR,
        };
        $st->bindValue($i + 1, $v, $type);
    }
    $st->execute();
    return $st;
    } finally { if ($perfTimer !== null) perf_profile_add("sql", $perfTimer); }
}

function member_by_id(int $id): ?array
{
    return q('SELECT * FROM members WHERE id = ?', [$id])->fetch() ?: null;
}

function member_by_pseudo(string $pseudo): ?array
{
    return q('SELECT * FROM members WHERE pseudo = ? COLLATE NOCASE', [$pseudo])->fetch() ?: null;
}

function member_days(array $m): array
{
    return array_values(array_filter(explode(',', (string) $m['jours'])));
}

function legion_stats(): array
{
    $s = q("SELECT COUNT(*) AS total,
                   SUM(clear_semaine) AS cleared,
                   SUM(inscription = 'Confirmé' AND clear_semaine = 0) AS ready
            FROM members")->fetch();
    $roles = [];
    foreach (opts('role') as $r) {
        $roles[$r] = ['total' => 0, 'ready' => 0];
    }
    foreach (q("SELECT role, COUNT(*) AS total, SUM(inscription = 'Confirmé' AND clear_semaine = 0) AS ready
                FROM members WHERE role IS NOT NULL GROUP BY role")->fetchAll() as $row) {
        $roles[$row['role']] = ['total' => (int) $row['total'], 'ready' => (int) $row['ready']];
    }
    return ['total' => (int) $s['total'], 'cleared' => (int) $s['cleared'], 'ready' => (int) $s['ready'], 'roles' => $roles];
}

/** Petites valeurs persistantes (horodatages des tâches automatiques). */
function kv_get(string $key, string $default = ''): string
{
    $v = q('SELECT value FROM kv WHERE key = ?', [$key])->fetchColumn();
    return $v === false ? $default : (string) $v;
}

function kv_set(string $key, string $value): void
{
    q('INSERT INTO kv (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
}
