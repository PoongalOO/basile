<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function formulaires_configurer_ccn_chatbot_charger_dist(): array {
	if (!autoriser('configurer', 'ccn_chatbot')) {
		return ['editable' => false, 'message_erreur' => _T('ccn_chatbot:acces_interdit')];
	}

	include_spip('inc/config');

	return [
		'editable'                      => true,
		'provider'                      => lire_config('ccn_chatbot/provider', 'albert'),
		// albert
		'albert_api_url'                => lire_config('ccn_chatbot/albert_api_url', 'https://albert.api.etalab.gouv.fr/v1/chat/completions'),
		'albert_api_key'                => '',
		'albert_api_key_configuree'     => lire_config('ccn_chatbot/albert_api_key', '') !== '',
		'albert_model'                  => lire_config('ccn_chatbot/albert_model', ''),
		// openai
		'openai_api_key'                => '',
		'openai_api_key_configuree'     => lire_config('ccn_chatbot/openai_api_key', '') !== '',
		'openai_model'                  => lire_config('ccn_chatbot/openai_model', 'gpt-4o-mini'),
		// anthropic
		'anthropic_api_key'             => '',
		'anthropic_api_key_configuree'  => lire_config('ccn_chatbot/anthropic_api_key', '') !== '',
		'anthropic_model'               => lire_config('ccn_chatbot/anthropic_model', 'claude-haiku-4-5-20251001'),
		// mistral
		'mistral_api_key'               => '',
		'mistral_api_key_configuree'    => lire_config('ccn_chatbot/mistral_api_key', '') !== '',
		'mistral_model'                 => lire_config('ccn_chatbot/mistral_model', 'mistral-small-latest'),
		// openai-compatible générique
		'openai_compat_api_url'         => lire_config('ccn_chatbot/openai_compat_api_url', ''),
		'openai_compat_api_key'         => '',
		'openai_compat_api_key_configuree' => lire_config('ccn_chatbot/openai_compat_api_key', '') !== '',
		'openai_compat_model'           => lire_config('ccn_chatbot/openai_compat_model', ''),
		// ollama
		'ollama_url'                    => lire_config('ccn_chatbot/ollama_url', 'http://127.0.0.1:11434/api/chat'),
		'ollama_model'                  => lire_config('ccn_chatbot/ollama_model', 'llama3.1'),
		// embeddings vectoriels
		'embedding_api_url'             => lire_config('ccn_chatbot/embedding_api_url', ''),
		'embedding_api_key'             => '',
		'embedding_api_key_configuree'  => lire_config('ccn_chatbot/embedding_api_key', '') !== '',
		'embedding_model'               => lire_config('ccn_chatbot/embedding_model', ''),
		'embedding_seuil'               => lire_config('ccn_chatbot/embedding_seuil', 0.3),
		// commun
		'api_timeout'                   => lire_config('ccn_chatbot/api_timeout', 20),
		'id_rubriques'                  => lire_config('ccn_chatbot/id_rubriques', ''),
		'auteurs_autorises'             => lire_config('ccn_chatbot/auteurs_autorises', ''),
		'max_question'                  => lire_config('ccn_chatbot/max_question', 1000),
		'max_contextes'                 => lire_config('ccn_chatbot/max_contextes', 6),
		'recherche_score_minimum'       => lire_config('ccn_chatbot/recherche_score_minimum', 1),
		'recherche_limite_articles'     => lire_config('ccn_chatbot/recherche_limite_articles', 500),
		'quota_jour'                    => lire_config('ccn_chatbot/quota_jour', 50),
		'mode_test'                     => lire_config('ccn_chatbot/mode_test', ''),
	];
}

function formulaires_configurer_ccn_chatbot_verifier_dist(): array {
	$erreurs = [];

	if (!autoriser('configurer', 'ccn_chatbot')) {
		$erreurs['message_erreur'] = _T('ccn_chatbot:acces_interdit');
	}

	if (!in_array(_request('provider'), ['albert', 'ollama', 'openai', 'anthropic', 'mistral', 'openai_compat'], true)) {
		$erreurs['provider'] = _T('ccn_chatbot:erreur_provider');
	}

	$seuil = (float) _request('embedding_seuil');
	if (_request('embedding_api_url') !== '' && ($seuil <= 0.0 || $seuil > 1.0)) {
		$erreurs['embedding_seuil'] = _T('ccn_chatbot:erreur_embedding_seuil');
	}

	foreach (['api_timeout', 'max_question', 'max_contextes', 'recherche_score_minimum', 'recherche_limite_articles', 'quota_jour'] as $champ) {
		if ((int) _request($champ) <= 0) {
			$erreurs[$champ] = _T('ccn_chatbot:erreur_nombre_positif');
		}
	}

	return $erreurs;
}

function formulaires_configurer_ccn_chatbot_traiter_dist(): array {
	if (!autoriser('configurer', 'ccn_chatbot')) {
		return ['message_erreur' => _T('ccn_chatbot:acces_interdit')];
	}

	include_spip('inc/config');

	// Conserver les clés existantes si le champ est laissé vide
	$ancienne_cle_embedding    = (string) lire_config('ccn_chatbot/embedding_api_key', '');
	$ancienne_cle_albert       = (string) lire_config('ccn_chatbot/albert_api_key', '');
	$ancienne_cle_openai       = (string) lire_config('ccn_chatbot/openai_api_key', '');
	$ancienne_cle_anthropic    = (string) lire_config('ccn_chatbot/anthropic_api_key', '');
	$ancienne_cle_mistral      = (string) lire_config('ccn_chatbot/mistral_api_key', '');
	$ancienne_cle_compat       = (string) lire_config('ccn_chatbot/openai_compat_api_key', '');

	$nouvelle_cle_embedding = trim((string) _request('embedding_api_key'));
	$nouvelle_cle_albert    = trim((string) _request('albert_api_key'));
	$nouvelle_cle_openai    = trim((string) _request('openai_api_key'));
	$nouvelle_cle_anthropic = trim((string) _request('anthropic_api_key'));
	$nouvelle_cle_mistral   = trim((string) _request('mistral_api_key'));
	$nouvelle_cle_compat    = trim((string) _request('openai_compat_api_key'));

	$config = [
		'provider'                 => (string) _request('provider'),
		// embeddings vectoriels
		'embedding_api_url'        => trim((string) _request('embedding_api_url')),
		'embedding_api_key'        => $nouvelle_cle_embedding !== '' ? $nouvelle_cle_embedding : $ancienne_cle_embedding,
		'embedding_model'          => trim((string) _request('embedding_model')),
		'embedding_seuil'          => max(0.01, min(1.0, (float) _request('embedding_seuil'))),
		// albert
		'albert_api_url'           => trim((string) _request('albert_api_url')),
		'albert_api_key'           => $nouvelle_cle_albert !== '' ? $nouvelle_cle_albert : $ancienne_cle_albert,
		'albert_model'             => trim((string) _request('albert_model')),
		// openai
		'openai_api_key'           => $nouvelle_cle_openai !== '' ? $nouvelle_cle_openai : $ancienne_cle_openai,
		'openai_model'             => trim((string) _request('openai_model')),
		// anthropic
		'anthropic_api_key'        => $nouvelle_cle_anthropic !== '' ? $nouvelle_cle_anthropic : $ancienne_cle_anthropic,
		'anthropic_model'          => trim((string) _request('anthropic_model')),
		// mistral
		'mistral_api_key'          => $nouvelle_cle_mistral !== '' ? $nouvelle_cle_mistral : $ancienne_cle_mistral,
		'mistral_model'            => trim((string) _request('mistral_model')),
		// openai-compatible générique
		'openai_compat_api_url'    => trim((string) _request('openai_compat_api_url')),
		'openai_compat_api_key'    => $nouvelle_cle_compat !== '' ? $nouvelle_cle_compat : $ancienne_cle_compat,
		'openai_compat_model'      => trim((string) _request('openai_compat_model')),
		// ollama
		'ollama_url'               => trim((string) _request('ollama_url')),
		'ollama_model'             => trim((string) _request('ollama_model')),
		// commun
		'api_timeout'              => max(1, (int) _request('api_timeout')),
		'id_rubriques'             => trim((string) _request('id_rubriques')),
		'auteurs_autorises'        => trim((string) _request('auteurs_autorises')),
		'max_question'             => max(1, (int) _request('max_question')),
		'max_contextes'            => max(1, (int) _request('max_contextes')),
		'recherche_score_minimum'  => max(1, (int) _request('recherche_score_minimum')),
		'recherche_limite_articles' => max(1, (int) _request('recherche_limite_articles')),
		'quota_jour'               => max(1, (int) _request('quota_jour')),
		'mode_test'                => _request('mode_test') === 'on' ? 'on' : '',
	];

	ecrire_config('ccn_chatbot', $config);

	return ['message_ok' => _T('ccn_chatbot:message_config_ok')];
}
