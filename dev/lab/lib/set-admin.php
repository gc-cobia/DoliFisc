<?php
/*
 * DoliFisc lab : après l'import d'une base de production, crée ou réinitialise le compte administrateur local.
 * Usage : php set-admin.php <htdocs Dolibarr> <login> <mot de passe>
 */

if (PHP_SAPI !== 'cli' || $argc < 4) {
	exit(1);
}

define('NOSESSION', '1');
define('NOREQUIREMENU', '1');
define('NOREQUIREHTML', '1');

require_once rtrim($argv[1], '/').'/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';

/** @var DoliDB $db */

$login = $db->escape($argv[2]);
$hash = $db->escape(dol_hash($argv[3]));
$table = $db->prefix().'user';

$resql = $db->query("SELECT rowid FROM ".$table." WHERE login = '".$login."' AND entity IN (0, 1)");
if (!$resql) {
	exit(1);
}
if ($db->num_rows($resql)) {
	$sql = "UPDATE ".$table." SET admin = 1, statut = 1, entity = 0, datestartvalidity = NULL, dateendvalidity = NULL,";
	$sql .= " pass_crypted = '".$hash."' WHERE login = '".$login."'";
} else {
	$sql = "INSERT INTO ".$table." (login, lastname, admin, statut, entity, datec, pass_crypted)";
	$sql .= " VALUES ('".$login."', 'Lab', 1, 1, 0, '".$db->idate(dol_now())."', '".$hash."')";
}
exit($db->query($sql) ? 0 : 1);
