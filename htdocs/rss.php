<?php
error_reporting(E_ALL ^ E_WARNING ^ E_NOTICE);

ob_start();

require_once(dirname(__FILE__)."/class.XSLTransformer.php");
require_once(dirname(__FILE__)."/security.php");

require_once(__DIR__ . '/wxis_runner.php');

$pid = $_REQUEST['pid'];
$lang = $_REQUEST['lang'];
$debug = isset($_REQUEST['debug']) ? $_REQUEST['debug'] : '';
$pRelease = $_REQUEST['prelease'];
$dateStart = $_REQUEST['dateStart'];
$dateStop = $_REQUEST['dateStop'];
$count = $_REQUEST['count'];
$date = $_REQUEST['date'];

/**
 *
 * RSS de press-release para artigo e fascículo
 * 
 */
if($pRelease){
  
  $rss = scielo_service_xml('pressreleaserss', array(
    'def' => 'scielo.def.php',
    'sln' => $lang,
    'script' => 'sci_serial',
    'pid' => $pid,
    'lng' => $lang,
    'nrm' => 'iso',
    'dateStart' => $dateStart,
    'dateStop' => $dateStop,
    'prelease' => $pRelease,
    'count' => $count,
    'date' => $date,
  ));
  if ($rss === false) {
    http_response_code(502);
    exit;
  }
  echo $rss;
  die();
}

/**
 * se no PID vier o ISSN xxxx-xxxx
 * procura pelo current
 */
if(strlen($pid) == 9){

  $pid = substr($pid,0,9);

  $xml = scielo_service_xml('sci_issues', array(
    'def' => 'scielo.def.php',
    'sln' => $lang,
    'script' => 'sci_issues',
    'pid' => $pid,
    'lng' => $lang,
    'nrm' => 'iso',
  ));
  $cortado = strstr($xml, '<CURRENT PID="');

  if($cortado != "") {
    $posInicio = strpos($cortado,"\"");
    $posFim = strpos($cortado,"\"",$posInicio+1);
    $pid = substr($cortado, $posInicio+1, $posFim-$posInicio-1);
  }
}



  /* CHANGE: alterado em 20080314 para utilização do script sci_issuerss.xis (adiconado abstract ao XML) no lugar de sci_issuetoc.xis */
$xml = scielo_service_xml('sci_issuerss', array(
  'def' => 'scielo.def.php',
  'sln' => 'en',
  'script' => 'sci_issuetoc',
  'pid' => $pid,
  'lng' => $lang,
  'nrm' => 'iso',
));
if ($xml === false) {
  http_response_code(502);
  exit;
}
$xsl = dirname(__FILE__)."/xsl/createRSS.xsl";

if ($debug !== '' && scielo_diagnostic_mode_allowed($debug)) {

  header('Content-Type: text/plain; charset=UTF-8');
  echo "XML\n";
  echo $xml;
  echo "\nXSL\n";
  echo $xsl;
  die();
}

if ($debug !== '') {
  scielo_audit_event(
    'access.denied',
    'unauthorized',
    'diagnostics',
    null,
    array('reason' => 'remote_rss_debug_disabled')
  );
}

$t = new XSLTransformer();
$t->setXml($xml);
$t->setXslFile($xsl);
$t->transform();
$result = $t->getOutput();

echo $result;

ob_flush();

?>
