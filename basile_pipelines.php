<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Insère le widget avec son CSS et son JS.
 * Tout passe par affichage_final, exécuté à chaque requête : #INSERT_HEAD est mis en
 * cache avec la page, donc partagé entre visiteurs autorisés et non autorisés.
 */
function basile_affichage_final($flux) {
	include_spip('inc/autoriser');

	if (basile_est_espace_prive()) {
		return $flux;
	}

	if (!autoriser('utiliser', 'basile')) {
		return $flux;
	}

	if (stripos($flux, '</body>') === false || stripos($flux, 'id="basile"') !== false) {
		return $flux;
	}

	include_spip('inc/config');
	$widget = recuperer_fond('inclure/basile_widget', [
		'max_question' => max(1, (int) lire_config('basile/max_question', 1000)),
	]);

	return str_ireplace('</body>', basile_assets() . $widget . '</body>', $flux);
}

function basile_assets(): string {
	include_spip('inc/filtres');
	$assets = '';

	$css = find_in_path('css/basile.css');
	if ($css) {
		$assets .= '<link rel="stylesheet" href="' . timestamp($css) . '" />';
	}
	$js = find_in_path('javascript/basile.js');
	if ($js) {
		$assets .= '<script src="' . timestamp($js) . '" defer></script>';
	}

	return $assets;
}

/**
 * Réindexation automatique d'un article après chaque modification publiée.
 * Retire de l'index les articles dépubliés ou hors périmètre CCN.
 */
function basile_post_edition($flux) {
	$table = $flux['args']['table'] ?? '';
	if ($table !== 'spip_articles') {
		return $flux;
	}

	$id_article = (int) ($flux['args']['id_objet'] ?? 0);
	if ($id_article <= 0) {
		return $flux;
	}

	include_spip('inc/basile');
	include_spip('inc/basile_index');

	basile_reindexer_article_par_id($id_article, basile_config());

	return $flux;
}

function basile_est_espace_prive(): bool {
	if (function_exists('test_espace_prive') && test_espace_prive()) {
		return true;
	}

	if (defined('_DIR_RESTREINT') && _DIR_RESTREINT === '') {
		return true;
	}

	$uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
	return $uri !== '' && strpos($uri, '/ecrire/') !== false;
}

function basile_taches_generales_cron($taches) {
	$taches['basile_purger_logs'] = 24 * 3600;
	$taches['basile_embeddings'] = 3600;

	return $taches;
}
