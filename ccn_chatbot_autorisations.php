<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function ccn_chatbot_autoriser($flux) {
	return $flux;
}

function autoriser_ccnchatbot_utiliser_dist($faire, $type, $id, $qui, $opt): bool {
	if (empty($qui['id_auteur'])) {
		return false;
	}

	if (($qui['statut'] ?? '') === '0minirezo') {
		return true;
	}

	include_spip('inc/config');
	$ids = lire_config('ccn_chatbot/auteurs_autorises', '');
	$ids = array_filter(array_map('intval', explode(',', (string) $ids)));

	return in_array((int) $qui['id_auteur'], $ids, true);
}

function autoriser_ccn_chatbot_configurer_dist($faire, $type, $id, $qui, $opt): bool {
	return autoriser('webmestre', $type, $id, $qui, $opt);
}

function autoriser_ccnchatbot_configurer_dist($faire, $type, $id, $qui, $opt): bool {
	return autoriser('webmestre', $type, $id, $qui, $opt);
}

function autoriser_configurerccnchatbot_menu_dist($faire, $type, $id, $qui, $opt): bool {
	return autoriser('webmestre', $type, $id, $qui, $opt);
}

function autoriser_configurer_ccn_chatbot_menu_dist($faire, $type, $id, $qui, $opt): bool {
	return autoriser('webmestre', $type, $id, $qui, $opt);
}
