<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function basile_repondre(string $question): array {
	include_spip('inc/config');
	include_spip('inc/basile_contextes');
	include_spip('inc/basile_ia');
	include_spip('inc/basile_logs');

	$config = basile_config();
	$question = trim($question);
	$id_auteur = (int) ($GLOBALS['visiteur_session']['id_auteur'] ?? 0);

	if (!basile_quota_autorise($id_auteur, (int) $config['quota_jour'])) {
		$message = _T('basile:erreur_quota');
		basile_journaliser($question, '', $config['provider'], 'erreur', $message);
		throw new RuntimeException($message);
	}

	$contextes = basile_rechercher_contextes($question, (int) $config['max_contextes']);
	if (!$contextes) {
		$reponse = basile_reponse_refus();
		basile_journaliser($question, $reponse, $config['provider'], 'refus', _T('basile:log_aucun_contexte'));
		return [
			'reponse' => $reponse,
			'contextes' => [],
		];
	}

	if ($config['mode_test'] === 'on') {
		$reponse = basile_reponse_test($contextes);
		basile_journaliser($question, $reponse, 'test', 'ok', '');
		return [
			'reponse' => $reponse,
			'contextes' => $contextes,
		];
	}

	try {
		$reponse = basile_appeler_ia($question, $contextes, $config);
	} catch (Throwable $e) {
		// Un appel en échec compte aussi dans le quota
		basile_journaliser($question, '', $config['provider'], 'erreur', $e->getMessage());
		throw $e;
	}
	basile_journaliser($question, $reponse, $config['provider'], 'ok', '');

	return [
		'reponse' => $reponse,
		'contextes' => $contextes,
	];
}

function basile_config(): array {
	include_spip('inc/config');

	return [
		'provider'               => lire_config('basile/provider', 'albert'),
		// albert
		'albert_api_url'         => lire_config('basile/albert_api_url', 'https://albert.api.etalab.gouv.fr/v1/chat/completions'),
		'albert_api_key'         => lire_config('basile/albert_api_key', ''),
		'albert_model'           => lire_config('basile/albert_model', ''),
		// openai
		'openai_api_key'         => lire_config('basile/openai_api_key', ''),
		'openai_model'           => lire_config('basile/openai_model', 'gpt-4o-mini'),
		// anthropic
		'anthropic_api_key'      => lire_config('basile/anthropic_api_key', ''),
		'anthropic_model'        => lire_config('basile/anthropic_model', 'claude-haiku-5-5'),
		// mistral
		'mistral_api_key'        => lire_config('basile/mistral_api_key', ''),
		'mistral_model'          => lire_config('basile/mistral_model', 'mistral-small-latest'),
		// openai-compatible générique
		'openai_compat_api_url'  => lire_config('basile/openai_compat_api_url', ''),
		'openai_compat_api_key'  => lire_config('basile/openai_compat_api_key', ''),
		'openai_compat_model'    => lire_config('basile/openai_compat_model', ''),
		// ollama
		'ollama_url'             => lire_config('basile/ollama_url', 'http://127.0.0.1:11434/api/chat'),
		'ollama_model'           => lire_config('basile/ollama_model', 'llama3.1'),
		// embeddings vectoriels
		'embedding_api_url'      => lire_config('basile/embedding_api_url', ''),
		'embedding_api_key'      => lire_config('basile/embedding_api_key', ''),
		'embedding_model'        => lire_config('basile/embedding_model', ''),
		'embedding_seuil'        => (float) lire_config('basile/embedding_seuil', 0.3),
		// commun
		'api_timeout'            => (int) lire_config('basile/api_timeout', 20),
		'id_rubriques'           => lire_config('basile/id_rubriques', ''),
		'max_question'           => (int) lire_config('basile/max_question', 1000),
		'max_contextes'          => (int) lire_config('basile/max_contextes', 6),
		'recherche_score_minimum'  => (int) lire_config('basile/recherche_score_minimum', 1),
		'recherche_limite_articles' => (int) lire_config('basile/recherche_limite_articles', 500),
		'quota_jour'             => (int) lire_config('basile/quota_jour', 50),
		'mode_test'              => lire_config('basile/mode_test', ''),
	];
}

function basile_reponse_refus(): string {
	return _T('basile:reponse_refus');
}

/**
 * Articles fournis à l'IA pour cette réponse, sans doublon.
 * Vide si l'IA a répondu qu'elle ne trouvait rien.
 */
function basile_sources(string $reponse, array $contextes): array {
	$normaliser = static fn(string $texte): string => str_replace('’', "'", $texte);
	if (strpos($normaliser($reponse), $normaliser(basile_reponse_refus())) !== false) {
		return [];
	}

	$sources = [];
	foreach ($contextes as $contexte) {
		$sources[$contexte['id']] ??= ['titre' => $contexte['titre'], 'url' => $contexte['url']];
	}

	return array_values($sources);
}

function basile_reponse_test(array $contextes): string {
	$titres = array_map(static function (array $contexte): string {
		return '- ' . $contexte['titre'];
	}, $contextes);

	return _T('basile:reponse_mode_test') . "\n" . implode("\n", $titres);
}
