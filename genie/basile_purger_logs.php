<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Tâche quotidienne : supprime les échanges plus anciens que la durée de conservation.
 */
function genie_basile_purger_logs_dist($t): int {
	include_spip('inc/basile_logs');
	basile_purger_logs();

	return 1;
}
