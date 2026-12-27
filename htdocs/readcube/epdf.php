<?php
header('Content-Type: text/html; charset=UTF-8');
$input = array_merge($_GET, $_POST);
$doi = $input['doi'] ?? '';
$lang = $input['lang'] ?? '';
$path = $input['pdf_path'] ?? '';
if (!is_string($doi) || !is_string($lang) || !is_string($path)) {
    http_response_code(400);
    exit;
}

// Build a local URL from individual path segments before using it in HTML.
$segments = explode('/', $path);
foreach ($segments as $segment) {
    if ($segment === '' || $segment === '.' || $segment === '..'
        || preg_match('~[[:cntrl:]\\\\]|%[[:xdigit:]]{2}~', $segment)) {
        http_response_code(400);
        exit;
    }
}
$pdfUrl = '/pdf/' . implode('/', array_map('rawurlencode', $segments));

function epdf_attribute($value)
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html>
<head>
    <noscript>
        <meta http-equiv="Refresh" content="0;URL=<?= epdf_attribute($pdfUrl) ?>">
    </noscript>
    <meta name="DOI" content="<?= epdf_attribute($doi) ?>">
    <meta name="PDF_URL" content="<?= epdf_attribute($pdfUrl) ?>">
    <?php if ($lang !== '') { ?>
        <meta name="LANG" content="<?= epdf_attribute($lang) ?>">
    <?php } ?>
</head>
<body>
<script src="http://content.readcube.com/scielo/epdf.js" type="text/javascript"></script>
</body>
</html>
