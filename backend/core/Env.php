<?php
class Env {
    public static function load(string $path): void {
        if (!is_file($path)) {
            http_response_code(500);
            header("Content-Type: application/json; charset=UTF-8");
            echo json_encode(["erreur" => "Fichier .env introuvable (copier .env.example en .env)"]);
            exit;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            [$k, $v] = explode('=', $line, 2);
            $_ENV[trim($k)] = trim($v, " \t\"'");
        }
    }
    public static function get(string $key, string $default = ''): string {
        $sys = getenv($key);
        if ($sys !== false && $sys !== '') return (string)$sys;
        return $_ENV[$key] ?? $default;
    }
}
