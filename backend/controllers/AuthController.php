<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Securite.php';
require_once __DIR__ . '/../core/Mailer.php';

// POST /auth/login | POST /auth/register | POST /auth/mot-de-passe-oublie
// GET  /auth/me    | GET  /auth/matieres (liste publique pour l'inscription d'un enseignant)
class AuthController {
    const ROLES = ['etudiant', 'enseignant', 'admin'];

    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $action = $parts[1] ?? '';
        if ($action === 'login' && $method === 'POST') self::login($body);
        if ($action === 'register' && $method === 'POST') self::inscription($body);
        if ($action === 'mot-de-passe-oublie' && $method === 'POST') self::motDePasseOublie($body);
        if ($action === 'reinitialiser-mot-de-passe' && $method === 'POST') self::reinitialiserMotDePasse($body);
        if ($action === 'profil' && $method === 'PUT') self::modifierProfil($body, $user);
        if ($action === 'matieres' && $method === 'GET') self::matieres();
        if ($action === 'me' && $method === 'GET') self::me();
        Response::json(["erreur" => "Route introuvable"], 404);
    }

    public static function charger(PDO $pdo, string $role, int $id): ?array {
        if ($role === 'etudiant') {
            $st = $pdo->prepare("SELECT id, nom, prenom, classe, email, cin FROM etudiants WHERE id = ?");
            $st->execute([$id]);
        } else {
            $st = $pdo->prepare("SELECT id, nom, prenom, email, cin FROM personnel WHERE id = ? AND role = ?");
            $st->execute([$id, $role]);
        }
        $u = $st->fetch();
        if (!$u) return null;
        $u['id'] = (int)$u['id'];
        $u['role'] = $role;
        if ($role === 'enseignant') {
            $u['matiere'] = Enseignant::matiere($pdo, $id);
            $u['matieres'] = Enseignant::matieres($pdo, $id);
        }
        return $u;
    }

    private static function table(string $role): string {
        return $role === 'etudiant' ? 'etudiants' : 'personnel';
    }

    private static function matieres(): void {
        $pdo = Database::getConnection();
        $rows = $pdo->query("SELECT id, intitule, niveau, semestre FROM matieres ORDER BY niveau, semestre, id")->fetchAll();
        Response::json(array_map(fn($m) => [
            "id" => (int)$m['id'], "intitule" => $m['intitule'],
            "niveau" => $m['niveau'], "semestre" => (int)$m['semestre'],
        ], $rows), 200);
    }

    private static function login(array $b): void {
        foreach (['email', 'password'] as $f) {
            if ($err = Validator::required($b, [$f])) Response::erreur($err, 400, $f);
        }
        if (!isset($b['role']) || !in_array($b['role'], self::ROLES, true)) {
            Response::erreur("Profil invalide (étudiant, enseignant ou administrateur)", 400, 'role');
        }
        if (!Validator::email(trim((string)$b['email']))) Response::erreur("Format d'email invalide", 400, 'email');

        $pdo = Database::getConnection();
        Securite::verifierConnexion($pdo, (string)$b['email']);
        if ($b['role'] === 'etudiant') {
            $st = $pdo->prepare("SELECT id, mot_de_passe, jeton_version, 1 AS actif FROM etudiants WHERE lower(email) = lower(?)");
            $st->execute([trim($b['email'])]);
        } else {
            $st = $pdo->prepare("SELECT id, mot_de_passe, jeton_version, actif FROM personnel WHERE lower(email) = lower(?) AND role = ?");
            $st->execute([trim($b['email']), $b['role']]);
        }
        $u = $st->fetch();

        $hash = $u ? $u['mot_de_passe'] : password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $mdpOk = password_verify((string)$b['password'], $hash);
        if (!$u || !$mdpOk) {
            Securite::echecConnexion($pdo, (string)$b['email']);
            Response::erreur("Email ou mot de passe incorrect (vérifiez aussi le profil choisi)", 401, 'password');
        }
        if ((int)($u['actif'] ?? 1) !== 1) {
            Response::erreur("Compte en attente de validation par l'administrateur", 403);
        }
        Securite::succesConnexion($pdo, (string)$b['email']);

        $token = Auth::creerToken([
            "sub" => (int)$u['id'], "role" => $b['role'], "ver" => (int)$u['jeton_version'],
        ]);
        Response::json(["token" => $token, "utilisateur" => self::charger($pdo, $b['role'], (int)$u['id'])], 200);
    }

    // Inscription libre d'un étudiant ou d'un enseignant (l'administrateur est notifié)
    private static function inscription(array $b): void {
        $role = $b['role'] ?? '';
        if (!in_array($role, ['etudiant', 'enseignant'], true)) {
            Response::erreur("L'inscription est réservée aux étudiants et aux enseignants", 400, 'role');
        }
        if ($e = Validator::erreurIdentite($b)) Response::erreur($e[1], 400, $e[0]);
        if ($err = Validator::required($b, ['password'])) Response::erreur($err, 400, 'password');
        if (!Validator::motDePasse($b['password'])) {
            Response::erreur("Le mot de passe doit contenir entre 8 et 72 caractères", 400, 'password');
        }

        $pdo = Database::getConnection();
        $matiere = null;
        if ($role === 'etudiant') {
            if ($err = Validator::required($b, ['classe'])) Response::erreur($err, 400, 'classe');
            if (!Validator::classe($b['classe'])) Response::erreur("Classe invalide (1SI, 2SI ou 3SI)", 400, 'classe');
        } else {
            if ($err = Validator::required($b, ['id_matiere'])) Response::erreur("Choisissez votre matière", 400, 'id_matiere');
            $st = $pdo->prepare("SELECT id, intitule, niveau FROM matieres WHERE id = ?");
            $st->execute([(int)$b['id_matiere']]);
            $matiere = $st->fetch();
            if (!$matiere) Response::erreur("Matière introuvable", 400, 'id_matiere');
        }

        $table = self::table($role);
        $st = $pdo->prepare("SELECT 1 FROM $table WHERE lower(email) = lower(?)");
        $st->execute([trim($b['email'])]);
        if ($st->fetch()) Response::erreur("Cet email est déjà utilisé", 409, 'email');
        $st = $pdo->prepare("SELECT 1 FROM $table WHERE cin = ?");
        $st->execute([(string)$b['cin']]);
        if ($st->fetch()) Response::erreur("Ce numéro de CIN est déjà utilisé", 409, 'cin');

        $hash = password_hash($b['password'], PASSWORD_BCRYPT);
        try {
            if ($role === 'etudiant') {
                $st = $pdo->prepare("INSERT INTO etudiants (nom, prenom, classe, email, cin, mot_de_passe)
                                     VALUES (?, ?, ?, ?, ?, ?) RETURNING id");
                $st->execute([trim($b['nom']), trim($b['prenom']), $b['classe'], trim($b['email']), (string)$b['cin'], $hash]);
            } else {
                $st = $pdo->prepare("INSERT INTO personnel (nom, prenom, email, cin, mot_de_passe, role, id_matiere, actif)
                                     VALUES (?, ?, ?, ?, ?, 'enseignant', ?, 0) RETURNING id");
                $st->execute([trim($b['nom']), trim($b['prenom']), trim($b['email']), (string)$b['cin'], $hash, $matiere['id']]);
            }
        } catch (PDOException $e) {
            if (Database::estViolationUnicite($e)) Response::erreur("Email ou CIN déjà utilisé", 409, 'email');
            throw $e;
        }
        $id = (int)$st->fetchColumn();
        $nomComplet = trim($b['prenom']) . ' ' . trim($b['nom']);

        if ($role === 'etudiant') {
            Notifier::envoyer($pdo, $role, $id, "Bienvenue sur GestionNotes, " . trim($b['prenom']) . " ! Votre compte a été créé.", 'info');
            Notifier::auxAdmins($pdo, "Nouvel étudiant inscrit : $nomComplet ({$b['classe']})");
            $token = Auth::creerToken(["sub" => $id, "role" => $role, "ver" => 0]);
            Response::json(["token" => $token, "utilisateur" => self::charger($pdo, $role, $id)], 201);
        }

        Notifier::envoyer($pdo, $role, $id, "Votre compte enseignant est en attente de validation par l'administration.", 'info');
        Notifier::auxAdmins($pdo, "Nouvel enseignant à valider : $nomComplet ({$matiere['intitule']})");
        Response::json([
            "message" => "Compte enseignant créé. En attente de validation par l'administrateur.",
            "utilisateur" => self::charger($pdo, $role, $id),
        ], 201);
    }

    private static function identifierReset(PDO $pdo, array $b): int {
        if ($b['role'] === 'etudiant') {
            $st = $pdo->prepare("SELECT id FROM etudiants WHERE lower(email) = lower(?) AND cin = ?");
            $st->execute([trim($b['email']), (string)$b['cin']]);
        } else {
            $st = $pdo->prepare("SELECT id FROM personnel WHERE lower(email) = lower(?) AND cin = ? AND role = ?");
            $st->execute([trim($b['email']), (string)$b['cin'], $b['role']]);
        }
        $id = $st->fetchColumn();
        if (!$id) Response::erreur("Aucun compte ne correspond à cet email et à ce CIN pour le profil choisi", 404, 'email');
        return (int)$id;
    }

    private static function verifierIdentiteReset(array $b, array $champs): void {
        if (!isset($b['role']) || !in_array($b['role'], self::ROLES, true)) {
            Response::erreur("Profil invalide (étudiant, enseignant ou administrateur)", 400, 'role');
        }
        foreach ($champs as $f) {
            if ($err = Validator::required($b, [$f])) Response::erreur($err, 400, $f);
        }
        if (!Validator::email(trim((string)$b['email']))) Response::erreur("Format d'email invalide", 400, 'email');
        if (!Validator::cin($b['cin'])) Response::erreur("Le CIN doit contenir exactement 8 chiffres", 400, 'cin');
    }

    private static function motDePasseOublie(array $b): void {
        self::verifierIdentiteReset($b, ['email', 'cin']);
        $pdo = Database::getConnection();
        $id = self::identifierReset($pdo, $b);
        $code = Securite::genererCode($pdo, (string)$b['role'], $id);
        $donnees = ["message" => "Code de réinitialisation généré. Il est valable 10 minutes."];
        if (Env::get('RESET_CODE_DEV', '0') === '1') {
            $donnees['code_dev'] = $code;
        } elseif (!Mailer::envoyerCode(trim((string)$b['email']), $code)) {
            Response::json(["erreur" => "L'envoi d'e-mail n'est pas configuré sur ce serveur"], 503);
        } else {
            $donnees["message"] = "Code envoyé par e-mail. Il est valable 10 minutes.";
        }
        Response::json($donnees, 200);
    }

    private static function reinitialiserMotDePasse(array $b): void {
        self::verifierIdentiteReset($b, ['email', 'cin', 'code', 'password']);
        if (!preg_match('/^[0-9]{6}$/', (string)$b['code'])) Response::erreur("Le code doit contenir 6 chiffres", 400, 'code');
        if (!Validator::motDePasse($b['password'])) {
            Response::erreur("Le mot de passe doit contenir entre 8 et 72 caractères", 400, 'password');
        }
        $pdo = Database::getConnection();
        $id = self::identifierReset($pdo, $b);
        if (!Securite::verifierCode($pdo, (string)$b['role'], $id, (string)$b['code'])) {
            Response::erreur("Code invalide, expiré ou trop de tentatives", 400, 'code');
        }
        $table = self::table((string)$b['role']);
        $st = $pdo->prepare("UPDATE $table SET mot_de_passe = ?, jeton_version = jeton_version + 1 WHERE id = ?");
        $st->execute([password_hash($b['password'], PASSWORD_BCRYPT), $id]);
        Notifier::envoyer($pdo, (string)$b['role'], $id, "Votre mot de passe vient d'être modifié.", 'securite');
        Response::json(["message" => "Mot de passe modifié. Vous pouvez vous connecter."], 200);
    }

    private static function modifierProfil(array $b, array $user): void {
        $role = (string)($user['role'] ?? '');
        if (!in_array($role, self::ROLES, true)) Response::json(["erreur" => "Authentification requise"], 401);
        if ($e = Validator::erreurIdentite($b)) Response::erreur($e[1], 400, $e[0]);
        $pdo = Database::getConnection();
        $table = self::table($role);
        $id = (int)$user['sub'];

        $st = $pdo->prepare("SELECT 1 FROM $table WHERE lower(email) = lower(?) AND id <> ?");
        $st->execute([trim($b['email']), $id]);
        if ($st->fetch()) Response::erreur("Cet email est déjà utilisé", 409, 'email');
        $st = $pdo->prepare("SELECT 1 FROM $table WHERE cin = ? AND id <> ?");
        $st->execute([(string)$b['cin'], $id]);
        if ($st->fetch()) Response::erreur("Ce numéro de CIN est déjà utilisé", 409, 'cin');

        $champs = "nom = ?, prenom = ?, email = ?, cin = ?";
        $params = [trim($b['nom']), trim($b['prenom']), trim($b['email']), (string)$b['cin']];
        $motDePasse = (string)($b['password'] ?? '');
        if ($motDePasse !== '') {
            if (!Validator::motDePasse($motDePasse)) {
                Response::erreur("Le mot de passe doit contenir entre 8 et 72 caractères", 400, 'password');
            }
            $st = $pdo->prepare("SELECT mot_de_passe FROM $table WHERE id = ?");
            $st->execute([$id]);
            if (!password_verify((string)($b['ancien_password'] ?? ''), (string)$st->fetchColumn())) {
                Response::erreur("L'ancien mot de passe est incorrect", 400, 'ancien_password');
            }
            $champs .= ", mot_de_passe = ?, jeton_version = jeton_version + 1";
            $params[] = password_hash($motDePasse, PASSWORD_BCRYPT);
        }
        $params[] = $id;
        $pdo->prepare("UPDATE $table SET $champs WHERE id = ?")->execute($params);
        Notifier::envoyer($pdo, $role, $id, "Vos informations personnelles ont été mises à jour.", 'securite');
        Response::json([
            "utilisateur" => self::charger($pdo, $role, $id),
            "message" => $motDePasse !== '' ? "Mot de passe modifié. Reconnectez-vous." : "Profil mis à jour.",
            "reconnecter" => $motDePasse !== '',
        ], 200);
    }

    private static function me(): void {
        $a = Auth::utilisateur();
        $u = self::charger(Database::getConnection(), $a['role'], (int)$a['sub']);
        if (!$u) Response::json(["erreur" => "Compte introuvable"], 401);
        Response::json(["utilisateur" => $u], 200);
    }
}
