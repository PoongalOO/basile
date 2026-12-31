<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function basile_rechercher_contextes(string $question, int $limite = 6): array {
	include_spip('base/abstract_sql');
	include_spip('inc/config');
	include_spip('inc/filtres');
	include_spip('inc/texte');

	// Recherche vectorielle en priorité si configurée
	include_spip('inc/basile_embeddings');
	$config_emb = [
		'embedding_api_url' => lire_config('basile/embedding_api_url', ''),
		'embedding_api_key' => lire_config('basile/embedding_api_key', ''),
		'embedding_model'   => lire_config('basile/embedding_model', ''),
		'embedding_seuil'   => (float) lire_config('basile/embedding_seuil', 0.3),
		'api_timeout'       => (int) lire_config('basile/api_timeout', 20),
		'id_rubriques'      => lire_config('basile/id_rubriques', ''),
	];
	if (basile_embedding_disponible($config_emb)) {
		$resultats_vect = basile_chercher_par_vecteur($question, $limite, $config_emb);
		if ($resultats_vect) {
			return $resultats_vect;
		}
	}

	$mots = basile_mots_question($question);
	if (!$mots) {
		return [];
	}

	$where = ['statut=' . sql_quote('publie')];
	$id_rubriques = basile_liste_ids(lire_config('basile/id_rubriques', ''));
	if ($id_rubriques) {
		$where[] = sql_in('id_rubrique', basile_rubriques_avec_descendantes($id_rubriques));
	}

	$limite_articles = max(1, (int) lire_config('basile/recherche_limite_articles', 500));
	$score_minimum = max(1, (int) lire_config('basile/recherche_score_minimum', 1));

	$articles = sql_allfetsel(
		'id_article, id_rubrique, titre, surtitre, soustitre, chapo, texte, ps, date, maj',
		'spip_articles',
		$where,
		'',
		'date DESC',
		'0,' . $limite_articles
	);

	$articles = basile_articles_avec_index($articles);

	$scores = [];
	foreach ($articles as $rang => $article) {
		$score = basile_score_article($article, $mots);
		if ($score >= $score_minimum) {
			$scores[$rang] = $score;
		}
	}
	arsort($scores);

	$resultats = [];
	foreach ($scores as $rang => $score) {
		$article = $articles[$rang];
		if (!basile_article_visible((int) $article['id_article'])) {
			continue;
		}

		$resultats[] = [
			'type' => 'article',
			'id' => (int) $article['id_article'],
			'id_rubrique' => (int) $article['id_rubrique'],
			'titre' => textebrut(supprimer_numero($article['titre'])),
			'url' => url_absolue(generer_url_entite((int) $article['id_article'], 'article')),
			'extrait' => basile_extrait(basile_article_texte($article), $mots),
			'score' => $score,
		];
		if (count($resultats) >= max(1, $limite)) {
			break;
		}
	}

	return $resultats;
}

/**
 * Indique si la personne connectée peut lire cet article sur le site public.
 * autoriser('voir') prend en compte les plugins d'accès restreint.
 */
function basile_article_visible(int $id_article): bool {
	include_spip('base/abstract_sql');
	include_spip('inc/autoriser');

	$article = sql_fetsel('statut, date', 'spip_articles', 'id_article=' . $id_article);
	if (!$article || $article['statut'] !== 'publie') {
		return false;
	}

	$masquer_postdates = ($GLOBALS['meta']['post_dates'] ?? '') === 'non';
	if ($masquer_postdates && basile_est_postdate((string) $article['date'], time())) {
		return false;
	}

	return (bool) autoriser('voir', 'article', $id_article);
}

function basile_est_postdate(string $date, int $maintenant): bool {
	$publication = strtotime($date);

	return $publication !== false && $publication > $maintenant;
}

function basile_mots_question(string $question): array {
	$question = strtolower(translitteration($question));
	$mots = preg_split('/[^a-z0-9]+/', $question) ?: [];
	$stop = ['avec', 'dans', 'des', 'est', 'les', 'une', 'que', 'qui', 'quoi', 'pour', 'sur', 'pas', 'plus', 'comment'];

	return array_values(array_unique(array_filter($mots, static function (string $mot) use ($stop): bool {
		return strlen($mot) >= 3 && !in_array($mot, $stop, true);
	})));
}

function basile_articles_avec_index(array $articles): array {
	if (!$articles || !basile_table_index_disponible()) {
		return $articles;
	}

	basile_indexer_articles($articles);
	$index = basile_lire_index_articles(array_map('intval', array_column($articles, 'id_article')));

	foreach ($articles as &$article) {
		$id_article = (int) $article['id_article'];
		if (isset($index[$id_article])) {
			$article = array_merge($article, $index[$id_article]);
		}
	}
	unset($article);

	return $articles;
}

function basile_table_index_disponible(): bool {
	if (!function_exists('sql_showtable')) {
		return false;
	}

	$description = sql_showtable('spip_basile_index', true);
	return is_array($description) && !empty($description['field']);
}

function basile_indexer_articles(array $articles): void {
	$ids = array_values(array_unique(array_map('intval', array_column($articles, 'id_article'))));
	if (!$ids) {
		return;
	}

	$hashes = [];
	$existants = sql_allfetsel('id_article, hash_contenu', 'spip_basile_index', sql_in('id_article', $ids));
	foreach ($existants as $existant) {
		$hashes[(int) $existant['id_article']] = (string) $existant['hash_contenu'];
	}

	foreach ($articles as $article) {
		$id_article = (int) $article['id_article'];
		$hash = basile_hash_article($article);
		if (($hashes[$id_article] ?? '') === $hash) {
			continue;
		}

		$ligne = basile_ligne_index_article($article, $hash);
		if (isset($hashes[$id_article])) {
			// Contenu modifié : l'ancien embedding n'est plus valable, même si sa régénération échoue
			$ligne['modele_embedding'] = '';
			sql_updateq('spip_basile_index', $ligne, 'id_article=' . $id_article);
		} else {
			sql_insertq('spip_basile_index', $ligne);
		}
	}
}

function basile_lire_index_articles(array $ids): array {
	$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
	if (!$ids) {
		return [];
	}

	$lignes = sql_allfetsel(
		'id_article, titre_index, chapo_index, texte_index, texte_complet',
		'spip_basile_index',
		sql_in('id_article', $ids)
	);
	$index = [];
	foreach ($lignes as $ligne) {
		$index[(int) $ligne['id_article']] = $ligne;
	}

	return $index;
}

function basile_hash_article(array $article): string {
	$contenu = [
		$article['maj'] ?? '',
		$article['titre'] ?? '',
		$article['surtitre'] ?? '',
		$article['soustitre'] ?? '',
		$article['chapo'] ?? '',
		$article['texte'] ?? '',
		$article['ps'] ?? '',
	];

	return sha1(implode("\n", $contenu));
}

function basile_ligne_index_article(array $article, string $hash): array {
	return [
		'id_article'  => (int) $article['id_article'],
		'id_rubrique' => (int) ($article['id_rubrique'] ?? 0),
		'titre_index' => basile_nettoyer_texte(implode(' ', [
			$article['titre'] ?? '',
			$article['surtitre'] ?? '',
			$article['soustitre'] ?? '',
		])),
		'chapo_index' => basile_nettoyer_texte((string) ($article['chapo'] ?? '')),
		'texte_index' => basile_nettoyer_texte(implode(' ', [
			$article['texte'] ?? '',
			$article['ps'] ?? '',
		])),
		'texte_complet' => basile_article_texte_sans_index($article),
		'hash_contenu' => $hash,
		'date_index' => date('Y-m-d H:i:s'),
	];
}

function basile_article_texte(array $article): string {
	if (isset($article['texte_complet']) && $article['texte_complet'] !== '') {
		return (string) $article['texte_complet'];
	}

	return basile_article_texte_sans_index($article);
}

function basile_article_texte_sans_index(array $article): string {
	$texte = implode("\n", [
		$article['titre'] ?? '',
		$article['surtitre'] ?? '',
		$article['soustitre'] ?? '',
		$article['chapo'] ?? '',
		$article['texte'] ?? '',
		$article['ps'] ?? '',
	]);

	return basile_nettoyer_texte($texte);
}

function basile_score_article(array $article, array $mots): int {
	if (isset($article['titre_index'], $article['chapo_index'], $article['texte_index'])) {
		return 5 * basile_score_texte((string) $article['titre_index'], $mots)
			+ 3 * basile_score_texte((string) $article['chapo_index'], $mots)
			+ basile_score_texte((string) $article['texte_index'], $mots);
	}

	$champs = [
		'titre' => 5,
		'surtitre' => 5,
		'soustitre' => 5,
		'chapo' => 3,
		'texte' => 1,
		'ps' => 1,
	];
	$score = 0;

	foreach ($champs as $champ => $poids) {
		$score += $poids * basile_score_texte(basile_nettoyer_texte((string) ($article[$champ] ?? '')), $mots);
	}

	return $score;
}

/**
 * Compte les occurrences des mots dans un texte déjà nettoyé.
 */
function basile_score_texte(string $texte, array $mots): int {
	$normalise = basile_normaliser_texte($texte);
	$score = 0;

	foreach ($mots as $mot) {
		$score += preg_match_all('/(?<![a-z0-9])' . preg_quote($mot, '/') . '(?![a-z0-9])/', $normalise);
	}

	return $score;
}

/**
 * Extrait le passage du texte qui couvre le plus de mots distincts de la question.
 * Positions et longueurs sont en caractères : un accent n'est jamais coupé.
 * Sans correspondance, retourne le début du texte.
 */
function basile_extrait(string $texte, array $mots, int $longueur = 900): string {
	$total = mb_strlen($texte, 'UTF-8');
	if ($total <= $longueur) {
		return trim($texte);
	}

	$marge = min(240, intdiv($longueur, 4));
	$occurrences = basile_positions_mots($texte, $mots);
	$position = 0;
	$meilleur = [0, 0];
	$compte = [];
	$fin = 0;
	$nb = count($occurrences);

	// Fenêtre glissante : chaque occurrence est essayée comme début de passage
	for ($debut = 0; $debut < $nb; $debut++) {
		$limite = $occurrences[$debut]['position'] + $longueur - $marge;
		while ($fin < $nb && $occurrences[$fin]['position'] + $occurrences[$fin]['longueur'] <= $limite) {
			$mot = $occurrences[$fin]['mot'];
			$compte[$mot] = ($compte[$mot] ?? 0) + 1;
			$fin++;
		}

		$score = [count($compte), array_sum($compte)];
		if ($score > $meilleur) {
			$meilleur = $score;
			$position = $occurrences[$debut]['position'];
		}

		if ($fin > $debut) {
			$mot = $occurrences[$debut]['mot'];
			if (--$compte[$mot] === 0) {
				unset($compte[$mot]);
			}
		} else {
			$fin = $debut + 1;
		}
	}

	$depart = min(max(0, $position - $marge), $total - $longueur);

	return trim(mb_substr($texte, $depart, $longueur, 'UTF-8'));
}

/**
 * Localise les mots (déjà normalisés) dans le texte original, en caractères.
 */
function basile_positions_mots(string $texte, array $mots): array {
	if (!$mots || !preg_match_all('/[\p{L}\p{M}\p{N}]+/u', $texte, $trouves, PREG_OFFSET_CAPTURE)) {
		return [];
	}

	$recherches = array_fill_keys($mots, true);
	$normalises = [];
	$positions = [];
	$octet = 0;
	$caractere = 0;

	foreach ($trouves[0] as [$brut, $offset]) {
		$normalises[$brut] ??= strtolower(translitteration($brut));
		$mot = $normalises[$brut];
		if (!isset($recherches[$mot])) {
			continue;
		}

		$caractere += mb_strlen(substr($texte, $octet, $offset - $octet), 'UTF-8');
		$octet = $offset;
		$positions[] = [
			'mot' => (string) $mot,
			'position' => $caractere,
			'longueur' => mb_strlen($brut, 'UTF-8'),
		];
	}

	return $positions;
}

function basile_liste_ids(string $valeur): array {
	return array_values(array_unique(array_filter(array_map('intval', preg_split('/[,;\s]+/', $valeur) ?: []))));
}

function basile_rubriques_avec_descendantes(array $id_rubriques): array {
	$rubriques = array_values(array_unique(array_map('intval', $id_rubriques)));
	$frontiere = $rubriques;
	$niveau = 0;

	while ($frontiere && $niveau < 100) {
		$enfants = sql_allfetsel('id_rubrique', 'spip_rubriques', sql_in('id_parent', $frontiere));
		$frontiere = [];

		foreach ($enfants as $enfant) {
			$id = (int) $enfant['id_rubrique'];
			if ($id > 0 && !in_array($id, $rubriques, true)) {
				$rubriques[] = $id;
				$frontiere[] = $id;
			}
		}

		$niveau++;
	}

	return $rubriques;
}

function basile_nettoyer_texte(string $texte): string {
	return trim(preg_replace('/\s+/', ' ', textebrut(propre($texte))));
}

function basile_normaliser_texte(string $texte): string {
	return strtolower(translitteration($texte));
}
