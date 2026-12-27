<?php
	ini_set("display_errors", "0");
	ini_set("log_errors", "1");
	error_reporting(E_ALL ^E_NOTICE);
    $input = array_merge($_GET, $_POST);
    $pid = $input['pid'] ?? '';
    $tlang = $input['tlang'] ?? '';
    $script = $input['script'] ?? '';
    $date = $input['date'] ?? '';
    if (!is_string($pid) || !preg_match('/^[a-zA-Z0-9._()-]{0,128}$/D', $pid)
        || !is_string($tlang) || !preg_match('/^[a-zA-Z0-9_-]{0,35}$/D', $tlang)
        || !is_string($script) || !preg_match('/^[a-zA-Z0-9_]{0,64}$/D', $script)
        || !is_string($date)) {
        http_response_code(400);
        exit;
    }
    if ($script === '') {
        $script = 'sci_arttext';
    }
    require_once __DIR__ . '/../../applications/scielo-org/users/langs.php';
    require_once __DIR__ . '/../../security.php';
    $defFile = parse_ini_file(__DIR__ . '/../../scielo.def.php');
    $referenceHost = scielo_validate_internal_host($defFile['SERVER_SCIELO'] ?? '');
    if (!$referenceHost) {
        http_response_code(500);
        exit;
    }
    $referenceServer = 'http://' . $referenceHost;
    $publicHost = scielo_validate_internal_host($_SERVER['HTTP_HOST'] ?? '');
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://';
    $source = ($publicHost ? $scheme . $publicHost : $referenceServer) . '/scielo.php?' . http_build_query(array(
        'script' => $script, 'pid' => $pid, 'lng' => $lang, 'nrm' => 'iso', 'tlng' => $tlang,
    ), '', '&', PHP_QUERY_RFC3986);

    include('translateView.php');
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
        <link rel="stylesheet" href="/applications/scielo-org/css/public/style-<?=$lang?>.css" type="text/css" media="screen"/>
        <!-- Adicionado script para passa a utilizar o serviço de log comentado por Jamil Atta Junior (jamil.atta@bireme.org)-->
        <script language="javascript" src="/../../applications/scielo-org/js/httpAjaxHandler.js">
        </script>
	  <style type="text/css">
.r0 {
  background-color: #EEE9E9
}
.r2 {
  background-color: white
}
#translations table, #translations  th, #translations  td
{
  border: 1px solid white;
}
#translations td
{
  padding:2px;
}
.break
{
  background-color: white
}
#translations a
{
  color: #27408B
}
.lang {
  font-style: italic
}
</style>

    </head>
    <body>
        <div class="container">
        <div class="level2">
            <div class="bar">
            </div>
            <div class="top">
                <div id="parent">
                    <img src="/img/<?=$lang?>/scielobre.gif" alt="SciELO - Scientific Electronic Library Online"/>
                </div>
                <div id="identification">
                    <h1><span>SciELO - Scientific Electronic Library Online</span></h1>
                </div>
            </div>
            <div class="middle">
                <div id="collection">
                    <h3><span>
                            <?=ARTICLE_TRANSLATION?><br/><span style="font-size:70%; font-weight:normal"><?=ARTICLE_TRANSLATION_WARNING?></span>						
                        </span></h3>
						
						
                    <div class="content">					
                        <TABLE border="0" cellpadding="0" cellspacing="2" width="760" align="center">
                            <TR>
                                <TD colspan="2">
									
                                    <h3><span style="font-weight:100;font-size: 70%; background:none;">											
											<?php
												include(dirname(__FILE__)."/displayReference.php");
											?>
											<br/><br/>
                                        </span></h3>
                                </TD>
                            </TR>
                            <TR>
                                <TD colspan="2">
                                    <h3><span style="font-weight:normal; font-size:70%; background:none;">
                                      </span></h3>
<?php
    $tokens = array(
        '?' => '?date=' . rawurlencode($date) . '&',
        'TEXTSOURCE' => rawurlencode($source),
        'TEXTLANG' => rawurlencode($tlang),
        'SCRIPT' => rawurlencode($script),
        'LANG' => rawurlencode($lang),
        'PID' => rawurlencode($pid),
    );
    echo preg_replace_callback('~href="([^"]+)"~', static function ($match) use ($tokens) {
        $url = strtr($match[1], $tokens);
        return 'href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
    }, $html[$lang]);
?>

                                </TD>
                            </TR>
                        </TABLE>
                    </div>
                </div>
            </div>
        </div>
        <?
				if($defFile['LOG']['ACTIVATE_LOG'] == '1') {
			?>
        <script src="http://www.google-analytics.com/urchin.js" type="text/javascript">
        </script>
        <script type="text/javascript">
            _uacct = "<?php echo $deffile['LOG']['GOOGLE_CODE']; ?>";
            urchinTracker();
        </script>
        <?}?>
    </BODY>
</HTML>
