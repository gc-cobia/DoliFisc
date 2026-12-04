<?php
/*
 * Bootstrap of the test scripts run against the disposable lab (dev/lab/var/), plus a minimal assertion helper.
 */

if (PHP_SAPI !== 'cli') {
	exit(1);
}

require __DIR__.'/assert.php';

define('LAB_PASSWORD', 'Dolifisc-Test-1234');

$htdocs = dirname(__DIR__, 2).'/lab/var/dolibarr/htdocs';
if (!is_file($htdocs.'/master.inc.php')) {
	fwrite(STDERR, "Lab absent : lancez dev/lab/up.sh\n");
	exit(1);
}
$_SERVER['SERVER_NAME'] = 'localhost';
define('NOLOGIN', 1);
define('NOSESSION', 1);
require $htdocs.'/master.inc.php';

$user->fetch(0, 'admin');
$user->loadRights();
