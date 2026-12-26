<?php

require_once(dirname(__FILE__) . '/../../classes/StringXML.php');

function upperCaseAuthors($xml)
{
    $stringXML = new StringXML();

    do {
        $aut = $stringXML->getContent('author', $xml);

        if (strlen($aut) > 0) {
            $names = explode(',', $aut);
            $upperCaseAuthorsXML = '<AUTHOR key="' . $aut . '" SEARCH="' . str_replace(',', ',+', strtoupper(removeAccent(str_replace(' ', '+', $aut)))) . '"><NAME>' . ($names[1] ?? '') . '</NAME><SURNAME>' . ($names[0] ?? '') . '</SURNAME><UPP_NAME>' . strtoupper($names[1] ?? '') . '</UPP_NAME><UPP_SURNAME>' . strtoupper($names[0] ?? '') . '</UPP_SURNAME></AUTHOR>';
            $xml = str_replace('<author>' . $aut . '</author>', $upperCaseAuthorsXML, $xml);
        }
    } while (strlen($aut) > 0);

    return $xml;
}

function removeAccent($s)
{
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    if ($t === false) {
        $t = @iconv('ISO-8859-1', 'ASCII//TRANSLIT//IGNORE', $s);
    }
    return ($t === false) ? $s : $t;
}

$lang = $_REQUEST['lang'] ?? '';
$pid = is_string($_REQUEST['pid'] ?? null) ? $_REQUEST['pid'] : '';
$text = is_string($_REQUEST['text'] ?? null) ? $_REQUEST['text'] : '';

require_once(dirname(__FILE__) . '/../../classDefFile.php');
if (!class_exists('XSLTransformer')) {
    require_once(dirname(__FILE__) . '/../../class.XSLTransformer.php');
}

$transformer = new XSLTransformer();
$defFile = new DefFile(dirname(__FILE__) . '/../../scielo.def.php');
$languages = array('pt', 'en', 'es');
if (!in_array($lang, $languages, true)) {
    $defaultLang = $defFile->getKeyValue('STANDARD_LANG');
    $lang = in_array($defaultLang, $languages, true) ? $defaultLang : 'pt';
}

$flagLog = $defFile->getKeyValue('ENABLE_SERVICES_LOG');

$related_Service = $defFile->getKeyValue($serviceName);
$related_Service = str_replace('PARAM_PID', $pid, $related_Service);
$related_Service = str_replace('PARAM_TEXT', $text, $related_Service);

$xmlh = '';
$relatedUrl = str_replace(' ', '%20', scielo_utf8_decode(urldecode($related_Service)));
$httpContext = stream_context_create(array('http' => array('timeout' => 5)));
$xmlhRaw = @file_get_contents($relatedUrl, false, $httpContext);
if ($xmlhRaw !== false) {
    $xmlh = $xmlhRaw;
}

$xmlh = str_replace('&lt;', '<', $xmlh);
$xmlh = str_replace('&gt;', '>', $xmlh);
$xmlh = str_replace('&quot;', '"', $xmlh);
for ($chr = 0; $chr < 32; $chr++) {
    $xmlh = str_replace(chr($chr), '', $xmlh);
}
$xmlh = str_replace(chr(146), '', $xmlh);

$xmlh = str_replace('<surname>', '', $xmlh);
$xmlh = str_replace('</surname>', ',', $xmlh);
$xmlh = str_replace('<name>', '', $xmlh);
$xmlh = str_replace('</name>', '', $xmlh);

$xmlh = upperCaseAuthors($xmlh);

$xml = '<?xml version="1.0" encoding="ISO-8859-1" ?>' . "\n";
$xml .= '<root>';
$xml .= '<CONTROLINFO>';
$xml .= '<SCIELO_INFO>';

if ($defFile->getKeyValue('ACTIVATE_LOG') == '1') {
    $xml .= '<SERVER_LOG>' . $defFile->getKeyValue('SERVER_LOG') . '</SERVER_LOG>';
    $xml .= '<SCRIPT_LOG_NAME>' . $defFile->getKeyValue('SCRIPT_LOG_NAME') . '</SCRIPT_LOG_NAME>';
}

if ($defFile->getKeyValue('ACTIVATE_GOOGLE') == '1') {
    $xml .= '<GOOGLE_CODE>' . $defFile->getKeyValue('GOOGLE_CODE') . '</GOOGLE_CODE>';
}

$xml .= '</SCIELO_INFO>';
$xml .= '<APP_NAME>' . $defFile->getKeyValue('APP_NAME') . '</APP_NAME>';
$xml .= '<PAGE_NAME>' . $serviceName . '</PAGE_NAME>';
$xml .= '<PAGE_PID>' . htmlspecialchars($pid, ENT_XML1 | ENT_DISALLOWED, 'ISO-8859-1') . '</PAGE_PID>';
$xml .= '<LANGUAGE>' . $lang . '</LANGUAGE>';
$xml .= '</CONTROLINFO>';
$xml .= '<vars>';
$xml .= '<lang>' . $lang . '</lang>';
$xml .= '</vars>';
$xml .= '<service_log>' . $flagLog . '</service_log>';
$xml .= str_replace('<?xml version="1.0" encoding="ISO-8859-1" ?>', '', $xmlh);
$xml .= '</root>';

$xsl = $defFile->getKeyValue('PATH_XSL') . $xslName . '.xsl';

$transformer->setXslBaseUri($defFile->getKeyValue('PATH_XSL'));
$transformer->setXml($xml);
$transformer->setXslFile($xsl);
$transformer->transform();

$result = $transformer->getOutput();

if ($transformer->getError()) {
    echo $transformer->getError();
}

echo $result;

?>
