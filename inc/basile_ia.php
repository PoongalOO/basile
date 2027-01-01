<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function basile_appeler_ia(string $question, array $contextes, array $config): string {
	switch ($config['provider']) {
		case 'ollama':
			return basile_appeler_ollama($question, $contextes, $config);
		case 'anthropic':
			return basile_appeler_anthropic($question, $contextes, $config);
		default: // albert, openai, mistral, openai_compat
			return basile_appeler_openai_compat($question, $contextes, $config);
	}
}

/**
 * Nom du site en texte brut, pour situer l'assistant. Vide s'il n'est pas défini.
 */
function basile_nom_site(): string {
	$nom = trim((string) ($GLOBALS['meta']['nom_site'] ?? ''));
	if ($nom === '') {
		return '';
	}

	include_spip('inc/texte');

	// textebrut() laisse des entités comme &amp;
	$nom = html_entity_decode(textebrut(typo($nom)), ENT_QUOTES, 'UTF-8');

	return trim(preg_replace('/\s+/u', ' ', $nom));
}

function basile_prompt_systeme(): string {
	$nom_site = basile_nom_site();

	return "Tu es Basile, l'assistant IA du site" . ($nom_site !== '' ? ' "' . $nom_site . '"' : '') . ".\n"
		. "Tu dois d'abord chercher la reponse dans les contextes fournis.\n"
		. "Reponds uniquement avec les informations presentes dans ces contextes.\n"
		. "Une definition, une equivalence de sigle comme 'ABC = ...', un titre ou une phrase du contexte sont des elements suffisants pour repondre.\n"
		. "Ne refuse que si aucun contexte fourni ne contient d'element utile pour la question.\n"
		. "Si tu dois refuser, reponds exactement : \""
		. basile_reponse_refus()
		. "\"\n"
		. "N'invente rien. Ne reponds pas aux questions generales. Reponds en francais.";
}

function basile_prompt_utilisateur(string $question, array $contextes): string {
	$blocs = [];
	foreach ($contextes as $index => $contexte) {
		$blocs[] = '[Contexte ' . ($index + 1) . '] '
			. $contexte['titre'] . "\n"
			. $contexte['url'] . "\n"
			. $contexte['extrait'];
	}

	return "Contextes disponibles :\n" . implode("\n\n", $blocs) . "\n\n"
		. "Question utilisateur :\n" . $question . "\n\n"
		. "Consigne : reponds a la question en extrayant la reponse des contextes ci-dessus. Pour une question sur la signification d'un sigle, utilise les equivalences presentes dans le contexte.";
}

function basile_appeler_openai_compat(string $question, array $contextes, array $config): string {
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
		throw new RuntimeException(_T('basile:erreur_cle_api'));
	}

	$payload = [
		'messages' => [
			['role' => 'system', 'content' => basile_prompt_systeme()],
			['role' => 'user', 'content' => basile_prompt_utilisateur($question, $contextes)],
		],
		'temperature' => 0.1,
	];
	if (!empty($model)) {
		$payload['model'] = $model;
	}

	$reponse = basile_post_json($url, $payload, [
		'Authorization' => 'Bearer ' . $key,
	], (int) $config['api_timeout']);

	return basile_extraire_reponse_ia((string) ($reponse['choices'][0]['message']['content'] ?? ''));
}

function basile_appeler_anthropic(string $question, array $contextes, array $config): string {
	$key = (string) ($config['anthropic_api_key'] ?? '');
	if (empty($key)) {
		throw new RuntimeException(_T('basile:erreur_cle_api'));
	}

	$model = (string) ($config['anthropic_model'] ?? 'claude-haiku-5-5');

	$payload = [
		'model'      => $model,
		'max_tokens' => 4096,
		'system'     => basile_prompt_systeme(),
		'messages'   => [
			['role' => 'user', 'content' => basile_prompt_utilisateur($question, $contextes)],
		],
	];

	$reponse = basile_post_json('https://api.anthropic.com/v1/messages', $payload, [
		'x-api-key'         => $key,
		'anthropic-version' => '2023-06-01',
	], (int) $config['api_timeout']);

	return basile_extraire_reponse_ia(basile_texte_anthropic($reponse));
}

/**
 * Réunit les blocs de texte : la réponse peut commencer par un bloc de réflexion.
 */
function basile_texte_anthropic(array $reponse): string {
	$textes = [];
	foreach ((array) ($reponse['content'] ?? []) as $bloc) {
		if (($bloc['type'] ?? '') === 'text') {
			$textes[] = (string) ($bloc['text'] ?? '');
		}
	}

	return implode('', $textes);
}

function basile_appeler_ollama(string $question, array $contextes, array $config): string {
	$payload = [
		'model'    => $config['ollama_model'],
		'stream'   => false,
		'messages' => [
			['role' => 'system', 'content' => basile_prompt_systeme()],
			['role' => 'user', 'content' => basile_prompt_utilisateur($question, $contextes)],
		],
		'options' => [
			'temperature' => 0.1,
		],
	];

	$reponse = basile_post_json($config['ollama_url'], $payload, [], (int) $config['api_timeout']);

	return basile_extraire_reponse_ia((string) ($reponse['message']['content'] ?? ''));
}

function basile_post_json(string $url, array $payload, array $headers = [], int $timeout = 20): array {
	$datas = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
	if ($datas === false) {
		spip_log('Erreur encodage JSON Basile : ' . json_last_error_msg(), 'basile.' . _LOG_ERREUR);
		throw new RuntimeException(_T('basile:erreur_api'));
	}

	$headers['Content-Type'] = 'application/json';
	$reponse = basile_envoyer_post($url, $datas, $headers, max(1, $timeout));
	if (!is_array($reponse)) {
		spip_log('Erreur HTTP IA Basile : service injoignable ' . $url, 'basile.' . _LOG_ERREUR);
		throw new RuntimeException(_T('basile:erreur_api_indisponible'));
	}

	$status = (int) ($reponse['status'] ?? 0);
	$page   = (string) ($reponse['page'] ?? '');

	if ($status === 0) {
		spip_log('Erreur HTTP IA Basile : statut 0 depuis ' . $url, 'basile.' . _LOG_ERREUR);
		throw new RuntimeException(_T('basile:erreur_api_indisponible'));
	}

	if ($status >= 300) {
		spip_log('Erreur HTTP IA Basile : statut ' . $status . ' ; corps : ' . substr($page, 0, 500), 'basile.' . _LOG_ERREUR);
		if (in_array($status, [401, 403], true)) {
			throw new RuntimeException(_T('basile:erreur_api_auth'));
		}
		throw new RuntimeException(_T('basile:erreur_api'));
	}

	if ($page === '') {
		spip_log('Erreur HTTP IA Basile : reponse vide depuis ' . $url, 'basile.' . _LOG_ERREUR);
		throw new RuntimeException(_T('basile:erreur_api'));
	}

	$json = json_decode($page, true);
	if (!is_array($json)) {
		throw new RuntimeException(_T('basile:erreur_api_json'));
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
function basile_envoyer_post(string $url, string $datas, array $headers, int $timeout) {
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
		spip_log('Erreur cURL Basile : ' . curl_error($curl), 'basile.' . _LOG_ERREUR);
		return false;
	}

	return [
		'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
		'page'   => $page,
	];
}

function basile_extraire_reponse_ia(string $contenu): string {
	$contenu = trim($contenu);
	if ($contenu === '') {
		throw new RuntimeException(_T('basile:erreur_api_reponse_vide'));
	}

	return $contenu;
}
