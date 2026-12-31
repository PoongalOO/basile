<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function basile_autoriser($flux) {
	return $flux;
}

function autoriser_basile_utiliser_dist($faire, $type, $id, $qui, $opt): bool {
	if (empty($qui['id_auteur'])) {
		return false;
	}

	if (($qui['statut'] ?? '') === '0minirezo') {
		return true;
	}

	include_spip('inc/config');
	$ids = lire_config('basile/auteurs_autorises', '');
	$ids = array_filter(array_map('intval', explode(',', (string) $ids)));

	return in_array((int) $qui['id_auteur'], $ids, true);
}

function autoriser_basile_configurer_dist($faire, $type, $id, $qui, $opt): bool {
	return autoriser('webmestre', $type, $id, $qui, $opt);
}

function autoriser_configurerbasile_menu_dist($faire, $type, $id, $qui, $opt): bool {
	return autoriser('webmestre', $type, $id, $qui, $opt);
}
