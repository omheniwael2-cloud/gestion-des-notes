<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Audit.php';

// GET  /notifications            : mes notifications (filtre ?non_lues=1&limit=100) + nombre de non lues
// POST /notifications/annonce    : créer une annonce administrative ciblée (admin uniquement)
// PUT  /notifications/lues       : tout marquer comme lu
// PUT  /notifications/{id}/lue   : marquer une notification comme lue
class NotificationsController {
    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $pdo  = Database::getConnection();
        $role = $user['role'];
        $moi  = (int)$user['sub'];

        if ($method === 'GET' && !isset($parts[1])) {
            $limit = isset($_GET['limit']) && ctype_digit((string)$_GET['limit'])
                ? min(200, max(1, (int)$_GET['limit']))
                : 60;
            $filtreNonLues = !empty($_GET['non_lues']) && (string)$_GET['non_lues'] === '1';
            $condNonLues = $filtreNonLues ? " AND NOT lue" : "";
            $st = $pdo->prepare("SELECT id, type, message, lue, to_char(created_at, 'YYYY-MM-DD\"T\"HH24:MI:SS') AS created_at
                                 FROM notifications WHERE role_dest = ? AND id_dest = ?$condNonLues
                                 ORDER BY created_at DESC, id DESC LIMIT $limit");
            $st->execute([$role, $moi]);
            $liste = array_map(fn($n) => [
                "id" => (int)$n['id'], "type" => $n['type'], "message" => $n['message'],
                "lue" => (bool)$n['lue'], "date" => $n['created_at'],
            ], $st->fetchAll());
            $st = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE role_dest = ? AND id_dest = ? AND NOT lue");
            $st->execute([$role, $moi]);
            Response::json(["notifications" => $liste, "non_lues" => (int)$st->fetchColumn()], 200);
        }

        if ($method === 'POST' && ($parts[1] ?? '') === 'annonce') {
            if ($role !== 'admin') Response::json(["erreur" => "Réservé à l'administrateur"], 403);
            if ($err = Validator::required($body, ['message'])) Response::erreur($err, 400, 'message');
            $cible = trim((string)($body['cible'] ?? 'tous'));
            if (!in_array($cible, ['tous', 'etudiants', 'enseignants', '1SI', '2SI', '3SI'], true)) {
                Response::erreur("Cible d'annonce invalide", 400, 'cible');
            }
            $msg = Validator::couper(trim((string)$body['message']), 300);
            $destinataires = Notifier::diffuser($pdo, $cible, $msg, 'annonce');
            Audit::log($pdo, $user, 'ANNONCE_DIFFUSEE', 'notification', null, "Cible {$cible} ({$destinataires} destinataire(s)) : {$msg}");
            Response::json(["destinataires" => $destinataires, "message" => "Annonce envoyée à {$destinataires} destinataire(s)."], 201);
        }

        if ($method === 'PUT' && ($parts[1] ?? '') === 'lues') {
            $st = $pdo->prepare("UPDATE notifications SET lue = TRUE WHERE role_dest = ? AND id_dest = ?");
            $st->execute([$role, $moi]);
            Response::json(null, 204);
        }

        if ($method === 'PUT' && isset($parts[1]) && ctype_digit($parts[1]) && ($parts[2] ?? '') === 'lue') {
            $st = $pdo->prepare("UPDATE notifications SET lue = TRUE WHERE id = ? AND role_dest = ? AND id_dest = ?");
            $st->execute([(int)$parts[1], $role, $moi]);
            Response::json(null, 204);
        }

        Response::json(["erreur" => "Route introuvable"], 404);
    }
}
