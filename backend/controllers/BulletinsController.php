<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Audit.php';
require_once __DIR__ . '/../core/PdfBulletin.php';
require_once __DIR__ . '/MoyenneController.php';

// Gestion complète des bulletins universitaires : génération, aperçu, publication, historique, versions et export PDF A4.
class BulletinsController {
    private const ETABLISSEMENT = 'Faculté des Sciences et Techniques — Sidi Bouzid';

    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $pdo = Database::getConnection();
        Schema::assurer($pdo);

        $role = (string)($user['role'] ?? '');
        $action = $parts[1] ?? '';

        if ($method === 'GET' && $action === '') {
            self::lister($pdo, $user);
        }
        if ($method === 'GET' && $action === 'apercu') {
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
            self::apercu($pdo, $_GET);
        }
        if ($method === 'POST' && $action === 'generer') {
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
            self::genererIndividuel($pdo, $body, $user);
        }
        if ($method === 'POST' && $action === 'generer-classe') {
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
            self::genererClasse($pdo, $body, $user);
        }
        if ($method === 'POST' && $action === 'publier-classe') {
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
            self::publierClasse($pdo, $body, $user);
        }
        if (ctype_digit($action)) {
            $id = (int)$action;
            $sub = $parts[2] ?? '';
            if ($method === 'GET' && $sub === '') {
                self::detail($pdo, $id, $user);
            }
            if ($method === 'GET' && $sub === 'pdf') {
                self::pdf($pdo, $id, $user, (string)($_GET['format'] ?? 'soap'));
            }
            if ($method === 'PUT' && $sub === 'publier') {
                if ($role !== 'admin') Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
                self::changerPublication($pdo, $id, true, $user);
            }
            if ($method === 'PUT' && $sub === 'depublier') {
                if ($role !== 'admin') Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
                self::changerPublication($pdo, $id, false, $user);
            }
        }

        Response::json(["erreur" => "Route introuvable"], 404);
    }

    private static function resoudreAnnee(PDO $pdo, ?int $anneeId): array {
        if ($anneeId !== null && $anneeId > 0) {
            $st = $pdo->prepare("SELECT id, libelle FROM annees_universitaires WHERE id = ?");
            $st->execute([$anneeId]);
            $a = $st->fetch();
            if (!$a) Response::erreur("Année universitaire introuvable", 404, 'annee_id');
            return $a;
        }
        $a = $pdo->query("SELECT id, libelle FROM annees_universitaires WHERE est_courante = 1 ORDER BY id LIMIT 1")->fetch();
        if (!$a) {
            $a = $pdo->query("SELECT id, libelle FROM annees_universitaires ORDER BY id DESC LIMIT 1")->fetch();
        }
        if (!$a) Response::erreur("Aucune année universitaire configurée", 400, 'annee_id');
        return $a;
    }

    // Calcule les données réelles d'un bulletin pour (étudiant, semestre) sans inventer aucune donnée
    private static function calculerDonnees(PDO $pdo, array $etudiant, array $annee, int $semestre): array {
        $classe = (string)$etudiant['classe'];
        if (!Validator::niveauSemestre($classe, $semestre)) {
            Response::erreur("Le semestre S{$semestre} ne correspond pas à la classe {$classe}", 400, 'semestre');
        }

        // Matières du niveau et du semestre
        $st = $pdo->prepare("SELECT id, intitule, coefficient, niveau, semestre
                             FROM matieres
                             WHERE niveau = ? AND semestre = ? AND actif = 1
                             ORDER BY id");
        $st->execute([$classe, $semestre]);
        $matieres = $st->fetchAll();

        // Notes réelles de l'étudiant pour ces matières
        $st = $pdo->prepare("SELECT id_matiere, type, valeur
                             FROM notes
                             WHERE id_etudiant = ?");
        $st->execute([(int)$etudiant['id']]);
        $notesParMat = [];
        foreach ($st->fetchAll() as $n) {
            $notesParMat[(int)$n['id_matiere']][$n['type']] = (float)$n['valeur'];
        }

        $lignesMatieres = [];
        $notesManquantes = [];
        $nbManquantes = 0;
        $somme = 0.0;
        $sommeCoefEvalue = 0.0;
        $totalCoefficients = 0.0;

        foreach ($matieres as $m) {
            $idMat = (int)$m['id'];
            $coef = (float)$m['coefficient'];
            $totalCoefficients += $coef;

            $notesMat = $notesParMat[$idMat] ?? [];
            $ds = $notesMat['DS'] ?? null;
            $tp = $notesMat['TP'] ?? null;
            $ex = $notesMat['examen'] ?? null;

            $manq = [];
            foreach (['DS', 'TP', 'examen'] as $t) {
                if (!array_key_exists($t, $notesMat)) $manq[] = $t;
            }
            if ($manq) {
                $nbManquantes += count($manq);
                $notesManquantes[] = ['matiere' => $m['intitule'], 'manquantes' => $manq];
            }

            // RG2 : moyenne matière = moyenne des notes existantes de cette matière
            $vals = array_values($notesMat);
            $moyMat = count($vals) > 0 ? round(array_sum($vals) / count($vals), 2) : null;
            if ($moyMat !== null) {
                // Utilise la moyenne brute non arrondie pour la pondération globale (identique à MoyenneController)
                $moyBrute = array_sum($vals) / count($vals);
                $somme += $moyBrute * $coef;
                $sommeCoefEvalue += $coef;
            }

            $cc = null;
            $ccVals = array_values(array_filter([$ds, $tp], fn($v) => $v !== null));
            if (count($ccVals) > 0) {
                $cc = round(array_sum($ccVals) / count($ccVals), 2);
            }

            $lignesMatieres[] = [
                'id_matiere' => $idMat,
                'intitule' => $m['intitule'],
                'coefficient' => $coef,
                'DS' => $ds,
                'TP' => $tp,
                'note_cc' => $cc,
                'examen' => $ex,
                'moyenne_matiere' => $moyMat,
                'complete' => count($manq) === 0,
            ];
        }

        $estComplet = count($matieres) > 0 && $nbManquantes === 0;
        $moyenneGenerale = $sommeCoefEvalue > 0 ? round($somme / $sommeCoefEvalue, 2) : null;

        // Rang réel parmi les étudiants de la même classe ayant des notes sur ce semestre
        $rang = null;
        $effectifClasse = null;
        if ($moyenneGenerale !== null) {
            $stRang = $pdo->prepare(
                "WITH mm AS (
                    SELECT n.id_etudiant, m.id AS id_matiere, m.coefficient, AVG(n.valeur) AS a
                    FROM notes n
                    JOIN matieres m ON m.id = n.id_matiere
                    WHERE m.niveau = ? AND m.semestre = ? AND m.actif = 1
                    GROUP BY n.id_etudiant, m.id, m.coefficient
                ),
                moys AS (
                    SELECT e.id, ROUND(SUM(mm.a * mm.coefficient) / NULLIF(SUM(mm.coefficient), 0), 2) AS moy
                    FROM etudiants e
                    JOIN mm ON mm.id_etudiant = e.id
                    WHERE e.classe = ?
                    GROUP BY e.id
                )
                SELECT id, moy FROM moys ORDER BY moy DESC, id ASC"
            );
            $stRang->execute([$classe, $semestre, $classe]);
            $classement = $stRang->fetchAll();
            $effectifClasse = count($classement);
            $pos = 0;
            $dernierMoy = null;
            foreach ($classement as $i => $row) {
                $mVal = (float)$row['moy'];
                if ($dernierMoy === null || $mVal < $dernierMoy) {
                    $pos = $i + 1;
                    $dernierMoy = $mVal;
                }
                if ((int)$row['id'] === (int)$etudiant['id']) {
                    $rang = $pos;
                    break;
                }
            }
        }

        // Mention & décision uniquement lorsque le bulletin est complet (ne jamais inventer une décision définitive sur données partielles)
        $mention = ($estComplet && $moyenneGenerale !== null) ? MoyenneController::mention($moyenneGenerale) : null;
        $decision = ($estComplet && $moyenneGenerale !== null) ? MoyenneController::statut($moyenneGenerale) : null;

        $matricule = !empty($etudiant['matricule'])
            ? (string)$etudiant['matricule']
            : ('ETU-' . str_pad((string)$etudiant['id'], 4, '0', STR_PAD_LEFT));

        $donnees = [
            'etablissement' => self::ETABLISSEMENT,
            'logo' => '/images/logo-sidi-bouzid.png',
            'annee_id' => (int)$annee['id'],
            'annee_libelle' => $annee['libelle'],
            'semestre' => $semestre,
            'etudiant' => [
                'id' => (int)$etudiant['id'],
                'matricule' => $matricule,
                'nom' => $etudiant['nom'],
                'prenom' => $etudiant['prenom'],
                'classe' => $classe,
                'email' => $etudiant['email'],
            ],
            'matieres' => $lignesMatieres,
            'total_coefficients' => round($totalCoefficients, 2),
            'moyenne_generale' => $moyenneGenerale,
            'rang' => $rang,
            'effectif_classe' => $effectifClasse,
            'mention' => $mention,
            'decision' => $decision,
            'est_complet' => $estComplet,
            'nb_notes_manquantes' => $nbManquantes,
            'notes_manquantes' => $notesManquantes,
        ];

        $hash = hash('sha256', json_encode([
            'matieres' => $lignesMatieres,
            'moyenne' => $moyenneGenerale,
            'total_coef' => $donnees['total_coefficients'],
            'rang' => $rang,
        ], JSON_UNESCAPED_UNICODE));

        return [$donnees, $hash];
    }

    private static function formaterBulletin(array $b, bool $avecDetails = false, ?string $hashActuel = null): array {
        $out = [
            'id' => (int)$b['id'],
            'id_etudiant' => (int)$b['id_etudiant'],
            'etudiant_nom' => trim(($b['prenom'] ?? '') . ' ' . ($b['nom'] ?? '')),
            'annee_id' => (int)$b['annee_id'],
            'annee_libelle' => $b['annee_libelle'],
            'classe' => $b['classe'],
            'semestre' => (int)$b['semestre'],
            'version' => (int)$b['version'],
            'statut_publication' => $b['statut_publication'],
            'moyenne_generale' => $b['moyenne_generale'] !== null ? (float)$b['moyenne_generale'] : null,
            'total_coefficients' => (float)$b['total_coefficients'],
            'rang' => $b['rang'] !== null ? (int)$b['rang'] : null,
            'effectif_classe' => $b['effectif_classe'] !== null ? (int)$b['effectif_classe'] : null,
            'mention' => $b['mention'],
            'decision' => $b['decision'],
            'est_complet' => (bool)$b['est_complet'],
            'nb_notes_manquantes' => (int)$b['nb_notes_manquantes'],
            'hash_contenu' => $b['hash_contenu'],
            'notes_modifiees_depuis' => $hashActuel !== null ? ($hashActuel !== $b['hash_contenu']) : false,
            'genere_le' => $b['genere_le'],
            'publie_le' => $b['publie_le'],
        ];
        if ($avecDetails) {
            $out['donnees'] = json_decode((string)$b['donnees_json'], true) ?: [];
        }
        return $out;
    }

    private static function sauvegarderBulletin(PDO $pdo, array $etudiant, array $annee, int $semestre, array $user): array {
        [$donnees, $hash] = self::calculerDonnees($pdo, $etudiant, $annee, $semestre);

        $st = $pdo->prepare("SELECT * FROM bulletins
                             WHERE id_etudiant = ? AND annee_id = ? AND semestre = ?
                             ORDER BY version DESC LIMIT 1");
        $st->execute([(int)$etudiant['id'], (int)$annee['id'], $semestre]);
        $existant = $st->fetch();

        $json = json_encode($donnees, JSON_UNESCAPED_UNICODE);

        if ($existant && $existant['statut_publication'] === 'brouillon') {
            $up = $pdo->prepare(
                "UPDATE bulletins
                 SET classe = ?, moyenne_generale = ?, total_coefficients = ?, rang = ?, effectif_classe = ?,
                     mention = ?, decision = ?, est_complet = ?, nb_notes_manquantes = ?, donnees_json = ?,
                     hash_contenu = ?, genere_par = ?, genere_le = CURRENT_TIMESTAMP
                 WHERE id = ?"
            );
            $up->execute([
                $etudiant['classe'], $donnees['moyenne_generale'], $donnees['total_coefficients'],
                $donnees['rang'], $donnees['effectif_classe'], $donnees['mention'], $donnees['decision'],
                $donnees['est_complet'] ? 1 : 0, $donnees['nb_notes_manquantes'], $json, $hash,
                (int)$user['sub'], (int)$existant['id'],
            ]);
            $id = (int)$existant['id'];
        } else {
            if ($existant && $existant['hash_contenu'] === $hash && $existant['statut_publication'] === 'publie') {
                // Notes identiques au bulletin publié actuel : inutile de dupliquer la version
                $st2 = $pdo->prepare("SELECT b.*, e.nom, e.prenom FROM bulletins b JOIN etudiants e ON e.id = b.id_etudiant WHERE b.id = ?");
                $st2->execute([(int)$existant['id']]);
                return self::formaterBulletin($st2->fetch(), true, $hash);
            }
            $version = $existant ? ((int)$existant['version'] + 1) : 1;
            $ins = $pdo->prepare(
                "INSERT INTO bulletins
                    (id_etudiant, annee_id, annee_libelle, classe, semestre, version, statut_publication,
                     moyenne_generale, total_coefficients, rang, effectif_classe, mention, decision,
                     est_complet, nb_notes_manquantes, donnees_json, hash_contenu, genere_par)
                 VALUES (?, ?, ?, ?, ?, ?, 'brouillon', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([
                (int)$etudiant['id'], (int)$annee['id'], $annee['libelle'], $etudiant['classe'], $semestre, $version,
                $donnees['moyenne_generale'], $donnees['total_coefficients'], $donnees['rang'], $donnees['effectif_classe'],
                $donnees['mention'], $donnees['decision'], $donnees['est_complet'] ? 1 : 0,
                $donnees['nb_notes_manquantes'], $json, $hash, (int)$user['sub'],
            ]);
            $id = (int)$pdo->lastInsertId();
        }

        Audit::log($pdo, $user, 'BULLETIN_GENERE', 'bulletin', $id,
            "{$etudiant['prenom']} {$etudiant['nom']} ({$etudiant['classe']} S{$semestre})");

        $st2 = $pdo->prepare("SELECT b.*, e.nom, e.prenom FROM bulletins b JOIN etudiants e ON e.id = b.id_etudiant WHERE b.id = ?");
        $st2->execute([$id]);
        return self::formaterBulletin($st2->fetch(), true, $hash);
    }

    private static function lister(PDO $pdo, array $user): void {
        $role = (string)$user['role'];
        $where = [];
        $params = [];

        if ($role === 'etudiant') {
            $where[] = "b.id_etudiant = ?";
            $params[] = (int)$user['sub'];
            $where[] = "b.statut_publication IN ('publie', 'archive')";
        } elseif ($role !== 'admin') {
            Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
        } else {
            if (!empty($_GET['annee_id']) && ctype_digit((string)$_GET['annee_id'])) {
                $where[] = "b.annee_id = ?";
                $params[] = (int)$_GET['annee_id'];
            }
            if (!empty($_GET['classe'])) {
                if (!Validator::classe($_GET['classe'])) Response::erreur("Classe invalide", 400, 'classe');
                $where[] = "b.classe = ?";
                $params[] = $_GET['classe'];
            }
            if (!empty($_GET['semestre']) && ctype_digit((string)$_GET['semestre'])) {
                $where[] = "b.semestre = ?";
                $params[] = (int)$_GET['semestre'];
            }
            if (!empty($_GET['id_etudiant']) && ctype_digit((string)$_GET['id_etudiant'])) {
                $where[] = "b.id_etudiant = ?";
                $params[] = (int)$_GET['id_etudiant'];
            }
            if (!empty($_GET['statut']) && in_array($_GET['statut'], ['brouillon', 'publie', 'archive'], true)) {
                $where[] = "b.statut_publication = ?";
                $params[] = $_GET['statut'];
            }
        }

        $sql = "SELECT b.*, e.nom, e.prenom, e.classe AS classe_actuelle, e.email, e.matricule
                FROM bulletins b
                JOIN etudiants e ON e.id = b.id_etudiant"
             . ($where ? " WHERE " . implode(" AND ", $where) : "")
             . " ORDER BY b.annee_id DESC, b.classe ASC, b.semestre ASC, b.id_etudiant ASC, b.version DESC";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        $out = [];
        foreach ($rows as $r) {
            $hashActuel = null;
            if ($role === 'admin' && $r['statut_publication'] === 'publie') {
                // Vérifie si les notes ont été modifiées depuis la publication
                $etu = [
                    'id' => (int)$r['id_etudiant'],
                    'nom' => $r['nom'],
                    'prenom' => $r['prenom'],
                    'classe' => $r['classe'],
                    'email' => $r['email'],
                    'matricule' => $r['matricule'],
                ];
                [, $hashActuel] = self::calculerDonnees($pdo, $etu, ['id' => (int)$r['annee_id'], 'libelle' => $r['annee_libelle']], (int)$r['semestre']);
            }
            $out[] = self::formaterBulletin($r, false, $hashActuel);
        }
        Response::json($out, 200);
    }

    private static function apercu(PDO $pdo, array $q): void {
        if (empty($q['id_etudiant']) || !ctype_digit((string)$q['id_etudiant'])) {
            Response::erreur("Étudiant invalide", 400, 'id_etudiant');
        }
        if (empty($q['semestre']) || !Validator::semestre($q['semestre'])) {
            Response::erreur("Semestre invalide", 400, 'semestre');
        }
        $idEtu = (int)$q['id_etudiant'];
        $semestre = (int)$q['semestre'];
        $anneeId = !empty($q['annee_id']) && ctype_digit((string)$q['annee_id']) ? (int)$q['annee_id'] : null;

        $st = $pdo->prepare("SELECT id, nom, prenom, classe, email, matricule FROM etudiants WHERE id = ?");
        $st->execute([$idEtu]);
        $etudiant = $st->fetch();
        if (!$etudiant) Response::json(["erreur" => "Étudiant introuvable"], 404);

        $annee = self::resoudreAnnee($pdo, $anneeId);
        [$donnees, $hash] = self::calculerDonnees($pdo, $etudiant, $annee, $semestre);

        Response::json([
            'id' => null,
            'id_etudiant' => $idEtu,
            'etudiant_nom' => trim($etudiant['prenom'] . ' ' . $etudiant['nom']),
            'annee_id' => (int)$annee['id'],
            'annee_libelle' => $annee['libelle'],
            'classe' => $etudiant['classe'],
            'semestre' => $semestre,
            'version' => 0,
            'statut_publication' => 'apercu',
            'moyenne_generale' => $donnees['moyenne_generale'],
            'total_coefficients' => $donnees['total_coefficients'],
            'rang' => $donnees['rang'],
            'effectif_classe' => $donnees['effectif_classe'],
            'mention' => $donnees['mention'],
            'decision' => $donnees['decision'],
            'est_complet' => $donnees['est_complet'],
            'nb_notes_manquantes' => $donnees['nb_notes_manquantes'],
            'hash_contenu' => $hash,
            'donnees' => $donnees,
        ], 200);
    }

    private static function genererIndividuel(PDO $pdo, array $b, array $user): void {
        if (empty($b['id_etudiant']) || !ctype_digit((string)$b['id_etudiant'])) {
            Response::erreur("Étudiant invalide", 400, 'id_etudiant');
        }
        if (empty($b['semestre']) || !Validator::semestre($b['semestre'])) {
            Response::erreur("Semestre invalide", 400, 'semestre');
        }
        $idEtu = (int)$b['id_etudiant'];
        $semestre = (int)$b['semestre'];
        $anneeId = !empty($b['annee_id']) && ctype_digit((string)$b['annee_id']) ? (int)$b['annee_id'] : null;

        $st = $pdo->prepare("SELECT id, nom, prenom, classe, email, matricule FROM etudiants WHERE id = ?");
        $st->execute([$idEtu]);
        $etudiant = $st->fetch();
        if (!$etudiant) Response::json(["erreur" => "Étudiant introuvable"], 404);

        $annee = self::resoudreAnnee($pdo, $anneeId);
        $bulletin = self::sauvegarderBulletin($pdo, $etudiant, $annee, $semestre, $user);
        Response::json($bulletin, 201);
    }

    private static function genererClasse(PDO $pdo, array $b, array $user): void {
        if (empty($b['classe']) || !Validator::classe($b['classe'])) {
            Response::erreur("Classe invalide (1SI, 2SI ou 3SI)", 400, 'classe');
        }
        if (empty($b['semestre']) || !Validator::semestre($b['semestre'])) {
            Response::erreur("Semestre invalide", 400, 'semestre');
        }
        $classe = (string)$b['classe'];
        $semestre = (int)$b['semestre'];
        if (!Validator::niveauSemestre($classe, $semestre)) {
            Response::erreur("Le semestre S{$semestre} ne correspond pas à la classe {$classe}", 400, 'semestre');
        }
        $anneeId = !empty($b['annee_id']) && ctype_digit((string)$b['annee_id']) ? (int)$b['annee_id'] : null;
        $annee = self::resoudreAnnee($pdo, $anneeId);

        $st = $pdo->prepare("SELECT id, nom, prenom, classe, email, matricule FROM etudiants WHERE classe = ? ORDER BY id");
        $st->execute([$classe]);
        $etudiants = $st->fetchAll();

        $generes = [];
        $complets = 0;
        $incomplets = 0;
        foreach ($etudiants as $e) {
            $bul = self::sauvegarderBulletin($pdo, $e, $annee, $semestre, $user);
            $generes[] = $bul;
            if ($bul['est_complet']) $complets++; else $incomplets++;
        }

        Response::json([
            'total' => count($generes),
            'complets' => $complets,
            'incomplets' => $incomplets,
            'bulletins' => $generes,
        ], 200);
    }

    private static function changerPublication(PDO $pdo, int $id, bool $publier, array $user): void {
        $st = $pdo->prepare("SELECT b.*, e.nom, e.prenom FROM bulletins b JOIN etudiants e ON e.id = b.id_etudiant WHERE b.id = ?");
        $st->execute([$id]);
        $b = $st->fetch();
        if (!$b) Response::json(["erreur" => "Bulletin introuvable"], 404);

        if ($publier) {
            if ((int)$b['est_complet'] !== 1) {
                Response::erreur(
                    "Impossible de publier un bulletin incomplet ({$b['nb_notes_manquantes']} note(s) manquante(s)). Complétez les notes d'abord.",
                    400
                );
            }
            // Archive les anciennes versions publiées pour le même (étudiant, année, semestre)
            $pdo->prepare("UPDATE bulletins SET statut_publication = 'archive'
                           WHERE id_etudiant = ? AND annee_id = ? AND semestre = ? AND id <> ? AND statut_publication = 'publie'")
                ->execute([(int)$b['id_etudiant'], (int)$b['annee_id'], (int)$b['semestre'], $id]);

            $pdo->prepare("UPDATE bulletins SET statut_publication = 'publie', publie_par = ?, publie_le = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([(int)$user['sub'], $id]);

            Notifier::envoyer(
                $pdo,
                'etudiant',
                (int)$b['id_etudiant'],
                "Votre bulletin S{$b['semestre']} ({$b['annee_libelle']}, v{$b['version']}) a été publié.",
                'bulletin'
            );
            Audit::log($pdo, $user, 'BULLETIN_PUBLIE', 'bulletin', $id,
                "{$b['prenom']} {$b['nom']} ({$b['classe']} S{$b['semestre']} v{$b['version']})");
        } else {
            $pdo->prepare("UPDATE bulletins SET statut_publication = 'brouillon' WHERE id = ?")->execute([$id]);
            Audit::log($pdo, $user, 'BULLETIN_DEPUBLIE', 'bulletin', $id,
                "{$b['prenom']} {$b['nom']} ({$b['classe']} S{$b['semestre']} v{$b['version']})");
        }

        $st->execute([$id]);
        Response::json(self::formaterBulletin($st->fetch(), true), 200);
    }

    private static function publierClasse(PDO $pdo, array $b, array $user): void {
        if (empty($b['classe']) || !Validator::classe($b['classe'])) {
            Response::erreur("Classe invalide", 400, 'classe');
        }
        if (empty($b['semestre']) || !Validator::semestre($b['semestre'])) {
            Response::erreur("Semestre invalide", 400, 'semestre');
        }
        $classe = (string)$b['classe'];
        $semestre = (int)$b['semestre'];
        $anneeId = !empty($b['annee_id']) && ctype_digit((string)$b['annee_id']) ? (int)$b['annee_id'] : null;
        $annee = self::resoudreAnnee($pdo, $anneeId);

        // Récupère la dernière version brouillon ou publiée pour chaque étudiant de la classe
        $st = $pdo->prepare("SELECT b.*, e.nom, e.prenom FROM bulletins b
                             JOIN etudiants e ON e.id = b.id_etudiant
                             WHERE b.annee_id = ? AND b.classe = ? AND b.semestre = ?
                               AND b.version = (
                                   SELECT MAX(b2.version) FROM bulletins b2
                                   WHERE b2.id_etudiant = b.id_etudiant AND b2.annee_id = b.annee_id AND b2.semestre = b.semestre
                               )");
        $st->execute([(int)$annee['id'], $classe, $semestre]);
        $liste = $st->fetchAll();

        $publies = 0;
        $ignoresIncomplets = 0;
        $dejaPublies = 0;
        foreach ($liste as $item) {
            if ($item['statut_publication'] === 'publie') {
                $dejaPublies++;
                continue;
            }
            if ((int)$item['est_complet'] !== 1) {
                $ignoresIncomplets++;
                continue;
            }
            $pdo->prepare("UPDATE bulletins SET statut_publication = 'archive'
                           WHERE id_etudiant = ? AND annee_id = ? AND semestre = ? AND id <> ? AND statut_publication = 'publie'")
                ->execute([(int)$item['id_etudiant'], (int)$item['annee_id'], (int)$item['semestre'], (int)$item['id']]);
            $pdo->prepare("UPDATE bulletins SET statut_publication = 'publie', publie_par = ?, publie_le = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([(int)$user['sub'], (int)$item['id']]);
            Notifier::envoyer(
                $pdo,
                'etudiant',
                (int)$item['id_etudiant'],
                "Votre bulletin S{$item['semestre']} ({$item['annee_libelle']}, v{$item['version']}) a été publié.",
                'bulletin'
            );
            $publies++;
        }

        if ($publies > 0) {
            Audit::log($pdo, $user, 'BULLETINS_CLASSE_PUBLIES', 'classe', null,
                "{$classe} S{$semestre} ({$annee['libelle']}) : {$publies} publié(s), {$ignoresIncomplets} incomplet(s)");
        }

        Response::json([
            'publies' => $publies,
            'deja_publies' => $dejaPublies,
            'ignores_incomplets' => $ignoresIncomplets,
        ], 200);
    }

    private static function chargerAutorise(PDO $pdo, int $id, array $user): array {
        $st = $pdo->prepare("SELECT b.*, e.nom, e.prenom FROM bulletins b JOIN etudiants e ON e.id = b.id_etudiant WHERE b.id = ?");
        $st->execute([$id]);
        $b = $st->fetch();
        if (!$b) Response::json(["erreur" => "Bulletin introuvable"], 404);

        $role = (string)$user['role'];
        if ($role === 'etudiant') {
            if ((int)$b['id_etudiant'] !== (int)$user['sub'] || !in_array($b['statut_publication'], ['publie', 'archive'], true)) {
                Response::json(["erreur" => "Accès refusé à ce bulletin"], 403);
            }
        } elseif ($role !== 'admin') {
            Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
        }
        return $b;
    }

    private static function detail(PDO $pdo, int $id, array $user): void {
        $b = self::chargerAutorise($pdo, $id, $user);
        Response::json(self::formaterBulletin($b, true), 200);
    }

    private static function pdf(PDO $pdo, int $id, array $user, string $format): void {
        $b = self::chargerAutorise($pdo, $id, $user);
        $bFormate = self::formaterBulletin($b, true);
        $bFormate['donnees_json'] = $b['donnees_json'];
        $pdfBinaire = PdfBulletin::generer($bFormate);
        $nomFichier = sprintf(
            'bulletin_%s_S%d_v%d_%s.pdf',
            preg_replace('/[^A-Za-z0-9_-]/', '_', $b['classe']),
            (int)$b['semestre'],
            (int)$b['version'],
            preg_replace('/[^A-Za-z0-9_-]/', '_', ($b['prenom'] ?? '') . '_' . ($b['nom'] ?? $b['id_etudiant']))
        );

        if ($format === 'binary') {
            http_response_code(200);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
            header('Content-Length: ' . strlen($pdfBinaire));
            echo $pdfBinaire;
            exit;
        }

        Response::json([
            'filename' => $nomFichier,
            'mime' => 'application/pdf',
            'size' => strlen($pdfBinaire),
            'base64' => base64_encode($pdfBinaire),
        ], 200);
    }
}
