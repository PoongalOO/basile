<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function ccn_chatbot_repondre(string $question): array {
	include_spip('inc/config');
	include_spip('inc/ccn_chatbot_contextes');
	include_spip('inc/ccn_chatbot_ia');
	include_spip('inc/ccn_chatbot_logs');

	$config = ccn_chatbot_config();
	$question = trim($question);
	$id_auteur = (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0);

	if (!ccn_chatbot_quota_autorise($id_auteur, (int) $config['quota_jour'])) {
		$message = _T('ccn_chatbot:erreur_quota');
		ccn_chatbot_journaliser($question, '', $config['provider'], 'erreur', $message);
		throw new RuntimeException($message);
	}

	$contextes = ccn_chatbot_rechercher_contextes($question, (int) $config['max_contextes']);
	if (!$contextes) {
		$reponse = ccn_chatbot_reponse_refus();
		ccn_chatbot_journaliser($question, $reponse, $config['provider'], 'refus', _T('ccn_chatbot:log_aucun_contexte'));
		return [
			'reponse' => $reponse,
			'contextes' => [],
		];
	}

	if ($config['mode_test'] === 'on') {
		$reponse = ccn_chatbot_reponse_test($contextes);
		ccn_chatbot_journaliser($question, $reponse, 'test', 'ok', '');
		return [
			'reponse' => $reponse,
			'contextes' => $contextes,
		];
	}

	$reponse = ccn_chatbot_appeler_ia($question, $contextes, $config);
	ccn_chatbot_journaliser($question, $reponse, $config['provider'], 'ok', '');

	return [
		'reponse' => $reponse,
		'contextes' => $contextes,
	];
}

function ccn_chatbot_config(): array {
	include_spip('inc/config');

	return [
		'provider'               => lire_config('ccn_chatbot/provider', 'albert'),
		// albert
		'albert_api_url'         => lire_config('ccn_chatbot/albert_api_url', 'https://albert.api.etalab.gouv.fr/v1/chat/completions'),
		'albert_api_key'         => lire_config('ccn_chatbot/albert_api_key', ''),
		'albert_model'           => lire_config('ccn_chatbot/albert_model', ''),
		// openai
		'openai_api_key'         => lire_config('ccn_chatbot/openai_api_key', ''),
		'openai_model'           => lire_config('ccn_chatbot/openai_model', 'gpt-4o-mini'),
		// anthropic
		'anthropic_api_key'      => lire_config('ccn_chatbot/anthropic_api_key', ''),
		'anthropic_model'        => lire_config('ccn_chatbot/anthropic_model', 'claude-haiku-4-5-20251001'),
		// mistral
		'mistral_api_key'        => lire_config('ccn_chatbot/mistral_api_key', ''),
		'mistral_model'          => lire_config('ccn_chatbot/mistral_model', 'mistral-small-latest'),
		// openai-compatible générique
		'openai_compat_api_url'  => lire_config('ccn_chatbot/openai_compat_api_url', ''),
		'openai_compat_api_key'  => lire_config('ccn_chatbot/openai_compat_api_key', ''),
		'openai_compat_model'    => lire_config('ccn_chatbot/openai_compat_model', ''),
		// ollama
		'ollama_url'             => lire_config('ccn_chatbot/ollama_url', 'http://127.0.0.1:11434/api/chat'),
		'ollama_model'           => lire_config('ccn_chatbot/ollama_model', 'llama3.1'),
		// embeddings vectoriels
		'embedding_api_url'      => lire_config('ccn_chatbot/embedding_api_url', ''),
		'embedding_api_key'      => lire_config('ccn_chatbot/embedding_api_key', ''),
		'embedding_model'        => lire_config('ccn_chatbot/embedding_model', ''),
		'embedding_seuil'        => (float) lire_config('ccn_chatbot/embedding_seuil', 0.3),
		// commun
		'api_timeout'            => (int) lire_config('ccn_chatbot/api_timeout', 20),
		'id_rubriques'           => lire_config('ccn_chatbot/id_rubriques', ''),
		'max_question'           => (int) lire_config('ccn_chatbot/max_question', 1000),
		'max_contextes'          => (int) lire_config('ccn_chatbot/max_contextes', 6),
		'recherche_score_minimum'  => (int) lire_config('ccn_chatbot/recherche_score_minimum', 1),
		'recherche_limite_articles' => (int) lire_config('ccn_chatbot/recherche_limite_articles', 500),
		'quota_jour'             => (int) lire_config('ccn_chatbot/quota_jour', 50),
		'mode_test'              => lire_config('ccn_chatbot/mode_test', ''),
	];
}

function ccn_chatbot_reponse_refus(): string {
	return _T('ccn_chatbot:reponse_refus');
}

/**
 * Articles fournis à l'IA pour cette réponse, sans doublon.
 * Vide si l'IA a répondu qu'elle ne trouvait rien.
 */
function ccn_chatbot_sources(string $reponse, array $contextes): array {
	$normaliser = static fn(string $texte): string => str_replace('’', "'", $texte);
	if (strpos($normaliser($reponse), $normaliser(ccn_chatbot_reponse_refus())) !== false) {
		return [];
	}

	$sources = [];
	foreach ($contextes as $contexte) {
		$sources[$contexte['id']] ??= ['titre' => $contexte['titre'], 'url' => $contexte['url']];
	}

	return array_values($sources);
}

function ccn_chatbot_reponse_test(array $contextes): string {
	$titres = array_map(static function (array $contexte): string {
		return '- ' . $contexte['titre'];
	}, $contextes);

	return _T('ccn_chatbot:reponse_mode_test') . "\n" . implode("\n", $titres);
}
