<?php
class Database {
    public static function getConnection(): PDO {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
        try {
            if (strtolower(Env::get('DB_DRIVER', 'pgsql')) === 'sqlite') {
                $chemin = Env::get('DB_SQLITE', 'database/gestion_notes.sqlite');
                $absolu = preg_match('/^[A-Za-z]:[\\\\\/]/', $chemin) || strpos($chemin, '/') === 0 || strpos($chemin, '\\') === 0;
                if (!$absolu) {
                    $chemin = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $chemin);
                }
                $pdo = new PDO('sqlite:' . $chemin, null, null, $options);
                $pdo->exec('PRAGMA foreign_keys = ON');
                $pdo->exec('PRAGMA busy_timeout = 5000');
                $pdo->sqliteCreateFunction('to_char', static function ($valeur, $format) {
                    if ($valeur === null || $valeur === '') return null;
                    $ts = is_numeric($valeur) ? (int)$valeur : strtotime((string)$valeur);
                    return $ts === false ? null : date('Y-m-d\TH:i:s', $ts);
                }, 2);
                return $pdo;
            }
            $host = Env::get('DB_HOST', 'localhost');
            $port = Env::get('DB_PORT', '5432');
            $name = Env::get('DB_NAME');
            $user = Env::get('DB_USER');
            $pass = Env::get('DB_PASS');
            return new PDO("pgsql:host=$host;port=$port;dbname=$name", $user, $pass, $options);
        } catch (PDOException $e) {
            Response::json(["erreur" => "Connexion à la base impossible"], 500);
        }
    }

    public static function estViolationUnicite(PDOException $e): bool {
        if ((string)$e->getCode() === '23505') return true;
        return (string)$e->getCode() === '23000' && stripos($e->getMessage(), 'UNIQUE constraint failed') !== false;
    }
}
