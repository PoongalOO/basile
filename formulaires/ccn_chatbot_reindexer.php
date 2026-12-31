<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function formulaires_ccn_chatbot_reindexer_charger_dist(): array {
	if (!autoriser('configurer', 'ccn_chatbot')) {
		return ['editable' => false];
	}

	include_spip('inc/ccn_chatbot');
	include_spip('inc/ccn_chatbot_index');

	$config = ccn_chatbot_config();
	$stats  = ccn_chatbot_stats_index($config);

	$stats_texte = '';
	if ($stats['disponible']) {
		$stats_texte = _T('ccn_chatbot:index_stats', [
			'total_index' => $stats['total_index'],
			'total_ccn'   => $stats['total_ccn'],
		]);
		if ($stats['date_derniere_index']) {
			$date = date('d/m/Y H:i', strtotime($stats['date_derniere_index']));
			$stats_texte .= ' — ' . _T('ccn_chatbot:index_date_derniere', ['date' => $date]);
		}
		if (!empty($stats['modele_embedding'])) {
			$stats_texte .= ' | ' . _T('ccn_chatbot:index_stats_embedding', [
				'total_avec_embedding' => $stats['total_avec_embedding'],
				'total_index'          => $stats['total_index'],
				'modele_embedding'     => $stats['modele_embedding'],
			]);
		}
	} else {
		$stats_texte = _T('ccn_chatbot:index_table_non_disponible');
	}

	return [
		'editable'    => true,
		'stats_texte' => $stats_texte,
		'disponible'  => $stats['disponible'],
	];
}

function formulaires_ccn_chatbot_reindexer_verifier_dist(): array {
	if (!autoriser('configurer', 'ccn_chatbot')) {
		return ['message_erreur' => _T('ccn_chatbot:acces_interdit')];
	}
	return [];
}

function formulaires_ccn_chatbot_reindexer_traiter_dist(): array {
	if (!autoriser('configurer', 'ccn_chatbot')) {
		return ['message_erreur' => _T('ccn_chatbot:acces_interdit')];
	}

	include_spip('inc/ccn_chatbot');
	include_spip('inc/ccn_chatbot_index');

	$config   = ccn_chatbot_config();
	$resultat = ccn_chatbot_reindexer_tout($config);

	if (isset($resultat['erreur'])) {
		return ['message_erreur' => $resultat['erreur']];
	}

	$msg = _T('ccn_chatbot:index_ok', $resultat);
	if (!empty($resultat['embeddings_generes'])) {
		$msg .= ' ' . _T('ccn_chatbot:index_ok_embeddings', ['n' => $resultat['embeddings_generes']]);
	}

	return ['message_ok' => $msg];
}
