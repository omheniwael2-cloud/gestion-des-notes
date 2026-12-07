<?php
$base = rtrim(getenv('TEST_BASE_URL') ?: 'http://localhost:8000', '/');
$endpoint = $base . '/soap.php';
$resultats = [];

function verifier(string $nom, bool $ok, string $detail = ''): void {
    global $resultats;
    $resultats[] = [$nom, $ok, $detail];
    echo ($ok ? '[OK]   ' : '[FAIL] ') . $nom . ($detail !== '' && !$ok ? ' — ' . $detail : '') . PHP_EOL;
}

function xmlValeur(DOMElement $noeud) {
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
        if ($liste) return array_map('xmlValeur', $enfants);
        $assoc = [];
        foreach ($enfants as $enfant) $assoc[$enfant->localName] = xmlValeur($enfant);
        return $assoc;
    }
    $type = $noeud->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'type');
    $texte = $noeud->textContent;
    if ($type === 'xsd:boolean') return $texte === 'true';
    if ($type === 'xsd:int') return (int)$texte;
    if ($type === 'xsd:decimal') return (float)$texte;
    return $texte;
}

function parserReponse(string $xml, int $statut): array {
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    if (!@$doc->loadXML($xml)) return ['http' => $statut, 'donnees' => null, 'fault' => 'Réponse XML invalide'];
    $fault = null;
    foreach ($doc->getElementsByTagName('faultstring') as $noeud) { $fault = $noeud->textContent; break; }
    $donnees = null;
    foreach ($doc->getElementsByTagName('resultat') as $noeud) { $donnees = xmlValeur($noeud); break; }
    return ['http' => $statut, 'donnees' => $donnees, 'fault' => $fault];
}

function requete(string $url, ?string $xml = null, ?string $action = null): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($xml !== null) {
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $xml,
            CURLOPT_HTTPHEADER => [
                'Content-Type: text/xml; charset=UTF-8',
                'SOAPAction: "' . $action . '"',
                'Content-Length: ' . strlen($xml),
            ],
        ]);
    }
    $brut = curl_exec($ch);
    if ($brut === false) {
        $erreur = curl_error($ch);
        curl_close($ch);
        return [0, '', $erreur];
    }
    $statut = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $taille = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [$statut, substr($brut, $taille), ''];
}

function soap(string $operation, array $parametres = [], ?string $jeton = null, ?string $action = null): array {
    global $endpoint;
    $xml = '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns="urn:gestion-notes"><soap:Header>';
    if ($jeton !== null) $xml .= '<ns:jeton>' . htmlspecialchars($jeton, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</ns:jeton>';
    $xml .= '</soap:Header><soap:Body><ns:' . $operation . '>';
    foreach ($parametres as $cle => $valeur) {
        if ($valeur === null || $valeur === '') continue;
        $xml .= '<ns:' . $cle . '>' . htmlspecialchars((string)$valeur, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</ns:' . $cle . '>';
    }
    $xml .= '</ns:' . $operation . '></soap:Body></soap:Envelope>';
    [$statut, $corps] = requete($endpoint, $xml, $action ?? "urn:gestion-notes#$operation");
    return parserReponse($corps, $statut);
}

echo "Tests SOAP — $base" . PHP_EOL;

[, $wsdl] = requete($base . '/wsdl.php');
verifier('WSDL accessible', strpos($wsdl, 'name="GestionNotes"') !== false);
verifier('WSDL paramètres requis', strpos($wsdl, 'name="email" type="xsd:string" minOccurs="1"') !== false);

$login = soap('Login', ['role' => 'etudiant', 'email' => 'amira.bensalah@example.com', 'password' => 'Demo1234']);
$tokenEtu = $login['donnees']['token'] ?? null;
verifier('Connexion étudiant', $login['fault'] === null && is_string($tokenEtu) && $login['donnees']['utilisateur']['role'] === 'etudiant', $login['fault'] ?? '');
$idEtu = $login['donnees']['utilisateur']['id'] ?? null;

$me = soap('Me', [], $tokenEtu);
verifier('Session Me', $me['fault'] === null && ($me['donnees']['utilisateur']['id'] ?? null) === $idEtu, $me['fault'] ?? '');

$moyenne = soap('MoyenneEtudiant', ['id' => $idEtu], $tokenEtu);
verifier('Moyenne étudiant', $moyenne['fault'] === null && isset($moyenne['donnees']['moyenne']), $moyenne['fault'] ?? '');

$notes = soap('NotesEtudiant', ['id' => $idEtu], $tokenEtu);
verifier('Notes étudiant', $notes['fault'] === null && is_array($notes['donnees'] ?? null), $notes['fault'] ?? '');

$loginAdmin = soap('Login', ['role' => 'admin', 'email' => 'admin@example.com', 'password' => 'Demo1234']);
$tokenAdmin = $loginAdmin['donnees']['token'] ?? null;
verifier('Connexion administrateur', $loginAdmin['fault'] === null && is_string($tokenAdmin), $loginAdmin['fault'] ?? '');

$etudiants = soap('ListerEtudiants', [], $tokenAdmin);
verifier('Liste étudiants', $etudiants['fault'] === null && count($etudiants['donnees'] ?? []) > 0, $etudiants['fault'] ?? '');

$matieres = soap('ListerMatieres', [], $tokenAdmin);
$listeMatieres = $matieres['donnees'] ?? [];
verifier('Liste matières', $matieres['fault'] === null && count($listeMatieres) > 0, $matieres['fault'] ?? '');

$enseignants = soap('ListerEnseignants', [], $tokenAdmin);
verifier('Liste enseignants', $enseignants['fault'] === null && count($enseignants['donnees'] ?? []) > 0, $enseignants['fault'] ?? '');

if (count($listeMatieres) > 0) {
    $grille = soap('NotesParMatiere', ['idMatiere' => $listeMatieres[0]['id']], $tokenAdmin);
    verifier('Grille de saisie', $grille['fault'] === null && isset($grille['donnees']['etudiants']), $grille['fault'] ?? '');
    verifier('Identifiants de notes exposés', $grille['fault'] === null && isset($grille['donnees']['etudiants'][0]['ids']), $grille['fault'] ?? '');
}

$oubli = soap('MotDePasseOubli', ['role' => 'etudiant', 'email' => 'amira.bensalah@example.com', 'cin' => '11000001']);
verifier('Demande de réinitialisation', $oubli['fault'] === null && (isset($oubli['donnees']['message']) || isset($oubli['donnees']['code_dev'])), $oubli['fault'] ?? '');

$codeAncien = $oubli['donnees']['code_dev'] ?? null;
$oubli2 = soap('MotDePasseOubli', ['role' => 'etudiant', 'email' => 'amira.bensalah@example.com', 'cin' => '11000001']);
$codeNouveau = $oubli2['donnees']['code_dev'] ?? null;
if ($codeAncien !== null && $codeNouveau !== null && $codeAncien !== $codeNouveau) {
    $ancienCode = soap('ReinitialiserMotDePasse', [
        'role' => 'etudiant', 'email' => 'amira.bensalah@example.com', 'cin' => '11000001',
        'code' => $codeAncien, 'password' => 'Nouveau1234',
    ]);
    verifier('Ancien code de reset invalidé', $ancienCode['fault'] !== null && $ancienCode['http'] === 400, $ancienCode['fault'] ?? 'status ' . $ancienCode['http']);
}

$manquant = soap('Login', ['role' => 'etudiant']);
verifier('Paramètre requis absent rejeté', $manquant['fault'] !== null && $manquant['http'] === 400, $manquant['fault'] ?? 'status ' . $manquant['http']);

$action = soap('Login', ['role' => 'etudiant', 'email' => 'amira.bensalah@example.com', 'password' => 'Demo1234'], null, 'urn:gestion-notes#Me');
verifier('SOAPAction incorrect rejeté', $action['fault'] !== null && $action['http'] === 400, $action['fault'] ?? 'status ' . $action['http']);

$invalide = soap('Me', [], 'jeton-invalide');
verifier('Jeton invalide rejeté', $invalide['fault'] !== null && $invalide['http'] === 401, $invalide['fault'] ?? 'status ' . $invalide['http']);

$profil = soap('ModifierProfil', [
    'nom' => 'Test', 'prenom' => 'Test', 'email' => 'invalide', 'cin' => '12345678',
], $tokenEtu);
verifier('Validation profil sans mutation', $profil['fault'] !== null && $profil['http'] === 400, $profil['fault'] ?? 'status ' . $profil['http']);

$introuvable = soap('DetailEtudiant', ['id' => 999999], $tokenAdmin);
verifier('Étudiant introuvable', $introuvable['fault'] !== null && $introuvable['http'] === 404, $introuvable['fault'] ?? 'status ' . $introuvable['http']);

$echoues = array_filter($resultats, fn($r) => !$r[1]);
echo PHP_EOL . count($resultats) . ' test(s), ' . count($echoues) . ' échec(s).' . PHP_EOL;
exit(count($echoues) === 0 ? 0 : 1);
