<?php
class Validator {
    const CLASSES = ['1SI', '2SI', '3SI'];
    const TYPES_NOTE = ['DS', 'examen', 'TP'];
    const SEMESTRES = ['1SI' => [1, 2], '2SI' => [3, 4], '3SI' => [5, 6]];

    // Dernier champ en erreur (renvoyé à l'interface pour l'afficher en rouge)
    private static string $champ = '';
    public static function champ(): string { return self::$champ; }

    public static function required(array $data, array $fields): ?string {
        foreach ($fields as $f) {
            if (!isset($data[$f]) || (is_scalar($data[$f]) && trim((string)$data[$f]) === '')) {
                self::$champ = $f;
                return "Ce champ est obligatoire";
            }
            if (!is_scalar($data[$f])) {
                self::$champ = $f;
                return "Valeur invalide (texte ou nombre attendu)";
            }
        }
        return null;
    }
    public static function email(string $email): bool {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    public static function classe($c): bool {
        return is_string($c) && in_array($c, self::CLASSES, true);
    }
    public static function noteValide($v): bool {
        return is_numeric($v) && $v >= 0 && $v <= 20;
    }
    public static function typeNote($t): bool {
        return is_string($t) && in_array($t, self::TYPES_NOTE, true);
    }
    public static function coefficient($c): bool {
        return is_numeric($c) && $c > 0;
    }
    // CIN tunisien : 8 chiffres
    public static function cin($c): bool {
        return is_scalar($c) && preg_match('/^[0-9]{8}$/', (string)$c) === 1;
    }
    // Mot de passe : 8 caractères minimum (72 octets max pour bcrypt)
    public static function motDePasse($p): bool {
        return is_string($p) && strlen($p) >= 8 && strlen($p) <= 72;
    }
    public static function semestre($s): bool {
        return ctype_digit((string)$s) && (int)$s >= 1 && (int)$s <= 6;
    }
    // 1SI -> S1/S2, 2SI -> S3/S4, 3SI -> S5/S6
    public static function niveauSemestre(string $niveau, int $semestre): bool {
        return isset(self::SEMESTRES[$niveau]) && in_array($semestre, self::SEMESTRES[$niveau], true);
    }

    // Longueur en caractères (sans dépendre de l'extension mbstring)
    public static function longueur(string $t): int {
        return preg_match_all('/./us', trim($t)) ?: 0;
    }
    public static function couper(string $t, int $max): string {
        return preg_match('/^.{0,' . $max . '}/us', $t, $m) ? $m[0] : $t;
    }

    // Contrôle commun nom / prénom / email / CIN : renvoie [champ, message] ou null
    public static function erreurIdentite(array $b): ?array {
        foreach (['nom', 'prenom', 'email', 'cin'] as $f) {
            if ($err = self::required($b, [$f])) return [$f, $err];
        }
        if (self::longueur((string)$b['nom']) > 100)    return ['nom', 'Le nom ne doit pas dépasser 100 caractères'];
        if (self::longueur((string)$b['prenom']) > 100) return ['prenom', 'Le prénom ne doit pas dépasser 100 caractères'];
        if (!self::email(trim((string)$b['email'])))     return ['email', "Format d'email invalide"];
        if (!self::cin($b['cin']))                       return ['cin', 'Le CIN doit contenir exactement 8 chiffres'];
        return null;
    }
}
