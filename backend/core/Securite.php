<?php
class Securite {
    public static function ip(): string {
        return (string)($_SERVER['REMOTE_ADDR'] ?? 'local');
    }

    public static function verifierConnexion(PDO $pdo, string $email): void {
        $email = strtolower(trim($email));
        $st = $pdo->prepare("SELECT echecs, bloque_jusqu_a FROM tentatives_connexion WHERE email = ? AND ip = ?");
        $st->execute([$email, self::ip()]);
        $t = $st->fetch();
        if ($t && $t['bloque_jusqu_a'] && strtotime((string)$t['bloque_jusqu_a']) > time()) {
            Response::json(["erreur" => "Trop de tentatives échouées. Réessayez dans quelques minutes."], 429);
        }
    }

    public static function echecConnexion(PDO $pdo, string $email): void {
        $email = strtolower(trim($email));
        $ip = self::ip();
        $st = $pdo->prepare("SELECT echecs FROM tentatives_connexion WHERE email = ? AND ip = ?");
        $st->execute([$email, $ip]);
        $echecs = (int)($st->fetchColumn() ?: 0) + 1;
        $bloque = $echecs >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
        $st = $pdo->prepare("INSERT INTO tentatives_connexion (email, ip, echecs, bloque_jusqu_a, updated_at)
                             VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
                             ON CONFLICT (email, ip) DO UPDATE SET echecs = excluded.echecs,
                                 bloque_jusqu_a = excluded.bloque_jusqu_a, updated_at = CURRENT_TIMESTAMP");
        $st->execute([$email, $ip, $echecs, $bloque]);
    }

    public static function succesConnexion(PDO $pdo, string $email): void {
        $st = $pdo->prepare("DELETE FROM tentatives_connexion WHERE email = ? AND ip = ?");
        $st->execute([strtolower(trim($email)), self::ip()]);
    }

    public static function genererCode(PDO $pdo, string $role, int $id): string {
        $pdo->prepare("DELETE FROM reset_codes WHERE role_dest = ? AND id_dest = ?")
            ->execute([$role, $id]);
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $st = $pdo->prepare("INSERT INTO reset_codes (role_dest, id_dest, code_hash, expire_le)
                             VALUES (?, ?, ?, ?)");
        $st->execute([$role, $id, password_hash($code, PASSWORD_BCRYPT), date('Y-m-d H:i:s', time() + 600)]);
        return $code;
    }

    public static function verifierCode(PDO $pdo, string $role, int $id, string $code): bool {
        $st = $pdo->prepare("SELECT id, code_hash, expire_le, tentatives FROM reset_codes
                             WHERE role_dest = ? AND id_dest = ? AND utilise_le IS NULL
                             ORDER BY id DESC LIMIT 1");
        $st->execute([$role, $id]);
        $r = $st->fetch();
        if (!$r || (int)$r['tentatives'] >= 5 || strtotime((string)$r['expire_le']) < time()
            || !password_verify($code, (string)$r['code_hash'])) {
            if ($r) {
                $pdo->prepare("UPDATE reset_codes SET tentatives = tentatives + 1 WHERE id = ?")
                    ->execute([(int)$r['id']]);
            }
            return false;
        }
        $pdo->prepare("DELETE FROM reset_codes WHERE role_dest = ? AND id_dest = ?")
            ->execute([$role, $id]);
        return true;
    }
}
