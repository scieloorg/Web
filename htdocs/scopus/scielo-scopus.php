<?php
require_once dirname(__DIR__) . '/wxis_runner.php';

header('Content-Type: application/xml; charset=ISO-8859-1');

function scopus_error($status, $message)
{
    http_response_code($status);
    echo '<error>' . $message . '</error>';
    exit;
}

$input = array_merge($_GET, $_POST);
$prefix = 'S';
foreach (array('issn' => '/^[0-9]{4}-[0-9]{3}[0-9Xx]$/D', 'ano' => '/^(?:[0-9]{4})?$/D',
    'volume' => '/^[0-9]{0,4}$/D', 'number' => '/^[0-9]{0,5}$/D') as $name => $pattern) {
    $value = $input[$name] ?? '';
    if (!is_string($value) || !preg_match($pattern, $value)) {
        scopus_error(400, 'Invalid bibliographic identifier.');
    }
    $prefix .= strtoupper($value);
}

// Preserve the namespaces and element order expected by existing Scopus clients.
$headerNs = 'http://webservices.elsevier.com/schemas/easi/headers/types/v1';
$payloadNs = 'http://webservices.elsevier.com/schemas/metadata/abstracts/types/v7';
$keyNs = 'http://webservices.elsevier.com/schemas/metadata/common/types/v3';
$doc = new DOMDocument('1.0', 'ISO-8859-1');
$envelope = $doc->appendChild($doc->createElementNS('http://schemas.xmlsoap.org/soap/envelope/', 'soapenv:Envelope'));
$header = $envelope->appendChild($doc->createElementNS($headerNs, 'EASIReq'));
$operation = $envelope->appendChild($doc->createElementNS($payloadNs, 'getCitedByCount'));
$payload = $operation->appendChild($doc->createElementNS($payloadNs, 'getCitedByCountReqPayload'));

foreach (array('ReqId', 'Ver', 'Consumer', 'ConsumerClient', 'OpaqueInfo', 'LogLevel',
    'dataResponseStyle', 'absMetSource', 'responseStyle') as $tag) {
    $value = $tag === 'ConsumerClient' ? 'SCIELO' : ($input[strtolower($tag)] ?? '');
    if (!is_string($value) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value)) {
        scopus_error(400, 'Invalid SOAP field.');
    }
    if (!mb_check_encoding($value, 'UTF-8')) {
        $value = mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
    }
    if (preg_match('/[\x{FFFE}\x{FFFF}]/u', $value)) {
        scopus_error(400, 'Invalid XML character.');
    }
    if (ctype_upper($tag[0])) {
        $element = $header->appendChild($doc->createElement($tag));
        $element->setAttribute('xmlns', '');
    } else {
        $element = $payload->appendChild($doc->createElementNS($payloadNs, $tag));
    }
    $element->appendChild($doc->createTextNode($value));
}

$cgi = dirname(__DIR__, 2) . '/cgi-bin';
$command = array($cgi . '/wxis.exe', 'IsisScript=ScieloXML/sci_scopus_cited_by_count.xis',
    'database=artigo', 'xml_header=no', 'search=HR=' . $prefix . '$',
    'PATH_TRANSLATED=' . dirname(__DIR__) . '/');
try {
    $result = scielo_run_process_with_timeout($command, scielo_wxis_timeout_seconds(), $cgi, array());
} catch (RuntimeException $error) {
    scopus_error(502, 'Metadata service unavailable.');
}
if ($result['timed_out'] || $result['exit_code'] !== 0
    || !preg_match('/\AContent-type:text\/plain\r?\n\r?\n(.*)\z/is', $result['stdout'], $response)) {
    scopus_error(502, 'Metadata service unavailable.');
}

// WXIS returns sibling inputKey fragments. Copy only the two defined metadata fields.
$keys = new DOMDocument();
$keys->preserveWhiteSpace = false;
if (!@$keys->loadXML('<?xml version="1.0" encoding="ISO-8859-1"?><keys>' . $response[1] . '</keys>', LIBXML_NONET)) {
    scopus_error(502, 'Invalid metadata response.');
}
foreach ($keys->documentElement->childNodes as $source) {
    if ($source->nodeName !== 'inputKey' || $source->childNodes->length !== 2) {
        scopus_error(502, 'Invalid metadata response.');
    }
    $key = $payload->appendChild($doc->createElementNS($payloadNs, 'inputKey'));
    foreach (array('doi', 'clientCRF') as $i => $tag) {
        $field = $source->childNodes->item($i);
        if ($field->nodeName !== $tag || $field->namespaceURI !== $keyNs || $field->childElementCount !== 0) {
            scopus_error(502, 'Invalid metadata response.');
        }
        $element = $key->appendChild($doc->createElementNS($keyNs, $tag));
        $element->appendChild($doc->createTextNode($field->textContent));
    }
}
echo $doc->saveXML();
