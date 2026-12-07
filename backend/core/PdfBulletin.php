<?php
// Générateur autonome de PDF A4 (%PDF-1.4) pour les bulletins universitaires
// Utilise zlib + gd (pour l'intégration du logo PNG de l'établissement) sans dépendance externe.
class PdfBulletin {
    private const PAGE_W = 595.28; // A4 largeur en points
    private const PAGE_H = 841.89; // A4 hauteur en points

    private static function txt(string $s): string {
        $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        if ($conv === false) $conv = $s;
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $conv);
    }

    private static function tronquer(string $s, int $max): string {
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
        if (!$chars || count($chars) <= $max) return $s;
        return implode('', array_slice($chars, 0, $max - 1)) . '…';
    }

    private static function chargerLogo(): ?array {
        $chemin = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'frontend' . DIRECTORY_SEPARATOR
                . 'public' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'logo-sidi-bouzid.png';
        if (!is_file($chemin) || !function_exists('imagecreatefrompng')) return null;
        $im = @imagecreatefrompng($chemin);
        if (!$im) return null;
        $w = imagesx($im);
        $h = imagesy($im);
        $rgb = '';
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($im, $x, $y);
                $a = ($rgba >> 24) & 0x7F; // 0 = opaque, 127 = transparent
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                // Fusionne la transparence sur fond blanc
                if ($a > 0) {
                    $alpha = (127 - $a) / 127.0;
                    $r = (int)round($r * $alpha + 255 * (1 - $alpha));
                    $g = (int)round($g * $alpha + 255 * (1 - $alpha));
                    $b = (int)round($b * $alpha + 255 * (1 - $alpha));
                }
                $rgb .= chr($r) . chr($g) . chr($b);
            }
        }
        imagedestroy($im);
        $compressed = function_exists('gzcompress') ? gzcompress($rgb, 6) : $rgb;
        return ['w' => $w, 'h' => $h, 'data' => $compressed, 'compressed' => function_exists('gzcompress')];
    }

    private static function classeLibelle(string $classe): string {
        return match ($classe) {
            '1SI' => 'SI1 (1ère année SI)',
            '2SI' => 'SI2 (2ème année SI)',
            '3SI' => 'SI3 (3ème année SI)',
            default => $classe,
        };
    }

    public static function generer(array $bulletin): string {
        $donnees = is_array($bulletin['donnees'] ?? null)
            ? $bulletin['donnees']
            : (json_decode((string)($bulletin['donnees_json'] ?? '{}'), true) ?: []);

        $etudiant = $donnees['etudiant'] ?? [];
        $matieres = $donnees['matieres'] ?? [];
        $etab = $donnees['etablissement'] ?? 'Faculté des Sciences et Techniques — Sidi Bouzid';
        $annee = (string)($bulletin['annee_libelle'] ?? ($donnees['annee_libelle'] ?? ''));
        $semestre = (int)($bulletin['semestre'] ?? ($donnees['semestre'] ?? 1));
        $classe = (string)($bulletin['classe'] ?? ($etudiant['classe'] ?? ''));
        $version = (int)($bulletin['version'] ?? 1);
        $statutPub = (string)($bulletin['statut_publication'] ?? 'brouillon');
        $estComplet = (bool)($bulletin['est_complet'] ?? ($donnees['est_complet'] ?? false));

        $logo = self::chargerLogo();
        $pages = [];

        $dessinerEntete = static function () use ($etab, $annee, $semestre, $version, $statutPub, $estComplet, $logo): string {
            $s = "q\n";
            // Bandeau bleu en haut
            $s .= "0.031 0.490 0.722 rg 36 742 523 64 re f\n";
            // Cartouche logo blanc à gauche
            $s .= "1 1 1 rg 44 748 56 52 re f\n";
            if ($logo) {
                $s .= "q 46 0 0 42 49 753 cm /Im1 Do Q\n";
            }
            $s .= "1 1 1 rg BT /F2 12 Tf 112 784 Td (" . self::txt($etab) . ") Tj ET\n";
            $s .= "0.87 0.94 0.99 rg BT /F2 16 Tf 112 762 Td (" . self::txt("BULLETIN DE NOTES") . ") Tj ET\n";
            $s .= "1 1 1 rg BT /F1 9.5 Tf 420 784 Td (" . self::txt("Année : " . $annee) . ") Tj ET\n";
            $s .= "BT /F1 9.5 Tf 420 769 Td (" . self::txt("Semestre : S" . $semestre) . ") Tj ET\n";
            $badgeTxt = "Version v{$version} - " . ($statutPub === 'publie' ? 'Publié' : ($estComplet ? 'Aperçu' : 'Partiel'));
            $s .= "BT /F1 8.5 Tf 420 754 Td (" . self::txt($badgeTxt) . ") Tj ET\n";
            $s .= "Q\n";
            return $s;
        };

        $s = $dessinerEntete();

        // Cadre informations étudiant
        $s .= "0.965 0.980 0.992 rg 36 672 523 58 re f\n";
        $s .= "0.835 0.898 0.941 RG 0.8 w 36 672 523 58 re S\n";

        $nomComplet = trim(($etudiant['prenom'] ?? '') . ' ' . ($etudiant['nom'] ?? ''));
        $matricule = !empty($etudiant['matricule'])
            ? (string)$etudiant['matricule']
            : ('ETU-' . str_pad((string)($etudiant['id'] ?? $bulletin['id_etudiant'] ?? ''), 4, '0', STR_PAD_LEFT));
        $email = (string)($etudiant['email'] ?? '');

        $s .= "0.059 0.090 0.165 rg BT /F2 10.5 Tf 48 712 Td (" . self::txt("Étudiant : " . $nomComplet) . ") Tj ET\n";
        $s .= "0.192 0.337 0.459 rg BT /F1 9.5 Tf 48 696 Td (" . self::txt("Identifiant / Matricule : " . $matricule) . ") Tj ET\n";
        $s .= "BT /F1 9.5 Tf 48 681 Td (" . self::txt("Email : " . ($email ?: 'Non renseigné')) . ") Tj ET\n";
        $s .= "0.059 0.090 0.165 rg BT /F2 10 Tf 340 712 Td (" . self::txt("Classe : " . self::classeLibelle($classe)) . ") Tj ET\n";
        $s .= "0.192 0.337 0.459 rg BT /F1 9.5 Tf 340 696 Td (" . self::txt("Semestre : S" . $semestre . "  |  Année : " . $annee) . ") Tj ET\n";
        $s .= "BT /F1 9.5 Tf 340 681 Td (" . self::txt("Édité le : " . date('d/m/Y H:i')) . ") Tj ET\n";

        // En-tête du tableau des matières
        $y = 636.0;
        $dessinerTeteTableau = static function (float $yPos): string {
            $out = "0.059 0.231 0.431 rg 36 {$yPos} 523 22 re f\n";
            $out .= "1 1 1 rg BT /F2 9 Tf 44 " . ($yPos + 7) . " Td (" . self::txt("Matière") . ") Tj ET\n";
            $out .= "BT /F2 9 Tf 272 " . ($yPos + 7) . " Td (" . self::txt("Coef.") . ") Tj ET\n";
            $out .= "BT /F2 9 Tf 322 " . ($yPos + 7) . " Td (" . self::txt("DS") . ") Tj ET\n";
            $out .= "BT /F2 9 Tf 376 " . ($yPos + 7) . " Td (" . self::txt("TP") . ") Tj ET\n";
            $out .= "BT /F2 9 Tf 430 " . ($yPos + 7) . " Td (" . self::txt("Examen") . ") Tj ET\n";
            $out .= "BT /F2 9 Tf 492 " . ($yPos + 7) . " Td (" . self::txt("Moyenne") . ") Tj ET\n";
            return $out;
        };

        $s .= $dessinerTeteTableau($y);
        $y -= 20;

        $fmtNote = static function ($v): string {
            if ($v === null || $v === '') return '—';
            return number_format((float)$v, 2, '.', '');
        };

        $idx = 0;
        foreach ($matieres as $m) {
            if ($y < 140) {
                $pages[] = $s;
                $s = $dessinerEntete();
                $y = 700.0;
                $s .= $dessinerTeteTableau($y);
                $y -= 20;
            }
            if ($idx % 2 === 1) {
                $s .= "0.973 0.980 0.988 rg 36 {$y} 523 20 re f\n";
            }
            $s .= "0.875 0.914 0.945 RG 0.5 w 36 {$y} 523 20 re S\n";
            $intitule = self::tronquer((string)($m['intitule'] ?? ''), 42);
            $coef = number_format((float)($m['coefficient'] ?? 0), 2, '.', '');
            $ds = $fmtNote($m['DS'] ?? null);
            $tp = $fmtNote($m['TP'] ?? null);
            $ex = $fmtNote($m['examen'] ?? null);
            $moy = $m['moyenne_matiere'] !== null ? number_format((float)$m['moyenne_matiere'], 2, '.', '') : 'Indisp.';

            $s .= "0.059 0.090 0.165 rg BT /F1 9 Tf 44 " . ($y + 6) . " Td (" . self::txt($intitule) . ") Tj ET\n";
            $s .= "BT /F1 9 Tf 274 " . ($y + 6) . " Td (" . self::txt($coef) . ") Tj ET\n";
            $s .= "BT /F1 9 Tf 322 " . ($y + 6) . " Td (" . self::txt($ds) . ") Tj ET\n";
            $s .= "BT /F1 9 Tf 376 " . ($y + 6) . " Td (" . self::txt($tp) . ") Tj ET\n";
            $s .= "BT /F1 9 Tf 430 " . ($y + 6) . " Td (" . self::txt($ex) . ") Tj ET\n";
            $s .= "0.031 0.490 0.722 rg BT /F2 9 Tf 492 " . ($y + 6) . " Td (" . self::txt($moy) . ") Tj ET\n";

            $y -= 20;
            $idx++;
        }

        if ($y < 145) {
            $pages[] = $s;
            $s = $dessinerEntete();
            $y = 690.0;
        }

        // Résumé académique
        $yBox = max(78.0, $y - 86.0);
        $s .= "0.941 0.976 0.988 rg 36 {$yBox} 523 76 re f\n";
        $s .= "0.031 0.490 0.722 RG 1.1 w 36 {$yBox} 523 76 re S\n";

        $moyGen = $bulletin['moyenne_generale'] !== null
            ? number_format((float)$bulletin['moyenne_generale'], 2, '.', '') . ' / 20'
            : 'Indisponible';
        $totalCoef = number_format((float)($bulletin['total_coefficients'] ?? 0), 2, '.', '');
        $rangTxt = ($bulletin['rang'] !== null && $bulletin['effectif_classe'] !== null)
            ? ($bulletin['rang'] . ' / ' . $bulletin['effectif_classe'])
            : 'Indisponible';
        $mentionTxt = !empty($bulletin['mention']) ? ucfirst((string)$bulletin['mention']) : 'Indisponible';
        $decisionTxt = !empty($bulletin['decision']) ? strtoupper((string)$bulletin['decision']) : 'EN ATTENTE (DONNÉES INCOMPLÈTES)';

        $s .= "0.059 0.090 0.165 rg BT /F2 10.5 Tf 48 " . ($yBox + 55) . " Td (" . self::txt("RÉSUMÉ ACADÉMIQUE") . ") Tj ET\n";
        $s .= "0.031 0.490 0.722 rg BT /F2 12 Tf 48 " . ($yBox + 34) . " Td (" . self::txt("Moyenne générale pondérée : " . $moyGen) . ") Tj ET\n";
        $s .= "0.192 0.337 0.459 rg BT /F1 9.5 Tf 48 " . ($yBox + 16) . " Td (" . self::txt("Total des coefficients : " . $totalCoef . "    |    Rang : " . $rangTxt) . ") Tj ET\n";
        $s .= "0.059 0.090 0.165 rg BT /F2 9.5 Tf 330 " . ($yBox + 36) . " Td (" . self::txt("Mention : " . $mentionTxt) . ") Tj ET\n";
        $s .= "BT /F2 9.5 Tf 330 " . ($yBox + 16) . " Td (" . self::txt("Décision : " . $decisionTxt) . ") Tj ET\n";

        if (!$estComplet) {
            $manq = (int)($bulletin['nb_notes_manquantes'] ?? 0);
            $s .= "0.745 0.071 0.235 rg BT /F2 8.5 Tf 36 " . ($yBox - 16) . " Td (" . self::txt("Document provisoire : {$manq} évaluation(s) manquante(s). Ne vaut pas bulletin définitif.") . ") Tj ET\n";
        }

        // Pied de page officiel
        $s .= "0.39 0.45 0.55 rg BT /F1 8 Tf 36 32 Td (" . self::txt("Document généré par GestionNotes — {$etab} — Empreinte : " . substr((string)($bulletin['hash_contenu'] ?? ''), 0, 16)) . ") Tj ET\n";
        $s .= "BT /F1 8 Tf 420 32 Td (" . self::txt("La Direction des Études") . ") Tj ET\n";

        $pages[] = $s;

        // Construction des objets PDF
        $objs = [];
        $addObj = static function (string $corps) use (&$objs): int {
            $objs[] = $corps;
            return count($objs);
        };

        $idFont1 = $addObj("<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>");
        $idFont2 = $addObj("<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>");
        $idLogo = null;
        if ($logo) {
            $filter = $logo['compressed'] ? '/Filter /FlateDecode ' : '';
            $stream = $logo['data'];
            $idLogo = $addObj("<< /Type /XObject /Subtype /Image /Width {$logo['w']} /Height {$logo['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 {$filter}/Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream");
        }

        $resFont = "/Font << /F1 {$idFont1} 0 R /F2 {$idFont2} 0 R >>";
        $resImg = $idLogo ? " /XObject << /Im1 {$idLogo} 0 R >>" : "";

        $pageIds = [];
        $pagesNodeIdPlaceholder = count($objs) + 1 + count($pages) * 2;
        foreach ($pages as $content) {
            $idContent = $addObj("<< /Length " . strlen($content) . " >>\nstream\n{$content}\nendstream");
            $idPage = $addObj("<< /Type /Page /Parent {$pagesNodeIdPlaceholder} 0 R /MediaBox [0 0 " . self::PAGE_W . " " . self::PAGE_H . "] /Resources << {$resFont}{$resImg} >> /Contents {$idContent} 0 R >>");
            $pageIds[] = $idPage;
        }

        $kids = implode(' ', array_map(fn($id) => "{$id} 0 R", $pageIds));
        $idPages = $addObj("<< /Type /Pages /Kids [{$kids}] /Count " . count($pageIds) . " >>");
        $idCatalog = $addObj("<< /Type /Catalog /Pages {$idPages} 0 R >>");

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objs as $i => $obj) {
            $offsets[$i + 1] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n{$obj}\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objs); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root {$idCatalog} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";
        return $pdf;
    }
}
