<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/Schema.php';

// Traçabilité des modifications de notes et des actions administratives / pédagogiques
class Audit {
    public static function nomActeur(PDO $pdo, array $user): string {
        $role = (string)($user['role'] ?? 'system');
        $id = (int)($user['sub'] ?? 0);
        if ($id <= 0) return 'Système';
        $table = $role === 'etudiant' ? 'etudiants' : 'personnel';
        try {
            $st = $pdo->prepare("SELECT prenom, nom FROM $table WHERE id = ?");
            $st->execute([$id]);
            $r = $st->fetch();
            return $r ? trim($r['prenom'] . ' ' . $r['nom']) : ($role . '#' . $id);
        } catch (Throwable $e) {
            return $role . '#' . $id;
        }
    }

    public static function noteHistorique(
        PDO $pdo,
        array $user,
        ?int $idNote,
        int $idEtudiant,
        int $idMatiere,
        string $typeNote,
        ?float $ancienneValeur,
        ?float $nouvelleValeur,
        string $action
    ): void {
        Schema::assurer($pdo);
        $nom = self::nomActeur($pdo, $user);
        $st = $pdo->prepare(
            "INSERT INTO historique_notes (id_note, id_etudiant, id_matiere, type_note, ancienne_valeur, nouvelle_valeur, action, auteur_role, auteur_id, auteur_nom)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $st->execute([
            $idNote,
            $idEtudiant,
            $idMatiere,
            $typeNote,
            $ancienneValeur,
            $nouvelleValeur,
            $action,
            (string)($user['role'] ?? 'system'),
            (int)($user['sub'] ?? 0),
            $nom,
        ]);
    }

    public static function log(
        PDO $pdo,
        array $user,
        string $action,
        ?string $cibleType = null,
        ?int $cibleId = null,
        ?string $details = null
    ): bool {
        $role = (string)($user['role'] ?? 'system');
        $acteurId = (int)($user['sub'] ?? 0);
        $nom = self::nomActeur($pdo, $user);
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $detailsCoupes = $details !== null ? Validator::couper($details, 500) : null;
        $ipCoupe = $ip !== '' ? Validator::couper($ip, 64) : null;

        try {
            Schema::assurer($pdo);
            self::insererLog($pdo, $role, $acteurId, $nom, $action, $cibleType, $cibleId, $detailsCoupes, $ipCoupe);
            return true;
        } catch (PDOException $e) {
            // Si la table manque suite à un changement de connexion ou une base restaurée, tente une migration forcée unique
            try {
                Schema::assurer($pdo, true);
                self::insererLog($pdo, $role, $acteurId, $nom, $action, $cibleType, $cibleId, $detailsCoupes, $ipCoupe);
                return true;
            } catch (Throwable $retryError) {
                self::ecrireFallback($role, $acteurId, $nom, $action, $cibleType, $cibleId, $detailsCoupes, $ipCoupe, $retryError);
                return false;
            }
        } catch (Throwable $e) {
            self::ecrireFallback($role, $acteurId, $nom, $action, $cibleType, $cibleId, $detailsCoupes, $ipCoupe, $e);
            return false;
        }
    }

    private static function insererLog(
        PDO $pdo,
        string $role,
        int $acteurId,
        string $nom,
        string $action,
        ?string $cibleType,
        ?int $cibleId,
        ?string $details,
        ?string $ip
    ): void {
        $st = $pdo->prepare(
            "INSERT INTO journal_audit (acteur_role, acteur_id, acteur_nom, action, cible_type, cible_id, details, ip)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $st->execute([$role, $acteurId, $nom, $action, $cibleType, $cibleId, $details, $ip]);
    }

    private static function ecrireFallback(
        string $role,
        int $acteurId,
        string $nom,
        string $action,
        ?string $cibleType,
        ?int $cibleId,
        ?string $details,
        ?string $ip,
        Throwable $erreur
    ): void {
        $entree = json_encode([
            'timestamp' => date('c'),
            'acteur_role' => $role,
            'acteur_id' => $acteurId,
            'acteur_nom' => $nom,
            'action' => $action,
            'cible_type' => $cibleType,
            'cible_id' => $cibleId,
            'details' => $details,
            'ip' => $ip,
            'erreur' => $erreur->getMessage(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        error_log('[AUDIT_FALLBACK] ' . $entree);
        $chemin = class_exists('Env') ? Env::get('AUDIT_FALLBACK_LOG') : '';
        if ($chemin === '') {
            $chemin = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'audit_fallback.log';
        }
        $dir = dirname($chemin);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        @file_put_contents($chemin, $entree . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
