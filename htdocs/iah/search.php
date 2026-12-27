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
$page = $input['page'] ?? '1';
if (!in_array($base, array('article', 'title'), true)
    || !in_array($lang, array('P', 'p', 'E', 'e', 'I', 'i'), true)
    || !in_array($operator, array('and', 'or'), true)
    || !is_string($page) || !preg_match('/^[1-9][0-9]{0,5}$/D', $page)
    || !is_string($expression) || strlen($expression) > 256
    || !preg_match('/^[a-zA-Z0-9\x80-\xff .-]*$/D', $expression)) {
    http_response_code(400);
    exit('Invalid search parameters.');
}

require_once __DIR__ . '/result_mail.php';
$send = isset($input['mail_results']);
$targetPage = $input['target_page'] ?? null;
if ($targetPage !== null && (!is_string($targetPage) || !preg_match('/^[1-9][0-9]{0,5}$/D', $targetPage))) {
    http_response_code(400);
    exit;
}
if (($send || $targetPage !== null) && ($method !== 'POST' || !scielo_csrf_token_is_valid($input['csrf'] ?? null))) {
    http_response_code(403);
    exit;
}

$cgi = dirname(__DIR__, 2) . '/cgi-bin';
$command = array($cgi . '/wxis.exe', 'IsisScript=iah/iah.xis',
    'base=' . $base, 'lang=' . strtoupper($lang), 'fmt=iso.pft');
if (trim($expression) !== '') {
    $command[] = 'nextAction=search';
    $command[] = 'exprSearch=' . trim($expression);
    $command[] = 'conectSearch=' . $operator;
    if ($page !== '1') {
        $command[] = 'Page' . $page . '.x=1';
    }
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
$body = str_replace('/iah/search.php/iah/', '/iah/search.php', $body);

// Legacy image buttons submit the entire refinement form, including repeated search fields.
// Submit only the selection form when paging through search results.
$query = http_build_query(array('base' => $base, 'lang' => $lang,
    'exprSearch' => $expression, 'conectSearch' => $operator));
$form = '';
if (trim($expression) !== '') {
    $form = iah_result_mail($body, $lang, $input, $send, $query, $page, $targetPage);
}
$body = preg_replace_callback(
    '~<input type="image" name="Page([1-9][0-9]{0,5})" (src="[^"]+"[^>]*)>~i',
    static function ($match) use ($query, $form, $send) {
        if ($form !== '' && !$send) {
            return '<button type="submit" form="iah-selection" formnovalidate name="target_page" value="'
                . $match[1] . '"><img alt="' . $match[1] . '" ' . $match[2] . '></button>';
        }
        $href = htmlspecialchars('/iah/search.php?' . $query . '&page=' . $match[1], ENT_QUOTES, 'ISO-8859-1');
        return '<a href="' . $href . '"><img alt="' . $match[1] . '" ' . $match[2] . '></a>';
    },
    $body
);

if ($form !== '') {
    $body = preg_replace('~<input type="image" src="([^"]+)" name="list"[^>]*>~i',
        '<a href="#iah-mail"><img src="$1" alt="E-mail"></a>', $body);
    $body = str_ireplace('</body>', $form . '</body>', $body);
}
echo $body;
