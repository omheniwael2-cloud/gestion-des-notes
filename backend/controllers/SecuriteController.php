<?php
require_once __DIR__ . '/../core/Audit.php';

// Sécurité, traçabilité et sauvegarde/restauration de la base SQLite (réservé à l'administrateur)
class SecuriteController {
    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        if (($user['role'] ?? '') !== 'admin') {
            Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
        }
        $pdo = Database::getConnection();
        Schema::assurer($pdo);

        $action = $parts[1] ?? '';
        if ($method === 'GET' && $action === 'historique-notes') {
            self::historiqueNotes($pdo);
        }
        if ($method === 'GET' && $action === 'journal') {
            self::journalAudit($pdo);
        }
        if ($method === 'GET' && $action === 'sauvegardes') {
            self::listerSauvegardes();
        }
        if ($method === 'POST' && $action === 'sauvegardes') {
            self::creerSauvegarde($pdo, $user);
        }
        if ($method === 'POST' && $action === 'restaurer') {
            self::restaurerSauvegarde($pdo, $body, $user);
        }

        Response::json(["erreur" => "Route introuvable"], 404);
    }

    private static function historiqueNotes(PDO $pdo): void {
        $where = [];
        $params = [];
        if (!empty($_GET['id_etudiant']) && ctype_digit((string)$_GET['id_etudiant'])) {
            $where[] = "h.id_etudiant = ?";
            $params[] = (int)$_GET['id_etudiant'];
        }
        if (!empty($_GET['id_matiere']) && ctype_digit((string)$_GET['id_matiere'])) {
            $where[] = "h.id_matiere = ?";
            $params[] = (int)$_GET['id_matiere'];
        }

        $sql = "SELECT h.*, e.prenom || ' ' || e.nom AS etudiant_nom, e.classe, m.intitule AS matiere_nom
                FROM historique_notes h
                LEFT JOIN etudiants e ON e.id = h.id_etudiant
                LEFT JOIN matieres m ON m.id = h.id_matiere"
             . ($where ? " WHERE " . implode(" AND ", $where) : "")
             . " ORDER BY h.id DESC LIMIT 100";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        Response::json(array_map(fn($r) => [
            'id' => (int)$r['id'],
            'id_note' => $r['id_note'] !== null ? (int)$r['id_note'] : null,
            'id_etudiant' => (int)$r['id_etudiant'],
            'etudiant_nom' => $r['etudiant_nom'] ?: ('Étudiant #' . $r['id_etudiant']),
            'classe' => $r['classe'] ?: '',
            'id_matiere' => (int)$r['id_matiere'],
            'matiere' => $r['matiere_nom'] ?: ('Matière #' . $r['id_matiere']),
            'type_note' => $r['type_note'],
            'ancienne_valeur' => $r['ancienne_valeur'] !== null ? (float)$r['ancienne_valeur'] : null,
            'nouvelle_valeur' => $r['nouvelle_valeur'] !== null ? (float)$r['nouvelle_valeur'] : null,
            'action' => $r['action'],
            'auteur_role' => $r['auteur_role'],
            'auteur_nom' => $r['auteur_nom'],
            'created_at' => $r['created_at'],
        ], $st->fetchAll()), 200);
    }

    private static function journalAudit(PDO $pdo): void {
        $where = [];
        $params = [];
        if (!empty($_GET['action_filtre'])) {
            $where[] = "action = ?";
            $params[] = trim((string)$_GET['action_filtre']);
        }
        $sql = "SELECT * FROM journal_audit"
             . ($where ? " WHERE " . implode(" AND ", $where) : "")
             . " ORDER BY id DESC LIMIT 120";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        Response::json(array_map(fn($r) => [
            'id' => (int)$r['id'],
            'acteur_role' => $r['acteur_role'],
            'acteur_id' => (int)$r['acteur_id'],
            'acteur_nom' => $r['acteur_nom'],
            'action' => $r['action'],
            'cible_type' => $r['cible_type'],
            'cible_id' => $r['cible_id'] !== null ? (int)$r['cible_id'] : null,
            'details' => $r['details'],
            'ip' => $r['ip'],
            'created_at' => $r['created_at'],
        ], $st->fetchAll()), 200);
    }

    private static function cheminsSqlite(): array {
        $base = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'database';
        $sqlite = Env::get('DB_SQLITE', 'database/gestion_notes.sqlite');
        $absolu = preg_match('/^[A-Za-z]:[\\\\\/]/', $sqlite) || strpos($sqlite, '/') === 0 || strpos($sqlite, '\\') === 0;
        $fichier = $absolu ? $sqlite : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $sqlite));
        $backupDir = Env::get('DB_BACKUP_DIR');
        if ($backupDir !== '') {
            $backupAbsolu = preg_match('/^[A-Za-z]:[\\\\\/]/', $backupDir) || strpos($backupDir, '/') === 0 || strpos($backupDir, '\\') === 0;
            $dossier = $backupAbsolu ? $backupDir : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $backupDir));
        } else {
            $dossier = $base . DIRECTORY_SEPARATOR . 'backups';
        }
        return [$fichier, $dossier];
    }

    private static function listerSauvegardes(): void {
        if (strtolower(Env::get('DB_DRIVER', 'pgsql')) !== 'sqlite') {
            Response::json(['driver' => 'pgsql', 'supporte' => false, 'fichiers' => []], 200);
        }
        [, $dossier] = self::cheminsSqlite();
        if (!is_dir($dossier)) {
            Response::json(['driver' => 'sqlite', 'supporte' => true, 'fichiers' => []], 200);
        }
        $fichiers = [];
        foreach (glob($dossier . DIRECTORY_SEPARATOR . '*.sqlite') ?: [] as $chemin) {
            $fichiers[] = [
                'nom' => basename($chemin),
                'taille' => (int)filesize($chemin),
                'date' => date('Y-m-d H:i:s', filemtime($chemin) ?: time()),
            ];
        }
        usort($fichiers, fn($a, $b) => strcmp($b['date'], $a['date']));
        Response::json(['driver' => 'sqlite', 'supporte' => true, 'fichiers' => $fichiers], 200);
    }

    private static function creerSauvegarde(PDO $pdo, array $user): void {
        if (strtolower(Env::get('DB_DRIVER', 'pgsql')) !== 'sqlite') {
            Response::erreur("La sauvegarde directe est configurée pour SQLite", 400);
        }
        [, $dossier] = self::cheminsSqlite();
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            Response::erreur("Impossible de créer le dossier des sauvegardes", 500);
        }
        $nom = 'gestion_notes_' . date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 6) . '.sqlite';
        $dest = $dossier . DIRECTORY_SEPARATOR . $nom;
        $pdo->exec('VACUUM INTO ' . $pdo->quote($dest));
        if (!is_file($dest) || (int)filesize($dest) <= 0) {
            Response::erreur("Échec de la création du fichier de sauvegarde", 500);
        }
        Audit::log($pdo, $user, 'SAUVEGARDE_CREEE', 'backup', null, $nom);
        Response::json([
            'nom' => $nom,
            'taille' => (int)filesize($dest),
            'date' => date('Y-m-d H:i:s'),
        ], 201);
    }

    private static function validerFichierSauvegarde(string $source): void {
        $testPdo = null;
        try {
            $testPdo = new PDO('sqlite:' . $source, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $check = $testPdo->query('PRAGMA integrity_check')->fetchColumn();
            if (strtolower((string)$check) !== 'ok') {
                Response::erreur("Sauvegarde corrompue (échec de vérification d'intégrité)", 400, 'nom');
            }
            $tablesPresentes = $testPdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
            foreach (['etudiants', 'matieres', 'personnel', 'notes'] as $tableRequise) {
                if (!in_array($tableRequise, $tablesPresentes, true)) {
                    Response::erreur("Sauvegarde invalide : table requise manquante ({$tableRequise})", 400, 'nom');
                }
            }
            $nbAdmins = (int)$testPdo->query("SELECT COUNT(*) FROM personnel WHERE role = 'admin' AND actif = 1")->fetchColumn();
            if ($nbAdmins < 1) {
                Response::erreur("Sauvegarde invalide : aucun compte administrateur actif", 400, 'nom');
            }
        } catch (ReponseTerminee $e) {
            throw $e;
        } catch (Throwable $e) {
            error_log('Validation sauvegarde échouée : ' . $e->getMessage());
            Response::erreur("Fichier de sauvegarde invalide ou corrompu", 400, 'nom');
        } finally {
            $testPdo = null;
            gc_collect_cycles();
        }
    }

    private static function restaurerSauvegarde(?PDO &$pdo, array $b, array $user): void {
        if (strtolower(Env::get('DB_DRIVER', 'pgsql')) !== 'sqlite') {
            Response::erreur("La restauration directe est configurée pour SQLite", 400);
        }
        $nomBrut = trim((string)($b['nom'] ?? ''));
        if ($nomBrut === '' || $nomBrut !== basename($nomBrut) || strpos($nomBrut, '..') !== false || !preg_match('/^[A-Za-z0-9._-]+\.sqlite$/', $nomBrut)) {
            Response::erreur("Nom de sauvegarde invalide", 400, 'nom');
        }
        $nom = $nomBrut;
        [$fichierLive, $dossier] = self::cheminsSqlite();
        $source = $dossier . DIRECTORY_SEPARATOR . $nom;
        if (!is_file($source) || !is_readable($source) || (int)filesize($source) <= 0) {
            Response::erreur("Fichier de sauvegarde introuvable ou vide", 404, 'nom');
        }
        $realDossier = realpath($dossier);
        $realSource = realpath($source);
        if ($realDossier === false || $realSource === false || strpos($realSource, $realDossier . DIRECTORY_SEPARATOR) !== 0) {
            Response::erreur("Chemin de sauvegarde invalide", 400, 'nom');
        }

        // Validation stricte du fichier avant toute modification de la base actuelle
        self::validerFichierSauvegarde($source);

        // Sauvegarde de sécurité automatique avant restauration
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            Response::erreur("Impossible de créer le dossier des sauvegardes", 500);
        }
        $preBackup = 'gestion_notes_prerestore_' . date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 6) . '.sqlite';
        $preBackupDest = $dossier . DIRECTORY_SEPARATOR . $preBackup;
        try {
            $pdo->exec('VACUUM INTO ' . $pdo->quote($preBackupDest));
            if (!is_file($preBackupDest) || (int)filesize($preBackupDest) <= 0) {
                Response::erreur("Échec de la sauvegarde préalable avant restauration", 500);
            }
        } catch (ReponseTerminee $e) {
            throw $e;
        } catch (Throwable $e) {
            error_log('Sauvegarde préalable échouée : ' . $e->getMessage());
            Response::erreur("Impossible de créer la sauvegarde préalable de sécurité", 500);
        }

        // Copie de travail intermédiaire puis libération complète de la connexion PDO courante
        $tmpStage = $fichierLive . '.restore_' . substr(md5(uniqid('', true)), 0, 8) . '.tmp';
        if (!@copy($source, $tmpStage)) {
            Response::erreur("Impossible de préparer le fichier de restauration", 500);
        }

        $pdo = null;
        gc_collect_cycles();

        foreach (['-wal', '-shm', '-journal'] as $suffixe) {
            $annexe = $fichierLive . $suffixe;
            if (is_file($annexe)) @unlink($annexe);
        }

        $remplace = @copy($tmpStage, $fichierLive);
        @unlink($tmpStage);
        if (!$remplace) {
            Response::erreur("Impossible de restaurer la base SQLite (fichier verrouillé)", 500);
        }

        // Reconnexion propre, migration forcée sur la base restaurée et vérification du résultat
        $nouveauPdo = null;
        try {
            $nouveauPdo = Database::getConnection();
            Schema::assurer($nouveauPdo, true);

            $checkPost = $nouveauPdo->query('PRAGMA integrity_check')->fetchColumn();
            if (strtolower((string)$checkPost) !== 'ok') {
                throw new RuntimeException("Intégrité post-restauration invalide");
            }
            $nouveauPdo->query("SELECT COUNT(*) FROM journal_audit")->fetchColumn();
            $nouveauPdo->query("SELECT COUNT(*) FROM personnel")->fetchColumn();
        } catch (Throwable $e) {
            error_log("Échec post-restauration ({$nom}), retour arrière : " . $e->getMessage());
            $nouveauPdo = null;
            gc_collect_cycles();
            if (is_file($preBackupDest)) {
                @copy($preBackupDest, $fichierLive);
            }
            Response::erreur("Échec de vérification après restauration ; la base précédente a été rétablie ({$preBackup})", 500);
        }

        // Préserve la session de l'administrateur courant si son compte existe dans la base restaurée
        $nouveauToken = null;
        $idAdmin = (int)($user['sub'] ?? 0);
        $verActuelle = (int)($user['ver'] ?? 0);
        $stAdmin = $nouveauPdo->prepare("SELECT id, actif, jeton_version FROM personnel WHERE id = ? AND role = 'admin'");
        $stAdmin->execute([$idAdmin]);
        $adminRestaure = $stAdmin->fetch();
        if ($adminRestaure && (int)$adminRestaure['actif'] === 1) {
            $verRestaure = (int)$adminRestaure['jeton_version'];
            if ($verRestaure < $verActuelle) {
                $nouveauPdo->prepare("UPDATE personnel SET jeton_version = ? WHERE id = ? AND role = 'admin'")
                    ->execute([$verActuelle, $idAdmin]);
                $verEffectif = $verActuelle;
            } else {
                $verEffectif = $verRestaure;
            }
            $nouveauToken = Auth::creerToken([
                'sub' => $idAdmin,
                'role' => 'admin',
                'ver' => $verEffectif,
            ]);
        }

        $auditOk = Audit::log(
            $nouveauPdo,
            $user,
            'SAUVEGARDE_RESTAUREE',
            'backup',
            null,
            "Restauration depuis {$nom} (copie sécurité : {$preBackup})"
        );

        $reponse = [
            'message' => "Base restaurée depuis {$nom}. Sauvegarde de sécurité créée : {$preBackup}.",
            'pre_backup' => $preBackup,
            'audit_enregistre' => $auditOk,
        ];
        if ($nouveauToken !== null) {
            $reponse['token'] = $nouveauToken;
        }
        if (!$auditOk) {
            $reponse['avertissement'] = "Base restaurée, mais l'écriture dans journal_audit a échoué (trace conservée dans le journal de secours).";
        }
        Response::json($reponse, 200);
    }
}
