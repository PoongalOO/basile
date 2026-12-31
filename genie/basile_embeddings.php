<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Tâche horaire : relance le calcul des embeddings manquants, par exemple après une panne du service.
 */
function genie_basile_embeddings_dist($t): int {
	include_spip('inc/basile');
	include_spip('inc/basile_index');
	basile_planifier_embeddings(basile_config());

	return 1;
}
