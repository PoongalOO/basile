<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

// Durée de conservation des échanges, modifiable dans config/mes_options.php
if (!defined('_BASILE_LOGS_JOURS')) {
	define('_BASILE_LOGS_JOURS', 90);
}

/**
 * Supprime les échanges plus anciens que la durée de conservation.
 */
function basile_purger_logs(): void {
	include_spip('base/abstract_sql');

	$jours = max(1, (int) _BASILE_LOGS_JOURS);
	$limite = date('Y-m-d H:i:s', strtotime('-' . $jours . ' days'));
	sql_delete('spip_basile_logs', 'date_creation<' . sql_quote($limite));
}

function basile_journaliser(string $question, string $reponse, string $provider, string $statut, string $message): void {
	include_spip('base/abstract_sql');

	sql_insertq('spip_basile_logs', [
		'id_auteur' => (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0),
		'question' => $question,
		'reponse' => $reponse,
		'provider' => $provider,
		'statut' => $statut,
		'message' => $message,
		'date_creation' => date('Y-m-d H:i:s'),
	]);
}

function basile_quota_autorise(int $id_auteur, int $quota): bool {
	include_spip('base/abstract_sql');

	if ($id_auteur <= 0) {
		return false;
	}

	$debut = date('Y-m-d 00:00:00');
	$nb = (int) sql_countsel(
		'spip_basile_logs',
		'id_auteur=' . intval($id_auteur)
		. ' AND date_creation>=' . sql_quote($debut)
	);

	return $nb < $quota;
}
