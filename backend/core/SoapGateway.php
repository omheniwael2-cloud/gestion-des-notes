<?php
require_once __DIR__ . '/Env.php';
require_once __DIR__ . '/Response.php';
require_once __DIR__ . '/Routeur.php';
require_once __DIR__ . '/ReponseTerminee.php';
require_once __DIR__ . '/SoapOperations.php';

class SoapGateway {
    private const NS  = 'urn:gestion-notes';
    private const ENV = 'http://schemas.xmlsoap.org/soap/envelope/';
    private const XSI = 'http://www.w3.org/2001/XMLSchema-instance';
    private const XSD = 'http://www.w3.org/2001/XMLSchema';

    public static function traiter(): void {
        $brut = file_get_contents('php://input');
        $dom  = new DOMDocument();
        $ancien = libxml_use_internal_errors(true);
        $charge = $brut !== false && $dom->loadXML($brut, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($ancien);

        if (!$charge) self::fault('Enveloppe SOAP invalide', 400);

        $enveloppe = $dom->documentElement;
        if (!$enveloppe || $enveloppe->localName !== 'Envelope' || $enveloppe->namespaceURI !== self::ENV) {
            self::fault('Enveloppe SOAP invalide', 400);
        }

        $corps = self::premierElement($enveloppe, 'Body', self::ENV);
        if (!$corps) self::fault('Élément Body SOAP absent', 400);

        $requete = self::premierElement($corps);
        if (!$requete) self::fault('Opération SOAP absent', 400);

        $operation = $requete->localName;
        $definitions = SoapOperations::toutes();
        if (!isset($definitions[$operation])) {
            self::fault("Opération SOAP inconnue : $operation", 404);
        }
        $definition = $definitions[$operation];
        $action = trim((string)($_SERVER['HTTP_SOAPACTION'] ?? ''), '"');
        if ($action !== '' && stripos($action, '#' . $operation) === false && strcasecmp($action, $operation) !== 0) {
            self::fault("SOAPAction incorrect pour $operation", 400);
        }

        self::appliquerJeton($enveloppe);
        $parametres = self::lireParametres($requete);
        $optionnels = $definition['optional'] ?? [];
        foreach ($definition['params'] as $cle => $type) {
            if (!in_array($cle, $optionnels, true) && (!array_key_exists($cle, $parametres) || $parametres[$cle] === '')) {
                self::fault("Paramètre SOAP manquant : $cle", 400);
            }
        }

        $parts = $definition['parts'];
        foreach ($parts as &$part) {
            if (!preg_match('/^\{(\w+)\}$/', $part, $m)) continue;
            $cle = $m[1];
            if (!array_key_exists($cle, $parametres) || $parametres[$cle] === '') {
                self::fault("Paramètre SOAP manquant : $cle", 400);
            }
            $part = (string)$parametres[$cle];
            unset($parametres[$cle]);
        }
        unset($part);

        $_GET = $definition['query'] ? $parametres : [];
        $corpsRequete = $definition['query'] ? [] : $parametres;
        $_SERVER['REQUEST_METHOD'] = $definition['method'];

        try {
            dispatcher($definition['method'], $parts, $corpsRequete);
        } catch (ReponseTerminee $reponse) {
            if ($reponse->statut >= 400) {
                $donnees = is_array($reponse->donnees) ? $reponse->donnees : [];
                self::fault((string)($donnees['erreur'] ?? 'Erreur'), $reponse->statut, $donnees['champ'] ?? null);
            }
            self::succes($operation, $reponse->donnees);
        } catch (Throwable $e) {
            error_log((string)$e);
            self::fault('Erreur serveur (détails dans la console du serveur PHP)', 500);
        }
    }

    private static function premierElement(DOMNode $parent, ?string $nom = null, ?string $ns = null): ?DOMElement {
        foreach ($parent->childNodes as $noeud) {
            if (!$noeud instanceof DOMElement) continue;
            if ($nom !== null && $noeud->localName !== $nom) continue;
            if ($ns !== null && $noeud->namespaceURI !== $ns) continue;
            return $noeud;
        }
        return null;
    }

    private static function appliquerJeton(DOMElement $enveloppe): void {
        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        $header = self::premierElement($enveloppe, 'Header', self::ENV);
        if (!$header) return;
        foreach ($header->childNodes as $noeud) {
            if ($noeud instanceof DOMElement && $noeud->localName === 'jeton') {
                $jeton = trim($noeud->textContent);
                if ($jeton !== '') $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $jeton;
            }
        }
    }

    private static function lireParametres(DOMElement $requete): array {
        $parametres = [];
        foreach ($requete->childNodes as $noeud) {
            if ($noeud instanceof DOMElement) $parametres[$noeud->localName] = $noeud->textContent;
        }
        return $parametres;
    }

    private static function succes(string $operation, $donnees): void {
        http_response_code(200);
        header('Content-Type: text/xml; charset=UTF-8');
        $doc = new DOMDocument('1.0', 'UTF-8');
        $enveloppe = self::nouvelleEnveloppe($doc);
        $corps = $doc->createElementNS(self::ENV, 'SOAP-ENV:Body');
        $enveloppe->appendChild($corps);

        $reponse = $doc->createElementNS(self::NS, 'ns:' . $operation . 'Response');
        $corps->appendChild($reponse);
        $resultat = $doc->createElementNS(self::NS, 'ns:resultat');
        $reponse->appendChild($resultat);
        self::ecrireValeur($doc, $resultat, $donnees);
        echo $doc->saveXML();
        exit;
    }

    private static function nouvelleEnveloppe(DOMDocument $doc): DOMElement {
        $enveloppe = $doc->createElementNS(self::ENV, 'SOAP-ENV:Envelope');
        $enveloppe->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ns', self::NS);
        $enveloppe->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', self::XSI);
        $enveloppe->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsd', self::XSD);
        $doc->appendChild($enveloppe);
        return $enveloppe;
    }

    private static function ecrireValeur(DOMDocument $doc, DOMElement $element, $valeur): void {
        if (is_object($valeur)) $valeur = get_object_vars($valeur);

        if (is_array($valeur)) {
            if (array_is_list($valeur)) {
                $element->setAttribute('array', 'true');
                foreach ($valeur as $item) {
                    $noeud = $doc->createElementNS(self::NS, 'ns:item');
                    $element->appendChild($noeud);
                    self::ecrireValeur($doc, $noeud, $item);
                }
            } else {
                foreach ($valeur as $cle => $item) {
                    $nom = preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/', (string)$cle) ? (string)$cle : 'element';
                    $noeud = $doc->createElementNS(self::NS, 'ns:' . $nom);
                    $element->appendChild($noeud);
                    self::ecrireValeur($doc, $noeud, $item);
                }
            }
            return;
        }

        if ($valeur === null) {
            $element->setAttributeNS(self::XSI, 'xsi:nil', 'true');
            return;
        }
        if (is_bool($valeur)) {
            $element->setAttributeNS(self::XSI, 'xsi:type', 'xsd:boolean');
            $element->appendChild($doc->createTextNode($valeur ? 'true' : 'false'));
            return;
        }
        if (is_int($valeur)) {
            $element->setAttributeNS(self::XSI, 'xsi:type', 'xsd:int');
        } elseif (is_float($valeur)) {
            $element->setAttributeNS(self::XSI, 'xsi:type', 'xsd:decimal');
        } else {
            $element->setAttributeNS(self::XSI, 'xsi:type', 'xsd:string');
        }
        $element->appendChild($doc->createTextNode((string)$valeur));
    }

    public static function fault(string $message, int $statut = 500, ?string $champ = null): void {
        http_response_code($statut);
        header('Content-Type: text/xml; charset=UTF-8');
        $doc = new DOMDocument('1.0', 'UTF-8');
        $enveloppe = self::nouvelleEnveloppe($doc);
        $corps = $doc->createElementNS(self::ENV, 'SOAP-ENV:Body');
        $enveloppe->appendChild($corps);

        $fault = $doc->createElementNS(self::ENV, 'SOAP-ENV:Fault');
        $corps->appendChild($fault);
        $faultcode = $doc->createElement('faultcode');
        $faultcode->appendChild($doc->createTextNode($statut >= 500 ? 'SOAP-ENV:Server' : 'SOAP-ENV:Client'));
        $fault->appendChild($faultcode);
        $faultstring = $doc->createElement('faultstring');
        $faultstring->appendChild($doc->createTextNode($message));
        $fault->appendChild($faultstring);
        $detail = $doc->createElement('detail');
        $fault->appendChild($detail);
        $erreur = $doc->createElementNS(self::NS, 'ns:ErreurSOAP');
        $detail->appendChild($erreur);
        foreach (['erreur' => $message, 'champ' => $champ, 'code' => (string)$statut] as $cle => $valeur) {
            if ($valeur === null || $valeur === '') continue;
            $noeud = $doc->createElementNS(self::NS, 'ns:' . $cle);
            $noeud->appendChild($doc->createTextNode((string)$valeur));
            $erreur->appendChild($noeud);
        }
        echo $doc->saveXML();
        exit;
    }
}
