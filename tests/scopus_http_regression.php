<?php
// Execute in the local Apache container with bases_modelo mounted.
function requestScopus($fields, $expectedStatus, $method = 'GET')
{
    $url = 'http://127.0.0.1/scopus/scielo-scopus.php';
    $query = http_build_query($fields);
    $http = array('method' => $method, 'ignore_errors' => true, 'timeout' => 30);
    if ($method === 'POST') {
        $http['header'] = 'Content-Type: application/x-www-form-urlencoded';
        $http['content'] = $query;
    } else {
        $url .= '?' . $query;
    }
    $body = file_get_contents($url, false, stream_context_create(array('http' => $http)));
    $headers = http_get_last_response_headers();
    if ($body === false || (int) explode(' ', $headers[0])[1] !== $expectedStatus) {
        throw new RuntimeException('Unexpected HTTP status: ' . $headers[0]);
    }
    $doc = new DOMDocument();
    if (!$doc->loadXML($body, LIBXML_NONET)) {
        throw new RuntimeException('Invalid XML response');
    }
    return $doc;
}

$issue = array('issn' => '0100-879X', 'ano' => '2007', 'volume' => '0005');
$baseline = requestScopus($issue, 200);
$expected = '10.1590/S0100-879X2007000500003';
$xpath = new DOMXPath($baseline);
$xpath->registerNamespace('key', 'http://webservices.elsevier.com/schemas/metadata/common/types/v3');
if (!$xpath->evaluate('boolean(//key:doi[text()="' . $expected . '"])')) {
    throw new RuntimeException('Missing fixture DOI');
}
if ($baseline->saveXML() !== requestScopus($issue + array('url' => 'https://unused.example.invalid/'), 200)->saveXML()) {
    throw new RuntimeException('Legacy URL changed the response');
}
$text = 'Coleção & Pesquisa <2026>';
$fields = array('ReqId', 'Ver', 'Consumer', 'OpaqueInfo', 'LogLevel', 'absMetSource', 'responseStyle', 'dataResponseStyle');
$post = array_fill_keys(array_map('strtolower', $fields), $text);
$doc = requestScopus($issue + $post, 200, 'POST');
foreach ($fields as $field) {
    $node = $doc->getElementsByTagName($field)->item(0);
    if (!$node || $node->textContent !== $text || $node->childElementCount !== 0) {
        throw new RuntimeException('Text round-trip failed for ' . $field);
    }
}
foreach (array('issn', 'ano', 'volume', 'number') as $field) {
    requestScopus(array_merge($issue, array($field => 'invalid')), 400);
}
requestScopus(array(), 400);
requestScopus($issue + array('reqid' => array('unexpected')), 400);
$empty = requestScopus(array('issn' => '0000-0000'), 200);
if ($empty->getElementsByTagName('inputKey')->length !== 0) {
    throw new RuntimeException('Expected no matching records');
}
echo "Scopus HTTP regression passed\n";
