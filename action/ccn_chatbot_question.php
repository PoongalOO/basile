<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function action_ccn_chatbot_question_dist(): void {
	header('Content-Type: application/json; charset=utf-8');

	$securiser_action = charger_fonction('securiser_action', 'inc');
	$securiser_action();

	include_spip('inc/autoriser');
	if (!autoriser('utiliser', 'ccnchatbot')) {
		http_response_code(403);
		echo json_encode(['erreur' => _T('ccn_chatbot:acces_interdit')], JSON_UNESCAPED_UNICODE);
		return;
	}

	include_spip('inc/config');
	include_spip('inc/ccn_chatbot');

	$question = trim((string) _request('question'));
	$max = (int) lire_config('ccn_chatbot/max_question', 1000);

	if ($question === '' || mb_strlen($question) > $max) {
		http_response_code(400);
		echo json_encode(['erreur' => _T('ccn_chatbot:erreur_question')], JSON_UNESCAPED_UNICODE);
		return;
	}

	try {
		$resultat = ccn_chatbot_repondre($question);
		echo json_encode([
			'reponse' => $resultat['reponse'],
			'sources' => ccn_chatbot_sources($resultat['reponse'], $resultat['contextes']),
		], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	} catch (RuntimeException $e) {
		http_response_code(500);
		echo json_encode(['erreur' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
	} catch (Throwable $e) {
		spip_log('Erreur inattendue chatbot CCN : ' . $e->getMessage(), 'ccn_chatbot.' . _LOG_ERREUR);
		http_response_code(500);
		echo json_encode(['erreur' => _T('ccn_chatbot:erreur_generique')], JSON_UNESCAPED_UNICODE);
	}
}
