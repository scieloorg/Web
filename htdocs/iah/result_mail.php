<?php
require_once dirname(__DIR__) . '/security.php';

// Only offer references that the search template actually rendered on this page.
function iah_mail_references($body)
{
    $dom = new DOMDocument();
    $dom->loadHTML($body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $references = array();
    foreach ($xpath->query('//a[@href]') as $link) {
        $url = $link->getAttribute('href');
        $parts = parse_url($url);
        if (!in_array($parts['scheme'] ?? '', array('http', 'https'), true)
            || ($parts['path'] ?? '') !== '/scielo.php') {
            continue;
        }
        parse_str($parts['query'] ?? '', $params);
        $pid = $params['pid'] ?? '';
        if (!is_string($pid) || !preg_match('/^(?:S[0-9]{4}-[0-9X]{4}[0-9]{13}|[0-9]{4}-[0-9X]{4})$/D', $pid)
            || isset($references[$pid])) {
            continue;
        }
        if (($params['script'] ?? '') === 'sci_abstract') {
            $title = $xpath->evaluate('string(ancestor::td[1]//font[@class="negrito"][1])', $link);
        } elseif (($params['script'] ?? '') === 'sci_serial') {
            $title = $link->textContent;
        } else {
            continue;
        }
        $title = trim($title);
        if ($title !== '') {
            $references[$pid] = array($title, $url);
        }
    }
    return $references;
}

function iah_result_mail($body, $lang, $input, $send, $query, $page, $targetPage)
{
    $refs = iah_mail_references($body);
    $labels = array(
        'P' => array('Enviar resultados por e-mail', 'Destinatário', 'Enviar', 'Mensagem enviada.'),
        'E' => array('Enviar resultados por correo', 'Destinatario', 'Enviar', 'Mensaje enviado.'),
        'I' => array('Email search results', 'Recipient', 'Send', 'Message sent.'),
    )[strtoupper($lang)];
    $csrf = scielo_csrf_token();
    $key = hash('sha256', $query);
    $pages = $_SESSION['iah_selections'][$key] ?? array();
    if ($send || $targetPage !== null) {
        $selected = $input['references'] ?? array();
        if (!is_array($selected) || count($selected) > count($refs)) {
            http_response_code(400);
            exit('Invalid selection.');
        }
        $current = array();
        foreach ($selected as $pid) {
            if (!is_string($pid) || !isset($refs[$pid])) {
                http_response_code(400);
                exit('Invalid reference.');
            }
            $current[$pid] = $refs[$pid];
        }
        if ($current) {
            $pages[$page] = $current;
        } else {
            unset($pages[$page]);
        }
        if ($pages) {
            $_SESSION['iah_selections'][$key] = $pages;
        } else {
            unset($_SESSION['iah_selections'][$key]);
        }
        if ($targetPage !== null) {
            header('Location: /iah/search.php?' . $query . '&page=' . $targetPage, true, 303);
            exit;
        }
    }
    $combined = array();
    ksort($pages, SORT_NUMERIC);
    foreach ($pages as $selectedPage) {
        $combined += $selectedPage;
    }
    if ($send) {
        $recipient = $input['recipient'] ?? null;
        if (!is_string($recipient) || !filter_var($recipient, FILTER_VALIDATE_EMAIL) || !$combined) {
            http_response_code(400);
            exit('Invalid recipient or empty selection.');
        }
        $lines = array();
        foreach ($combined as $reference) {
            $lines[] = implode("\n", $reference);
        }
        $limit = scielo_rate_limit('iah.result.mail', 5, 600);
        if (!$limit['allowed']) {
            http_response_code(429);
            header('Retry-After: ' . $limit['retry_after']);
            exit;
        }
        require_once dirname(__DIR__) . '/applications/scielo-org/includes/phpmailer/class.phpmailer.php';
        require_once dirname(__DIR__) . '/applications/scielo-org/includes/phpmailer/class.smtp.php';
        $settings = parse_ini_file(dirname(__DIR__) . '/scielo.def.php', true)['MAIL_CREDENTIALS'] ?? array();
        $mail = new PHPMailer();
        $mail->isSMTP();
        $mail->Host = $settings['host'] ?? '';
        $mail->Port = (int) ($settings['port'] ?? 25);
        $mail->SMTPSecure = $settings['secure'] ?? '';
        $mail->Username = $settings['username'] ?? '';
        $mail->Password = $settings['password'] ?? '';
        $mail->SMTPAuth = $mail->Username !== '';
        $mail->Timeout = 5;
        $mail->CharSet = 'UTF-8';
        $mail->Subject = 'SciELO - iAH';
        $mail->Body = implode("\n\n", $lines);
        if (!$mail->Host || !$mail->setFrom($settings['sender'] ?? '', 'SciELO')
            || !$mail->addAddress($recipient) || !$mail->send()) {
            http_response_code(502);
            exit('Mail service unavailable.');
        }
        unset($_SESSION['iah_selections'][$key]);
        return '<p role="status">' . htmlentities($labels[3], ENT_QUOTES, 'UTF-8') . '</p>';
    }
    if (!$refs) {
        return '';
    }
    $html = '<section id="iah-mail"><h2>' . htmlentities($labels[0], ENT_QUOTES, 'UTF-8') . '</h2>'
        . '<form id="iah-selection" method="post" action="/iah/search.php">';
    $otherCount = count(array_diff_key($combined, $refs));
    if ($otherCount) {
        $label = array('P' => 'Selecionados em outras páginas', 'E' => 'Seleccionados en otras páginas',
            'I' => 'Selected on other pages')[strtoupper($lang)];
        $html .= '<p>' . htmlentities($label, ENT_QUOTES, 'UTF-8') . ': ' . $otherCount . '</p>';
    }
    foreach (array('base','lang','exprSearch','conectSearch','page') as $field) {
        if (isset($input[$field])) {
            $html .= '<input type="hidden" name="' . $field . '" value="'
                . htmlspecialchars($input[$field], ENT_QUOTES, 'ISO-8859-1') . '">';
        }
    }
    foreach ($refs as $pid => $reference) {
        $html .= '<label><input type="checkbox" name="references[]"' . (isset($pages[$page][$pid]) ? ' checked' : '')
            . ' value="' . $pid . '">'
            . htmlentities($reference[0], ENT_QUOTES, 'UTF-8') . '</label><br>';
    }
    return $html
        . '<input type="hidden" name="csrf" value="' . $csrf . '">'
        . '<label>' . htmlentities($labels[1], ENT_QUOTES, 'UTF-8')
        . ' <input type="email" required name="recipient"></label> <button name="mail_results" value="1">' . $labels[2] . '</button></form></section>';
}
