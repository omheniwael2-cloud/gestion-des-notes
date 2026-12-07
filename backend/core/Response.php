<?php
require_once __DIR__ . '/ReponseTerminee.php';

class Response {
    // En développement, on autorise l'origine réellement utilisée par le navigateur
    // (localhost, 127.0.0.1, [::1] ou IP du réseau local) pour éviter les blocages CORS.
    private static function origineAutorisee(): string {
        $origine = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origine !== '') return $origine;
        return Env::get('FRONTEND_URL', 'http://localhost:3000');
    }

    public static function cors(): void {
        header("Access-Control-Allow-Origin: " . self::origineAutorisee());
        header("Vary: Origin");
        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
        header("Access-Control-Allow-Headers: Content-Type, Authorization");
        header("Content-Type: application/json; charset=UTF-8");
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
    }

    public static function corsSoap(): void {
        header("Access-Control-Allow-Origin: " . self::origineAutorisee());
        header("Vary: Origin");
        header("Access-Control-Allow-Methods: POST, OPTIONS");
        header("Access-Control-Allow-Headers: Content-Type, SOAPAction, Authorization");
        header("Content-Type: text/xml; charset=UTF-8");
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
    }

    public static function json($data, int $code = 200): void {
        throw new ReponseTerminee($data, $code);
    }

    public static function envoyerJson($data, int $code = 200): void {
        http_response_code($code);
        if ($code !== 204) echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function envoyerErreurServeur(Throwable $e): void {
        error_log((string)$e);
        $msg = "Erreur serveur (détails dans la console du serveur PHP)";
        if ($e instanceof PDOException && in_array((string)$e->getCode(), ['42703', '42P01', 'HY000', '23000'], true)) {
            $msg = "Base de données non à jour : relancez le script database/database_v4.sql";
        }
        self::envoyerJson(["erreur" => $msg], 500);
    }

    // Erreur de validation : "champ" indique à l'interface quelle case afficher en rouge
    public static function erreur(string $message, int $code = 400, ?string $champ = null): void {
        $d = ["erreur" => $message];
        if ($champ !== null && $champ !== '') $d["champ"] = $champ;
        self::json($d, $code);
    }
}
