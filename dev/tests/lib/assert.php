<?php
/*
 * Minimal assertions of the test scripts: check() / same(), then finish() which sets the exit code.
 */

$GLOBALS['dftPassed'] = 0;
$GLOBALS['dftFailed'] = 0;

function check($condition, $message)
{
	if ($condition) {
		$GLOBALS['dftPassed']++;
		return true;
	}
	$GLOBALS['dftFailed']++;
	echo "ÉCHEC : ".$message."\n";
	return false;
}

function same($expected, $actual, $message)
{
	return check($expected === $actual, $message.' - attendu '.var_export($expected, true).', obtenu '.var_export($actual, true));
}

function finish()
{
	echo $GLOBALS['dftPassed']." vérification(s) réussie(s), ".$GLOBALS['dftFailed']." échec(s)\n";
	exit($GLOBALS['dftFailed'] ? 1 : 0);
}
