<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function ccn_chatbot_rechercher_contextes(string $question, int $limite = 6): array {
	include_spip('base/abstract_sql');
	include_spip('inc/config');
	include_spip('inc/filtres');
	include_spip('inc/texte');

	// Recherche vectorielle en priorité si configurée
	include_spip('inc/ccn_chatbot_embeddings');
	$config_emb = [
		'embedding_api_url' => lire_config('ccn_chatbot/embedding_api_url', ''),
		'embedding_api_key' => lire_config('ccn_chatbot/embedding_api_key', ''),
		'embedding_model'   => lire_config('ccn_chatbot/embedding_model', ''),
		'embedding_seuil'   => (float) lire_config('ccn_chatbot/embedding_seuil', 0.3),
		'api_timeout'       => (int) lire_config('ccn_chatbot/api_timeout', 20),
		'id_rubriques'      => lire_config('ccn_chatbot/id_rubriques', ''),
	];
	if (ccn_chatbot_embedding_disponible($config_emb)) {
		$resultats_vect = ccn_chatbot_chercher_par_vecteur($question, $limite, $config_emb);
		if ($resultats_vect) {
			return $resultats_vect;
		}
	}

	$mots = ccn_chatbot_mots_question($question);
	if (!$mots) {
		return [];
	}

	$where = ['statut=' . sql_quote('publie')];
	$id_rubriques = ccn_chatbot_liste_ids(lire_config('ccn_chatbot/id_rubriques', ''));
	if ($id_rubriques) {
		$where[] = sql_in('id_rubrique', ccn_chatbot_rubriques_avec_descendantes($id_rubriques));
	}

	$limite_articles = max(1, (int) lire_config('ccn_chatbot/recherche_limite_articles', 500));
	$score_minimum = max(1, (int) lire_config('ccn_chatbot/recherche_score_minimum', 1));

	$articles = sql_allfetsel(
		'id_article, id_rubrique, titre, surtitre, soustitre, chapo, texte, ps, date, maj',
		'spip_articles',
		$where,
		'',
		'date DESC',
		'0,' . $limite_articles
	);

	$articles = ccn_chatbot_articles_avec_index($articles);

	$resultats = [];
	foreach ($articles as $article) {
		$texte = ccn_chatbot_article_texte($article);
		$score = ccn_chatbot_score_article($article, $mots);
		if ($score < $score_minimum) {
			continue;
		}

		$resultats[] = [
			'type' => 'article',
			'id' => (int) $article['id_article'],
			'id_rubrique' => (int) $article['id_rubrique'],
			'titre' => textebrut(supprimer_numero($article['titre'])),
			'url' => url_absolue(generer_url_entite((int) $article['id_article'], 'article')),
			'extrait' => ccn_chatbot_extrait($texte, $mots),
			'score' => $score,
		];
	}

	usort($resultats, static function (array $a, array $b): int {
		return $b['score'] <=> $a['score'];
	});

	return array_slice($resultats, 0, max(1, $limite));
}

function ccn_chatbot_mots_question(string $question): array {
	$question = strtolower(translitteration($question));
	$mots = preg_split('/[^a-z0-9]+/', $question) ?: [];
	$stop = ['avec', 'dans', 'des', 'est', 'les', 'une', 'que', 'qui', 'quoi', 'pour', 'sur', 'pas', 'plus', 'comment'];

	return array_values(array_unique(array_filter($mots, static function (string $mot) use ($stop): bool {
		return strlen($mot) >= 3 && !in_array($mot, $stop, true);
	})));
}

function ccn_chatbot_articles_avec_index(array $articles): array {
	if (!$articles || !ccn_chatbot_table_index_disponible()) {
		return $articles;
	}

	ccn_chatbot_indexer_articles($articles);
	$index = ccn_chatbot_lire_index_articles(array_map('intval', array_column($articles, 'id_article')));

	foreach ($articles as &$article) {
		$id_article = (int) $article['id_article'];
		if (isset($index[$id_article])) {
			$article = array_merge($article, $index[$id_article]);
		}
	}
	unset($article);

	return $articles;
}

function ccn_chatbot_table_index_disponible(): bool {
	if (!function_exists('sql_showtable')) {
		return false;
	}

	$description = sql_showtable('spip_ccn_chatbot_index', true);
	return is_array($description) && !empty($description['field']);
}

function ccn_chatbot_indexer_articles(array $articles): void {
	$ids = array_values(array_unique(array_map('intval', array_column($articles, 'id_article'))));
	if (!$ids) {
		return;
	}

	$hashes = [];
	$existants = sql_allfetsel('id_article, hash_contenu', 'spip_ccn_chatbot_index', sql_in('id_article', $ids));
	foreach ($existants as $existant) {
		$hashes[(int) $existant['id_article']] = (string) $existant['hash_contenu'];
	}

	foreach ($articles as $article) {
		$id_article = (int) $article['id_article'];
		$hash = ccn_chatbot_hash_article($article);
		if (($hashes[$id_article] ?? '') === $hash) {
			continue;
		}

		$ligne = ccn_chatbot_ligne_index_article($article, $hash);
		if (isset($hashes[$id_article])) {
			// Contenu modifié : l'ancien embedding n'est plus valable, même si sa régénération échoue
			$ligne['modele_embedding'] = '';
			sql_updateq('spip_ccn_chatbot_index', $ligne, 'id_article=' . $id_article);
		} else {
			sql_insertq('spip_ccn_chatbot_index', $ligne);
		}
	}
}

function ccn_chatbot_lire_index_articles(array $ids): array {
	$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
	if (!$ids) {
		return [];
	}

	$lignes = sql_allfetsel(
		'id_article, titre_index, chapo_index, texte_index, texte_complet',
		'spip_ccn_chatbot_index',
		sql_in('id_article', $ids)
	);
	$index = [];
	foreach ($lignes as $ligne) {
		$index[(int) $ligne['id_article']] = $ligne;
	}

	return $index;
}

function ccn_chatbot_hash_article(array $article): string {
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

function ccn_chatbot_ligne_index_article(array $article, string $hash): array {
	return [
		'id_article'  => (int) $article['id_article'],
		'id_rubrique' => (int) ($article['id_rubrique'] ?? 0),
		'titre_index' => ccn_chatbot_nettoyer_texte(implode(' ', [
			$article['titre'] ?? '',
			$article['surtitre'] ?? '',
			$article['soustitre'] ?? '',
		])),
		'chapo_index' => ccn_chatbot_nettoyer_texte((string) ($article['chapo'] ?? '')),
		'texte_index' => ccn_chatbot_nettoyer_texte(implode(' ', [
			$article['texte'] ?? '',
			$article['ps'] ?? '',
		])),
		'texte_complet' => ccn_chatbot_article_texte_sans_index($article),
		'hash_contenu' => $hash,
		'date_index' => date('Y-m-d H:i:s'),
	];
}

function ccn_chatbot_article_texte(array $article): string {
	if (isset($article['texte_complet']) && $article['texte_complet'] !== '') {
		return (string) $article['texte_complet'];
	}

	return ccn_chatbot_article_texte_sans_index($article);
}

function ccn_chatbot_article_texte_sans_index(array $article): string {
	$texte = implode("\n", [
		$article['titre'] ?? '',
		$article['surtitre'] ?? '',
		$article['soustitre'] ?? '',
		$article['chapo'] ?? '',
		$article['texte'] ?? '',
		$article['ps'] ?? '',
	]);

	return ccn_chatbot_nettoyer_texte($texte);
}

function ccn_chatbot_score_article(array $article, array $mots): int {
	if (isset($article['titre_index'], $article['chapo_index'], $article['texte_index'])) {
		return 5 * ccn_chatbot_score_texte((string) $article['titre_index'], $mots)
			+ 3 * ccn_chatbot_score_texte((string) $article['chapo_index'], $mots)
			+ ccn_chatbot_score_texte((string) $article['texte_index'], $mots);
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
		$score += $poids * ccn_chatbot_score_texte((string) ($article[$champ] ?? ''), $mots);
	}

	return $score;
}

function ccn_chatbot_score_texte(string $texte, array $mots): int {
	$normalise = ccn_chatbot_normaliser_texte($texte);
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
function ccn_chatbot_extrait(string $texte, array $mots, int $longueur = 900): string {
	$total = mb_strlen($texte, 'UTF-8');
	if ($total <= $longueur) {
		return trim($texte);
	}

	$marge = min(240, intdiv($longueur, 4));
	$occurrences = ccn_chatbot_positions_mots($texte, $mots);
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
function ccn_chatbot_positions_mots(string $texte, array $mots): array {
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

function ccn_chatbot_liste_ids(string $valeur): array {
	return array_values(array_unique(array_filter(array_map('intval', preg_split('/[,;\s]+/', $valeur) ?: []))));
}

function ccn_chatbot_rubriques_avec_descendantes(array $id_rubriques): array {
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

function ccn_chatbot_nettoyer_texte(string $texte): string {
	return trim(preg_replace('/\s+/', ' ', textebrut(propre($texte))));
}

function ccn_chatbot_normaliser_texte(string $texte): string {
	return strtolower(translitteration(ccn_chatbot_nettoyer_texte($texte)));
}
