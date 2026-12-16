<?php
declare(strict_types=1);

// Keep /blog/ routed through the app root even when using PHP's built-in server.
$scriptName=(string)($_SERVER['SCRIPT_NAME']??'/blog/index.php');
$projectScript=dirname(dirname($scriptName));
$_SERVER['SCRIPT_NAME']=rtrim($projectScript,'/').'/index.php';
$_GET['r']='blog';
require dirname(__DIR__).'/index.php';
