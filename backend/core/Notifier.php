<?php
require_once __DIR__ . '/../validation/Validator.php';

// Création centralisée des notifications avec prévention des doublons récents
class Notifier {
    public static function envoyer(PDO $pdo, string $role, int $id, string $message, string $type = 'info'): void {
        $msg = Validator::couper(trim($message), 300);
        if ($msg === '' || $id <= 0) return;

        // Évite les doublons exacts non lus sur le même destinataire
        $dup = $pdo->prepare("SELECT 1 FROM notifications WHERE role_dest = ? AND id_dest = ? AND type = ? AND message = ? AND NOT lue LIMIT 1");
        $dup->execute([$role, $id, $type, $msg]);
        if ($dup->fetch()) return;

        $st = $pdo->prepare("INSERT INTO notifications (role_dest, id_dest, type, message) VALUES (?, ?, ?, ?)");
        $st->execute([$role, $id, $type, $msg]);
    }

    // Une notification pour chaque administrateur actif
    public static function auxAdmins(PDO $pdo, string $message, string $type = 'inscription'): void {
        $msg = Validator::couper(trim($message), 300);
        $admins = $pdo->query("SELECT id FROM personnel WHERE role = 'admin' AND actif = 1")->fetchAll();
        foreach ($admins as $a) {
            self::envoyer($pdo, 'admin', (int)$a['id'], $msg, $type);
        }
    }

    // Diffusion ciblée (tous, etudiants, enseignants ou classe précise)
    public static function diffuser(PDO $pdo, string $cible, string $message, string $type = 'annonce'): int {
        $total = 0;
        if ($cible === 'tous' || $cible === 'etudiants' || in_array($cible, Validator::CLASSES, true)) {
            $sql = in_array($cible, Validator::CLASSES, true)
                ? "SELECT id FROM etudiants WHERE classe = ?"
                : "SELECT id FROM etudiants";
            $st = $pdo->prepare($sql);
            $st->execute(in_array($cible, Validator::CLASSES, true) ? [$cible] : []);
            foreach ($st->fetchAll() as $e) {
                self::envoyer($pdo, 'etudiant', (int)$e['id'], $message, $type);
                $total++;
            }
        }
        if ($cible === 'tous' || $cible === 'enseignants') {
            $rows = $pdo->query("SELECT id FROM personnel WHERE role = 'enseignant' AND actif = 1")->fetchAll();
            foreach ($rows as $p) {
                self::envoyer($pdo, 'enseignant', (int)$p['id'], $message, $type);
                $total++;
            }
        }
        return $total;
    }
}
