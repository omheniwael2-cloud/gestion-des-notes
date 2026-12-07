<?php
// Suite de tests complète pour les modules v5 (Bulletins, PDF A4, Absences, Académique, Statistiques, Notifications, Sécurité/Audit, Permissions)
// À exécuter sur une copie isolée de la base pour les mutations.
$base = rtrim(getenv('TEST_BASE_URL') ?: 'http://127.0.0.1:8010', '/');
$endpoint = $base . '/soap.php';
$resultats = [];

function verif(string $nom, bool $ok, string $detail = ''): void {
    global $resultats;
    $resultats[] = [$nom, $ok, $detail];
    echo ($ok ? '[OK]   ' : '[FAIL] ') . $nom . ($detail !== '' && !$ok ? ' — ' . $detail : '') . PHP_EOL;
}

function xmlVal(DOMElement $noeud) {
    $nil = $noeud->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'nil');
    if ($nil === 'true' || $nil === '1') return null;
    $enfants = [];
    foreach ($noeud->childNodes as $enfant) {
        if ($enfant instanceof DOMElement) $enfants[] = $enfant;
    }
    if (count($enfants) > 0) {
        $liste = true;
        foreach ($enfants as $enfant) {
            if ($enfant->localName !== 'item') { $liste = false; break; }
        }
        if ($liste) return array_map('xmlVal', $enfants);
        $assoc = [];
        foreach ($enfants as $enfant) $assoc[$enfant->localName] = xmlVal($enfant);
        return $assoc;
    }
    $type = $noeud->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'type');
    $texte = $noeud->textContent;
    if ($type === 'xsd:boolean') return $texte === 'true';
    if ($type === 'xsd:int') return (int)$texte;
    if ($type === 'xsd:decimal') return (float)$texte;
    return $texte;
}

function soapCall(string $operation, array $parametres = [], ?string $jeton = null): array {
    global $endpoint;
    $xml = '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns="urn:gestion-notes"><soap:Header>';
    if ($jeton !== null) $xml .= '<ns:jeton>' . htmlspecialchars($jeton, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</ns:jeton>';
    $xml .= '</soap:Header><soap:Body><ns:' . $operation . '>';
    foreach ($parametres as $cle => $valeur) {
        if ($valeur === null || $valeur === '') continue;
        $xml .= '<ns:' . $cle . '>' . htmlspecialchars((string)$valeur, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</ns:' . $cle . '>';
    }
    $xml .= '</ns:' . $operation . '></soap:Body></soap:Envelope>';

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $xml,
        CURLOPT_HTTPHEADER => [
            'Content-Type: text/xml; charset=UTF-8',
            'SOAPAction: "urn:gestion-notes#' . $operation . '"',
            'Content-Length: ' . strlen($xml),
        ],
    ]);
    $brut = curl_exec($ch);
    $statut = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $taille = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $corps = substr((string)$brut, $taille);

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    if (!@$doc->loadXML($corps)) return ['http' => $statut, 'donnees' => null, 'fault' => 'XML invalide'];
    $fault = null;
    foreach ($doc->getElementsByTagName('faultstring') as $n) { $fault = $n->textContent; break; }
    $donnees = null;
    foreach ($doc->getElementsByTagName('resultat') as $n) { $donnees = xmlVal($n); break; }
    return ['http' => $statut, 'donnees' => $donnees, 'fault' => $fault];
}

echo "Tests complets SOAP v5 — $base" . PHP_EOL;

// 1. WSDL expose les nouvelles opérations
$wsdl = @file_get_contents($base . '/wsdl.php') ?: '';
verif('WSDL expose GenererBulletin & ListerAbsences & StatistiquesGlobales',
    strpos($wsdl, 'name="GenererBulletin"') !== false
    && strpos($wsdl, 'name="ListerAbsences"') !== false
    && strpos($wsdl, 'name="StatistiquesGlobales"') !== false);

// 2. Connexion des 3 rôles
$loginAdmin = soapCall('Login', ['role' => 'admin', 'email' => 'admin@example.com', 'password' => getenv('TEST_ADMIN_PASS') ?: 'Demo1234']);
$tokAdmin = $loginAdmin['donnees']['token'] ?? null;
verif('Connexion Admin', $loginAdmin['fault'] === null && is_string($tokAdmin), $loginAdmin['fault'] ?? '');

$loginEns = soapCall('Login', ['role' => 'enseignant', 'email' => 'enseignant@example.com', 'password' => 'Demo1234']);
$tokEns = $loginEns['donnees']['token'] ?? null;
verif('Connexion Enseignant', $loginEns['fault'] === null && is_string($tokEns), $loginEns['fault'] ?? '');

$loginEtu = soapCall('Login', ['role' => 'etudiant', 'email' => 'amira.bensalah@example.com', 'password' => 'Demo1234']);
$tokEtu = $loginEtu['donnees']['token'] ?? null;
$idEtu = $loginEtu['donnees']['utilisateur']['id'] ?? 1;
verif('Connexion Étudiant', $loginEtu['fault'] === null && is_string($tokEtu), $loginEtu['fault'] ?? '');

// 3. Gestion académique
$annees = soapCall('ListerAnnees', [], $tokAdmin);
verif('ListerAnnees retourne année courante', $annees['fault'] === null && count($annees['donnees'] ?? []) >= 1);
$anneeId = $annees['donnees'][0]['id'] ?? 1;

$grp = soapCall('CreerGroupe', ['nom' => 'G-Test', 'niveau' => '1SI', 'annee_id' => $anneeId], $tokAdmin);
verif('CreerGroupe 1SI', $grp['fault'] === null && ($grp['donnees']['nom'] ?? '') === 'G-Test', $grp['fault'] ?? '');

$aff = soapCall('ListerAffectations', [], $tokAdmin);
verif('ListerAffectations contient enseignants existants', $aff['fault'] === null && count($aff['donnees'] ?? []) >= 3);

$ins = soapCall('ListerInscriptions', ['classe' => '1SI'], $tokAdmin);
verif('ListerInscriptions 1SI', $ins['fault'] === null && count($ins['donnees'] ?? []) >= 3);

// 4. Bulletins universitaires : aperçu, refus publication incomplète, génération complète, publication, PDF A4, permissions
$apercuIncomplet = soapCall('ApercuBulletin', ['id_etudiant' => $idEtu, 'semestre' => 1, 'annee_id' => $anneeId], $tokAdmin);
verif('ApercuBulletin S1 Amira détecte note manquante',
    $apercuIncomplet['fault'] === null && ($apercuIncomplet['donnees']['est_complet'] ?? true) === false,
    $apercuIncomplet['fault'] ?? '');

$genIncomplet = soapCall('GenererBulletin', ['id_etudiant' => $idEtu, 'semestre' => 1, 'annee_id' => $anneeId], $tokAdmin);
$idBulIncomplet = $genIncomplet['donnees']['id'] ?? null;
verif('GenererBulletin brouillon incomplet S1', $genIncomplet['fault'] === null && $idBulIncomplet !== null);

$pubRefus = soapCall('PublierBulletin', ['id' => $idBulIncomplet], $tokAdmin);
verif('PublierBulletin refuse un bulletin incomplet (400)', $pubRefus['fault'] !== null && $pubRefus['http'] === 400);

$genComplet = soapCall('GenererBulletin', ['id_etudiant' => $idEtu, 'semestre' => 2, 'annee_id' => $anneeId], $tokAdmin);
$idBulComplet = $genComplet['donnees']['id'] ?? null;
verif('GenererBulletin S2 complet Amira',
    $genComplet['fault'] === null && ($genComplet['donnees']['est_complet'] ?? false) === true && ($genComplet['donnees']['moyenne_generale'] ?? 0) > 0,
    $genComplet['fault'] ?? '');

// Étudiant ne peut pas voir un brouillon avant publication
$etuBrouillon = soapCall('DetailBulletin', ['id' => $idBulComplet], $tokEtu);
verif('Sécurité : étudiant bloqué sur bulletin brouillon (403)', $etuBrouillon['fault'] !== null && $etuBrouillon['http'] === 403);

// Publication par admin
$pubOk = soapCall('PublierBulletin', ['id' => $idBulComplet], $tokAdmin);
verif('PublierBulletin S2 complet réussit', $pubOk['fault'] === null && ($pubOk['donnees']['statut_publication'] ?? '') === 'publie', $pubOk['fault'] ?? '');

// Étudiant consulte et télécharge son PDF A4
$etuListBul = soapCall('ListerBulletins', [], $tokEtu);
verif('Étudiant liste ses bulletins publiés', $etuListBul['fault'] === null && is_array($etuListBul['donnees'] ?? null) && count($etuListBul['donnees']) >= 1);

$pdf = soapCall('TelechargerBulletinPdf', ['id' => $idBulComplet], $tokEtu);
$pdfBytes = base64_decode((string)($pdf['donnees']['base64'] ?? ''), true);
verif('TelechargerBulletinPdf produit un vrai PDF (%PDF-1.4)',
    $pdf['fault'] === null && is_string($pdfBytes) && strncmp($pdfBytes, '%PDF-1.4', 8) === 0,
    $pdf['fault'] ?? '');

// Enseignant interdit de publier/lister bulletins
$ensRefusBul = soapCall('ListerBulletins', [], $tokEns);
verif('Sécurité : enseignant bloqué sur ListerBulletins (403)', $ensRefusBul['fault'] !== null && $ensRefusBul['http'] === 403);

// 5. Absences : enseignant crée pour sa matière (SOA 3SI, id_matiere=50, étudiant Nour Bouzid #7), refusé sur autre matière
$matieresEns = soapCall('ListerMatieres', [], $tokEns);
$idMatEns = $matieresEns['donnees'][0]['id'] ?? 50;
$etusEns = soapCall('ListerEtudiants', [], $tokEns);
$idEtu3SI = $etusEns['donnees'][0]['id'] ?? 7;

$absCreer = soapCall('CreerAbsence', [
    'id_etudiant' => $idEtu3SI, 'id_matiere' => $idMatEns,
    'date_seance' => '2026-12-05', 'seance' => '08:30 - 10:00',
    'duree_heures' => '1.5', 'type_seance' => 'Cours', 'motif' => 'Test absence',
], $tokEns);
$idAbs = $absCreer['donnees']['id'] ?? null;
verif('Enseignant déclare une absence pour sa matière', $absCreer['fault'] === null && $idAbs !== null, $absCreer['fault'] ?? '');

// Enseignant refusé sur étudiant d'une autre classe / matière
$absRefus = soapCall('CreerAbsence', [
    'id_etudiant' => $idEtu, 'id_matiere' => 1, 'date_seance' => '2026-12-05',
], $tokEns);
verif('Sécurité : enseignant bloqué sur autre matière (403)', $absRefus['fault'] !== null && $absRefus['http'] === 403);

// Absence pour Amira créée par admin puis justifiée par Amira et validée par admin
$absAmira = soapCall('CreerAbsence', [
    'id_etudiant' => $idEtu, 'id_matiere' => 1, 'date_seance' => '2026-12-04',
    'seance' => '10:15 - 11:45', 'duree_heures' => '1.5', 'type_seance' => 'TD',
], $tokAdmin);
$idAbsAmira = $absAmira['donnees']['id'] ?? null;
verif('Admin enregistre une absence pour Amira', $absAmira['fault'] === null && $idAbsAmira !== null, $absAmira['fault'] ?? '');

$justif = soapCall('JustifierAbsence', [
    'id' => $idAbsAmira,
    'justification_texte' => 'Certificat médical test',
    'justificatif_nom' => 'certificat.pdf',
    'justificatif_mime' => 'application/pdf',
    'justificatif_contenu' => base64_encode('%PDF-1.4 test'),
], $tokEtu);
verif('Étudiant dépose un justificatif', $justif['fault'] === null && ($justif['donnees']['statut_justificatif'] ?? '') === 'en_attente', $justif['fault'] ?? '');

$statuer = soapCall('StatuerJustificatif', [
    'id' => $idAbsAmira, 'statut' => 'validee', 'decision_admin_note' => 'Certificat conforme',
], $tokAdmin);
verif('Admin valide le justificatif', $statuer['fault'] === null && ($statuer['donnees']['statut_justificatif'] ?? '') === 'validee', $statuer['fault'] ?? '');

// 6. Statistiques pour les 3 rôles
$stAdm = soapCall('StatistiquesGlobales', [], $tokAdmin);
verif('StatistiquesGlobales Admin', $stAdm['fault'] === null && ($stAdm['donnees']['totaux']['etudiants'] ?? 0) >= 9 && count($stAdm['donnees']['par_classe'] ?? []) === 3);

$stEns = soapCall('StatistiquesGlobales', [], $tokEns);
verif('StatistiquesGlobales Enseignant', $stEns['fault'] === null && ($stEns['donnees']['role'] ?? '') === 'enseignant');

$stEtu = soapCall('StatistiquesGlobales', [], $tokEtu);
verif('StatistiquesGlobales Étudiant', $stEtu['fault'] === null && ($stEtu['donnees']['moyenne_generale'] ?? 0) > 0);

// 7. Notifications & Annonce administrative
$ann = soapCall('CreerAnnonce', ['cible' => '1SI', 'message' => 'Réunion pédagogique SI1 demain à 10h'], $tokAdmin);
verif('CreerAnnonce admin ciblée 1SI', $ann['fault'] === null && ($ann['donnees']['destinataires'] ?? 0) >= 1, $ann['fault'] ?? '');

$notifsEtu = soapCall('ListerNotifications', ['limit' => 20], $tokEtu);
verif('Étudiant reçoit notifications (bulletin + absence + annonce)',
    $notifsEtu['fault'] === null && ($notifsEtu['donnees']['non_lues'] ?? 0) >= 1);

// 8. Traçabilité notes + journal d'audit + sauvegarde
$noteMod = soapCall('CreerNote', ['id_etudiant' => $idEtu3SI, 'id_matiere' => $idMatEns, 'type' => 'DS', 'valeur' => '15.5'], $tokEns);
verif('Modification note par enseignant', $noteMod['fault'] === null, $noteMod['fault'] ?? '');

$histNotes = soapCall('HistoriqueNotes', ['id_etudiant' => $idEtu3SI], $tokAdmin);
verif('HistoriqueNotes trace la modification', $histNotes['fault'] === null && count($histNotes['donnees'] ?? []) >= 1);

$journal = soapCall('JournalAudit', [], $tokAdmin);
verif('JournalAudit enregistre les opérations admin', $journal['fault'] === null && count($journal['donnees'] ?? []) >= 3);

// Étudiant bloqué sur sécurité/audit
$etuSec = soapCall('JournalAudit', [], $tokEtu);
verif('Sécurité : étudiant bloqué sur JournalAudit (403)', $etuSec['fault'] !== null && $etuSec['http'] === 403);

$echoues = array_filter($resultats, fn($r) => !$r[1]);
echo PHP_EOL . count($resultats) . ' test(s), ' . count($echoues) . ' échec(s).' . PHP_EOL;
exit(count($echoues) === 0 ? 0 : 1);
