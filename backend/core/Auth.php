<?php
require_once __DIR__ . '/../config/Database.php';

// Jeton signé HS256 (format JWT) + contrôle d'accès par rôle
class Auth {
    private static function secret(): string {
        $s = Env::get('JWT_SECRET');
        if (strlen($s) < 16) {
            Response::json(["erreur" => "JWT_SECRET manquant ou trop court dans le fichier .env"], 500);
        }
        return $s;
    }
    private static function b64(string $d): string { return rtrim(strtr(base64_encode($d), '+/', '-_'), '='); }
    private static function unb64(string $d): string { return (string)base64_decode(strtr($d, '-_', '+/')); }

    public static function creerToken(array $payload, int $duree = 28800): string {
        $h = self::b64(json_encode(["alg" => "HS256", "typ" => "JWT"]));
        $payload['exp'] = time() + $duree;
        $b = self::b64(json_encode($payload));
        $s = self::b64(hash_hmac('sha256', "$h.$b", self::secret(), true));
        return "$h.$b.$s";
    }

    public static function lireToken(string $token): ?array {
        $p = explode('.', $token);
        if (count($p) !== 3) return null;
        $attendu = self::b64(hash_hmac('sha256', "$p[0].$p[1]", self::secret(), true));
        if (!hash_equals($attendu, $p[2])) return null;
        $data = json_decode(self::unb64($p[1]), true);
        if (!is_array($data) || ($data['exp'] ?? 0) < time() || !isset($data['sub'], $data['role'])) return null;
        return $data;
    }

    // Utilisateur connecté (payload du jeton) ou 401
    public static function utilisateur(): array {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($h === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) { if (strtolower($k) === 'authorization') $h = $v; }
        }
        if (!preg_match('/^Bearer\s+(.+)$/i', $h, $m)) {
            Response::json(["erreur" => "Authentification requise"], 401);
        }
        $data = self::lireToken(trim($m[1]));
        if (!$data) {
            Response::json(["erreur" => "Session expirée ou invalide, veuillez vous reconnecter"], 401);
        }
        return self::verifierCompte($data);
    }

    private static function verifierCompte(array $data): array {
        $role = (string)$data['role'];
        $table = $role === 'etudiant' ? 'etudiants' : 'personnel';
        $sql = "SELECT jeton_version FROM $table WHERE id = ?" . ($role === 'etudiant' ? '' : ' AND role = ?');
        $st = Database::getConnection()->prepare($sql);
        $st->execute($role === 'etudiant' ? [(int)$data['sub']] : [(int)$data['sub'], $role]);
        $compte = $st->fetch();
        if (!$compte || (int)($data['ver'] ?? 0) !== (int)$compte['jeton_version']) {
            Response::json(["erreur" => "Session révoquée, veuillez vous reconnecter"], 401);
        }
        return $data;
    }

    public static function exiger(array $roles): array {
        $u = self::utilisateur();
        if (!in_array($u['role'], $roles, true)) {
            Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
        }
        return $u;
    }
}
