<?php
require_once __DIR__ . '/Env.php';
require_once __DIR__ . '/Response.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Notifier.php';
require_once __DIR__ . '/Enseignant.php';
require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/../config/Database.php';

function refuser(): void {
    Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
}

function dispatcher(string $method, array $parts, array $body): void {
    switch ($parts[0] ?? '') {
        case 'auth':
            require_once __DIR__ . '/../controllers/AuthController.php';
            $user = ($parts[1] ?? '') === 'profil' ? Auth::exiger(AuthController::ROLES) : [];
            AuthController::handle($method, $parts, $body, $user);
            break;

        case 'etudiants':
            $user = Auth::utilisateur();
            $id   = $parts[1] ?? null;
            $sub  = $parts[2] ?? '';
            $personnel = in_array($user['role'], ['admin', 'enseignant'], true);
            $admin     = $user['role'] === 'admin';
            $soi       = $user['role'] === 'etudiant' && $id !== null && (string)$user['sub'] === (string)$id;

            if ($id === null)                               $ok = $method === 'GET' ? $personnel : $admin;
            elseif ($sub === 'moyenne' || $sub === 'notes') $ok = $personnel || ($soi && $method === 'GET');
            else                                            $ok = $method === 'GET' ? ($personnel || $soi) : $admin;
            if (!$ok) refuser();

            if ($sub === 'moyenne') {
                require_once __DIR__ . '/../controllers/MoyenneController.php';
                MoyenneController::handle($method, $parts, $body, $user);
            } elseif ($sub === 'notes') {
                require_once __DIR__ . '/../controllers/NotesController.php';
                NotesController::handle($method, $parts, $body, $user);
            } else {
                require_once __DIR__ . '/../controllers/EtudiantsController.php';
                EtudiantsController::handle($method, $parts, $body, $user);
            }
            break;

        case 'matieres':
            $user = Auth::exiger($method === 'GET' ? ['admin', 'enseignant'] : ['admin']);
            require_once __DIR__ . '/../controllers/MatieresController.php';
            MatieresController::handle($method, $parts, $body, $user);
            break;

        case 'notes':
            $user = Auth::exiger(['admin', 'enseignant']);
            require_once __DIR__ . '/../controllers/NotesController.php';
            NotesController::handle($method, $parts, $body, $user);
            break;

        case 'moyennes':
            $user = Auth::exiger(['admin', 'enseignant']);
            if ($method !== 'GET') Response::json(["erreur" => "Méthode non autorisée"], 405);
            require_once __DIR__ . '/../controllers/MoyenneController.php';
            MoyenneController::liste($user);
            break;

        case 'notifications':
            $user = Auth::utilisateur();
            require_once __DIR__ . '/../controllers/NotificationsController.php';
            NotificationsController::handle($method, $parts, $body, $user);
            break;

        case 'enseignants':
            $user = Auth::exiger(['admin']);
            require_once __DIR__ . '/../controllers/EnseignantsController.php';
            EnseignantsController::handle($method, $parts, $body, $user);
            break;

        case 'bulletins':
            $user = Auth::exiger(['admin', 'etudiant']);
            require_once __DIR__ . '/../controllers/BulletinsController.php';
            BulletinsController::handle($method, $parts, $body, $user);
            break;

        case 'absences':
            $user = Auth::utilisateur();
            require_once __DIR__ . '/../controllers/AbsencesController.php';
            AbsencesController::handle($method, $parts, $body, $user);
            break;

        case 'academique':
            $user = Auth::utilisateur();
            require_once __DIR__ . '/../controllers/AcademiqueController.php';
            AcademiqueController::handle($method, $parts, $body, $user);
            break;

        case 'statistiques':
            $user = Auth::utilisateur();
            require_once __DIR__ . '/../controllers/StatistiquesController.php';
            StatistiquesController::handle($method, $parts, $body, $user);
            break;

        case 'securite':
            $user = Auth::exiger(['admin']);
            require_once __DIR__ . '/../controllers/SecuriteController.php';
            SecuriteController::handle($method, $parts, $body, $user);
            break;

        default:
            Response::json(["erreur" => "Route introuvable"], 404);
    }
}
