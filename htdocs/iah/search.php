<?php
require_once dirname(__DIR__) . '/wxis_runner.php';

$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$input = $method === 'POST' ? $_POST : $_GET;
$base = $input['base'] ?? 'title';
$lang = $input['lang'] ?? 'p';
$expression = $input['exprSearch'] ?? '';
$operator = $input['conectSearch'] ?? 'and';
if (!in_array($base, array('article', 'title'), true)
    || !in_array($lang, array('P', 'p', 'E', 'e', 'I', 'i'), true)
    || !in_array($operator, array('and', 'or'), true)
    || !is_string($expression) || strlen($expression) > 256
    || !preg_match('/^[a-zA-Z0-9\x80-\xff .-]*$/D', $expression)) {
    http_response_code(400);
    exit('Invalid search parameters.');
}

$cgi = dirname(__DIR__, 2) . '/cgi-bin';
$command = array($cgi . '/wxis.exe', 'IsisScript=iah/iah.xis',
    'base=' . $base, 'lang=' . strtoupper($lang), 'fmt=iso.pft');
if (trim($expression) !== '') {
    $command[] = 'nextAction=search';
    $command[] = 'exprSearch=' . trim($expression);
    $command[] = 'conectSearch=' . $operator;
}

// Build the CGI environment from scratch. WXIS only receives the search fields above.
$result = scielo_run_process_with_timeout($command, scielo_wxis_timeout_seconds(), $cgi, array(
    'SCRIPT_NAME' => '/iah/search.php',
    'PATH_TRANSLATED' => __DIR__ . '/',
));
$body = strstr($result['stdout'], '<');
if ($result['timed_out'] || $result['exit_code'] !== 0 || $body === false) {
    http_response_code(502);
    exit('Search unavailable.');
}
header('Content-Type: text/html; charset=ISO-8859-1');
echo str_replace('/iah/search.php/iah/', '/iah/search.php', $body);
