<?php
	$DirNameLocal=dirname(__FILE__).'/';
	ini_set("error_reporting", E_ERROR);

	// define constants
	define("VERSION","4.0-rc7");
	define("USE_SERVER_PATH", false);

	if (USE_SERVER_PATH == true){
		$pathTranslated = dirname($_SERVER["PATH_TRANSLATED"]);
		$sitePath = dirname($pathTranslated);
	}else{
		$sitePath = realpath($DirNameLocal . "..");
	}		
	$def = parse_ini_file($sitePath ."/bvs-site-conf.php");
    $languages = array('pt', 'en', 'es');
    $defaultLang = $def['DEFAULT LANGUAGE'] ?? 'pt';
    $lang = in_array($defaultLang, $languages, true) ? $defaultLang : 'pt';
    $cookieLang = $_COOKIE['clientLanguage'] ?? null;
    if (in_array($cookieLang, $languages, true)) {
        $lang = $cookieLang;
    }

    $requestedLang = $_POST['lang'] ?? $_GET['lang'] ?? null;
    if (in_array($requestedLang, $languages, true)) {
        $lang = $requestedLang;
        setcookie('clientLanguage', $lang, array(
            'expires' => time() + 30 * 86400,
            'path' => '/',
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off',
            'samesite' => 'Lax',
        ));
    }

	foreach ($def as $key => $value){
		define($key, $value);
	}

	// URL parameters security filter
	$checked  = array();

	if ( isset($_GET["component"]) && !preg_match("/^[0-9]+$/", $_GET["component"]) )
		die("404 - File Not Found");
	else
		$checked['component'] = $_GET["component"];	

	if ( isset($_GET["item"]) && !preg_match("/^[0-9]+$/", $_GET["item"]) )
		die("404 - File Not Found");
	else
		$checked['item'] = $_GET["item"];	
	
	if ( isset($_GET["id"]) && !preg_match("/^[0-9]+$/", $_GET["id"]) )
		die("404 - File Not Found");
	else
		$checked['id'] = $_GET["id"];	

	if ( !preg_match("/^(pt|es|en)$/", $lang) )
		$checked['lang'] = 'en';
	else 
		$checked['lang'] = $lang;	

	$localPath['html']= $def['DATABASE_PATH'] . "html/" . $checked['lang'] . "/";
	$localPath['xml'] = $def['DATABASE_PATH'] . "xml/" . $checked['lang'] . "/";
	$localPath['ini'] = $def['DATABASE_PATH'] . "ini/" . $checked['lang'] . "/";

	//IAH - METAIAH PATH  Para SciELO ORG
	$orgDef = parse_ini_file($DirNameLocal."../applications/scielo-org/scielo.def.php", true);
	$IAH = $orgDef["services"]["IAH"];
	if ($IAH == 1){
		$IAHService = $orgDef["services"]["IAHPATH"];
	}else{
		$IAHService = "metaiah";
	}
?>
