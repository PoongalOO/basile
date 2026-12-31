<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function ccn_chatbot_appeler_ia(string $question, array $contextes, array $config): string {
	switch ($config['provider']) {
		case 'ollama':
			return ccn_chatbot_appeler_ollama($question, $contextes, $config);
		case 'anthropic':
			return ccn_chatbot_appeler_anthropic($question, $contextes, $config);
		default: // albert, openai, mistral, openai_compat
			return ccn_chatbot_appeler_openai_compat($question, $contextes, $config);
	}
}

function ccn_chatbot_prompt_systeme(): string {
	return "Tu es Basile, l'assistant IA interne du projet CCN.\n"
		. "Tu dois d'abord chercher la reponse dans les contextes fournis.\n"
		. "Reponds uniquement avec les informations presentes dans ces contextes.\n"
		. "Une definition, une equivalence de sigle comme 'CCN = ...', un titre ou une phrase du contexte sont des elements suffisants pour repondre.\n"
		. "Ne refuse que si aucun contexte fourni ne contient d'element utile pour la question.\n"
		. "Si tu dois refuser, reponds exactement : \""
		. ccn_chatbot_reponse_refus()
		. "\"\n"
		. "N'invente rien. Ne reponds pas aux questions generales. Reponds en francais.";
}

function ccn_chatbot_prompt_utilisateur(string $question, array $contextes): string {
	$blocs = [];
	foreach ($contextes as $index => $contexte) {
		$blocs[] = '[Contexte ' . ($index + 1) . '] '
			. $contexte['titre'] . "\n"
			. $contexte['url'] . "\n"
			. $contexte['extrait'];
	}

	return "Contextes CCN disponibles :\n" . implode("\n\n", $blocs) . "\n\n"
		. "Question utilisateur :\n" . $question . "\n\n"
		. "Consigne : reponds a la question en extrayant la reponse des contextes ci-dessus. Pour une question sur la signification d'un sigle, utilise les equivalences presentes dans le contexte.";
}

function ccn_chatbot_appeler_openai_compat(string $question, array $contextes, array $config): string {
	switch ($config['provider']) {
		case 'openai':
			$url   = 'https://api.openai.com/v1/chat/completions';
			$key   = (string) ($config['openai_api_key'] ?? '');
			$model = (string) ($config['openai_model'] ?? 'gpt-4o-mini');
			break;
		case 'mistral':
			$url   = 'https://api.mistral.ai/v1/chat/completions';
			$key   = (string) ($config['mistral_api_key'] ?? '');
			$model = (string) ($config['mistral_model'] ?? 'mistral-small-latest');
			break;
		case 'openai_compat':
			$url   = (string) ($config['openai_compat_api_url'] ?? '');
			$key   = (string) ($config['openai_compat_api_key'] ?? '');
			$model = (string) ($config['openai_compat_model'] ?? '');
			break;
		default: // albert
			$url   = (string) ($config['albert_api_url'] ?? '');
			$key   = (string) ($config['albert_api_key'] ?? '');
			$model = (string) ($config['albert_model'] ?? '');
	}

	if (empty($key)) {
		throw new RuntimeException(_T('ccn_chatbot:erreur_cle_api'));
	}

	$payload = [
		'messages' => [
			['role' => 'system', 'content' => ccn_chatbot_prompt_systeme()],
			['role' => 'user', 'content' => ccn_chatbot_prompt_utilisateur($question, $contextes)],
		],
		'temperature' => 0.1,
	];
	if (!empty($model)) {
		$payload['model'] = $model;
	}

	$reponse = ccn_chatbot_post_json($url, $payload, [
		'Authorization' => 'Bearer ' . $key,
	], (int) $config['api_timeout']);

	return ccn_chatbot_extraire_reponse_ia((string) ($reponse['choices'][0]['message']['content'] ?? ''));
}

function ccn_chatbot_appeler_anthropic(string $question, array $contextes, array $config): string {
	$key = (string) ($config['anthropic_api_key'] ?? '');
	if (empty($key)) {
		throw new RuntimeException(_T('ccn_chatbot:erreur_cle_api'));
	}

	$model = (string) ($config['anthropic_model'] ?? 'claude-haiku-4-5-20251001');

	$payload = [
		'model'      => $model,
		'max_tokens' => 1024,
		'system'     => ccn_chatbot_prompt_systeme(),
		'messages'   => [
			['role' => 'user', 'content' => ccn_chatbot_prompt_utilisateur($question, $contextes)],
		],
	];

	$reponse = ccn_chatbot_post_json('https://api.anthropic.com/v1/messages', $payload, [
		'x-api-key'         => $key,
		'anthropic-version' => '2023-06-01',
	], (int) $config['api_timeout']);

	return ccn_chatbot_extraire_reponse_ia((string) ($reponse['content'][0]['text'] ?? ''));
}

function ccn_chatbot_appeler_ollama(string $question, array $contextes, array $config): string {
	$payload = [
		'model'    => $config['ollama_model'],
		'stream'   => false,
		'messages' => [
			['role' => 'system', 'content' => ccn_chatbot_prompt_systeme()],
			['role' => 'user', 'content' => ccn_chatbot_prompt_utilisateur($question, $contextes)],
		],
		'options' => [
			'temperature' => 0.1,
		],
	];

	$reponse = ccn_chatbot_post_json($config['ollama_url'], $payload, [], (int) $config['api_timeout']);

	return ccn_chatbot_extraire_reponse_ia((string) ($reponse['message']['content'] ?? ''));
}

function ccn_chatbot_post_json(string $url, array $payload, array $headers = [], int $timeout = 20): array {
	$datas = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
	if ($datas === false) {
		spip_log('Erreur encodage JSON chatbot CCN : ' . json_last_error_msg(), 'ccn_chatbot.' . _LOG_ERREUR);
		throw new RuntimeException(_T('ccn_chatbot:erreur_api'));
	}

	$headers['Content-Type'] = 'application/json';
	$reponse = ccn_chatbot_envoyer_post($url, $datas, $headers, max(1, $timeout));
	if (!is_array($reponse)) {
		spip_log('Erreur HTTP IA chatbot CCN : service injoignable ' . $url, 'ccn_chatbot.' . _LOG_ERREUR);
		throw new RuntimeException(_T('ccn_chatbot:erreur_api_indisponible'));
	}

	$status = (int) ($reponse['status'] ?? 0);
	$page   = (string) ($reponse['page'] ?? '');

	if ($status === 0) {
		spip_log('Erreur HTTP IA chatbot CCN : statut 0 depuis ' . $url, 'ccn_chatbot.' . _LOG_ERREUR);
		throw new RuntimeException(_T('ccn_chatbot:erreur_api_indisponible'));
	}

	if ($status >= 300) {
		spip_log('Erreur HTTP IA chatbot CCN : statut ' . $status . ' ; corps : ' . substr($page, 0, 500), 'ccn_chatbot.' . _LOG_ERREUR);
		if (in_array($status, [401, 403], true)) {
			throw new RuntimeException(_T('ccn_chatbot:erreur_api_auth'));
		}
		throw new RuntimeException(_T('ccn_chatbot:erreur_api'));
	}

	if ($page === '') {
		spip_log('Erreur HTTP IA chatbot CCN : reponse vide depuis ' . $url, 'ccn_chatbot.' . _LOG_ERREUR);
		throw new RuntimeException(_T('ccn_chatbot:erreur_api'));
	}

	$json = json_decode($page, true);
	if (!is_array($json)) {
		throw new RuntimeException(_T('ccn_chatbot:erreur_api_json'));
	}

	return $json;
}

/**
 * Envoie la requête en respectant le timeout configuré.
 * recuperer_url() n'accepte pas de timeout (10 s fixées par une constante SPIP) :
 * elle ne sert que de secours si l'extension cURL est absente.
 * Les redirections ne sont pas suivies, pour ne pas transmettre la clé API ailleurs.
 *
 * @return array|false tableau ['status' => int, 'page' => string], ou false en cas d'échec
 */
function ccn_chatbot_envoyer_post(string $url, string $datas, array $headers, int $timeout) {
	include_spip('inc/distant');

	if (!function_exists('curl_init')) {
		return recuperer_url($url, [
			'methode'    => 'POST',
			'datas'      => $datas,
			'headers'    => $headers,
			'taille_max' => 5 * 1024 * 1024,
		]);
	}

	$lignes = [];
	foreach ($headers as $nom => $valeur) {
		$lignes[] = $nom . ': ' . $valeur;
	}

	$curl = curl_init($url);
	curl_setopt_array($curl, [
		CURLOPT_POST           => true,
		CURLOPT_POSTFIELDS     => $datas,
		CURLOPT_HTTPHEADER     => $lignes,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
		CURLOPT_TIMEOUT        => $timeout,
		CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
	]);

	$proxy = need_proxy((string) parse_url($url, PHP_URL_HOST));
	if ($proxy) {
		curl_setopt($curl, CURLOPT_PROXY, $proxy);
	}

	$page = curl_exec($curl);
	if ($page === false) {
		spip_log('Erreur cURL chatbot CCN : ' . curl_error($curl), 'ccn_chatbot.' . _LOG_ERREUR);
		return false;
	}

	return [
		'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
		'page'   => $page,
	];
}

function ccn_chatbot_extraire_reponse_ia(string $contenu): string {
	$contenu = trim($contenu);
	if ($contenu === '') {
		throw new RuntimeException(_T('ccn_chatbot:erreur_api_reponse_vide'));
	}

	return $contenu;
}
