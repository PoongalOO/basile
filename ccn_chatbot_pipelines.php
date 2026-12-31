<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Insère le widget avec son CSS et son JS.
 * Tout passe par affichage_final, exécuté à chaque requête : #INSERT_HEAD est mis en
 * cache avec la page, donc partagé entre visiteurs autorisés et non autorisés.
 */
function ccn_chatbot_affichage_final($flux) {
	include_spip('inc/autoriser');

	if (ccn_chatbot_est_espace_prive()) {
		return $flux;
	}

	if (!autoriser('utiliser', 'ccnchatbot')) {
		return $flux;
	}

	if (stripos($flux, '</body>') === false || stripos($flux, 'id="ccn-chatbot"') !== false) {
		return $flux;
	}

	$widget = recuperer_fond('inclure/ccn_chatbot_widget');

	return str_ireplace('</body>', ccn_chatbot_assets() . $widget . '</body>', $flux);
}

function ccn_chatbot_assets(): string {
	include_spip('inc/filtres');
	$assets = '';

	$css = find_in_path('css/ccn_chatbot.css');
	if ($css) {
		$assets .= '<link rel="stylesheet" href="' . timestamp($css) . '" />';
	}
	$js = find_in_path('javascript/ccn_chatbot.js');
	if ($js) {
		$assets .= '<script src="' . timestamp($js) . '" defer></script>';
	}

	return $assets;
}

/**
 * Réindexation automatique d'un article après chaque modification publiée.
 * Retire de l'index les articles dépubliés ou hors périmètre CCN.
 */
function ccn_chatbot_post_edition($flux) {
	$table = $flux['args']['table'] ?? '';
	if ($table !== 'spip_articles') {
		return $flux;
	}

	$id_article = (int) ($flux['args']['id_objet'] ?? 0);
	if ($id_article <= 0) {
		return $flux;
	}

	include_spip('inc/ccn_chatbot');
	include_spip('inc/ccn_chatbot_index');

	ccn_chatbot_reindexer_article_par_id($id_article, ccn_chatbot_config());

	return $flux;
}

function ccn_chatbot_est_espace_prive(): bool {
	if (function_exists('test_espace_prive') && test_espace_prive()) {
		return true;
	}

	if (defined('_DIR_RESTREINT') && _DIR_RESTREINT === '') {
		return true;
	}

	$uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
	return $uri !== '' && strpos($uri, '/ecrire/') !== false;
}

function ccn_chatbot_taches_generales_cron($taches) {
	$taches['ccn_chatbot_purger_logs'] = 24 * 3600;

	return $taches;
}
