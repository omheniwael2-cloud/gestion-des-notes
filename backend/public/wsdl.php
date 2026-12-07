<?php
require_once __DIR__ . '/../core/SoapOperations.php';

$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$schema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$adresse = xmlspecialchars($schema . '://' . $host . '/soap.php');

function xmlspecialchars(string $valeur): string {
    return htmlspecialchars($valeur, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

$operations = SoapOperations::toutes();
$types = '';
$Messages = '';
$portType = '';
$binding = '';

$types .= '    <xsd:element name="jeton" type="xsd:string"/>' . "\n";
$types .= '    <xsd:element name="ErreurSOAP">' . "\n"
        . '      <xsd:complexType><xsd:sequence>' . "\n"
        . '        <xsd:element name="erreur" type="xsd:string"/>' . "\n"
        . '        <xsd:element name="champ" type="xsd:string" minOccurs="0"/>' . "\n"
        . '        <xsd:element name="code" type="xsd:int"/>' . "\n"
        . '      </xsd:sequence></xsd:complexType>' . "\n"
        . '    </xsd:element>' . "\n";

foreach ($operations as $operation => $definition) {
    $types .= '    <xsd:element name="' . $operation . '">' . "\n"
            . '      <xsd:complexType><xsd:sequence>' . "\n";
    $optionnels = $definition['optional'] ?? [];
    foreach ($definition['params'] as $nom => $type) {
        $min = in_array($nom, $optionnels, true) ? '0' : '1';
        $types .= '        <xsd:element name="' . $nom . '" type="' . $type . '" minOccurs="' . $min . '"/>' . "\n";
    }
    $types .= '      </xsd:sequence></xsd:complexType>' . "\n"
            . '    </xsd:element>' . "\n"
            . '    <xsd:element name="' . $operation . 'Response">' . "\n"
            . '      <xsd:complexType><xsd:sequence>' . "\n"
            . '        <xsd:element name="resultat" type="xsd:anyType" minOccurs="0"/>' . "\n"
            . '      </xsd:sequence></xsd:complexType>' . "\n"
            . '    </xsd:element>' . "\n";

    $Messages .= '  <message name="' . $operation . 'Input"><part name="parameters" element="tns:' . $operation . '"/></message>' . "\n"
              . '  <message name="' . $operation . 'Output"><part name="parameters" element="tns:' . $operation . 'Response"/></message>' . "\n";

    $portType .= '    <operation name="' . $operation . '">' . "\n"
               . '      <input message="tns:' . $operation . 'Input"/>' . "\n"
               . '      <output message="tns:' . $operation . 'Output"/>' . "\n"
               . '      <fault name="ErreurSOAP" message="tns:ErreurSOAPMessage"/>' . "\n"
               . '    </operation>' . "\n";

    $binding .= '    <operation name="' . $operation . '">' . "\n"
              . '      <soap:operation soapAction="urn:gestion-notes#' . $operation . '" style="document"/>' . "\n"
              . '      <input>' . "\n"
              . '        <soap:header message="tns:JetonHeader" part="jeton" use="literal"/>' . "\n"
              . '        <soap:body use="literal"/>' . "\n"
              . '      </input>' . "\n"
              . '      <output><soap:body use="literal"/></output>' . "\n"
              . '      <fault name="ErreurSOAP"><soap:fault name="ErreurSOAP" use="literal"/></fault>' . "\n"
              . '    </operation>' . "\n";
}

header('Content-Type: text/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<definitions xmlns="http://schemas.xmlsoap.org/wsdl/"
             xmlns:soap="http://schemas.xmlsoap.org/wsdl/soap/"
             xmlns:xsd="http://www.w3.org/2001/XMLSchema"
             xmlns:tns="urn:gestion-notes"
             targetNamespace="urn:gestion-notes"
             name="GestionNotes">
  <types>
    <xsd:schema targetNamespace="urn:gestion-notes" elementFormDefault="qualified">
<?php echo $types; ?>
    </xsd:schema>
  </types>
  <message name="JetonHeader"><part name="jeton" element="tns:jeton"/></message>
  <message name="ErreurSOAPMessage"><part name="fault" element="tns:ErreurSOAP"/></message>
<?php echo $Messages; ?>
  <portType name="GestionNotesPortType">
<?php echo $portType; ?>
  </portType>
  <binding name="GestionNotesBinding" type="tns:GestionNotesPortType">
    <soap:binding style="document" transport="http://schemas.xmlsoap.org/soap/http"/>
<?php echo $binding; ?>
  </binding>
  <service name="GestionNotesService">
    <port name="GestionNotesPort" binding="tns:GestionNotesBinding">
      <soap:address location="<?php echo $adresse; ?>"/>
    </port>
  </service>
</definitions>