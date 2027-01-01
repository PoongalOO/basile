<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function basile_embedding_disponible(array $config): bool {
	return !empty($config['embedding_api_url']) && !empty($config['embedding_model']);
}

/**
 * Valeur de modele_embedding pour un embedding à jour.
 * Le suffixe identifie le format : les anciens vecteurs (un par article) sont ainsi
 * ignorés à la recherche et régénérés à la réindexation.
 */
function basile_signature_embedding(string $modele): string {
	return $modele . '#passages1';
}

/**
 * Découpe un texte en passages qui se recouvrent, de préférence en fin de phrase.
 *
 * @return array liste de ['debut' => int, 'longueur' => int, 'texte' => string], en caractères
 */
function basile_decouper_passages(string $texte, int $taille = 1500, int $recouvrement = 200): array {
	$total = mb_strlen($texte, 'UTF-8');
	$passages = [];
	$debut = 0;

	while ($debut < $total) {
		$bloc = mb_substr($texte, $debut, $taille, 'UTF-8');
		$longueur = mb_strlen($bloc, 'UTF-8');
		$dernier = $debut + $longueur >= $total;

		if (!$dernier) {
			$coupe = 0;
			foreach (['. ', '! ', '? '] as $fin_phrase) {
				$coupe = max($coupe, (int) mb_strrpos($bloc, $fin_phrase, 0, 'UTF-8'));
			}
			if ($coupe < intdiv($taille, 2)) {
				$coupe = (int) mb_strrpos($bloc, ' ', 0, 'UTF-8');
			}
			if ($coupe >= intdiv($taille, 2)) {
				$longueur = $coupe + 1;
				$bloc = mb_substr($bloc, 0, $longueur, 'UTF-8');
			}
		}

		$passages[] = ['debut' => $debut, 'longueur' => $longueur, 'texte' => $bloc];
		if ($dernier) {
			break;
		}

		// Reculer du recouvrement, puis avancer jusqu'au prochain début de mot
		$fin = $debut + $longueur;
		$suivant = max($debut + 1, $fin - $recouvrement);
		$espace = mb_strpos($texte, ' ', $suivant, 'UTF-8');
		$debut = ($espace !== false && $espace + 1 < $fin) ? $espace + 1 : $suivant;
	}

	return $passages;
}

/**
 * Génère les vecteurs de plusieurs textes via une API compatible OpenAI /v1/embeddings.
 * Retourne un vecteur par texte, dans le même ordre, ou null si un seul manque.
 */
function basile_generer_embeddings(array $textes, array $config): ?array {
	if (!$textes || !basile_embedding_disponible($config)) {
		return null;
	}

	include_spip('inc/basile_ia');

	$headers = [];
	if (!empty($config['embedding_api_key'])) {
		$headers['Authorization'] = 'Bearer ' . $config['embedding_api_key'];
	}

	$vecteurs = [];
	try {
		foreach (array_chunk(array_values($textes), 16) as $lot) {
			$lot = array_map(static fn($texte) => mb_substr(trim($texte), 0, 4000, 'UTF-8'), $lot);
			$reponse = basile_post_json(
				$config['embedding_api_url'],
				['input' => $lot, 'model' => $config['embedding_model']],
				$headers,
				(int) ($config['api_timeout'] ?? 20)
			);

			$recus = [];
			foreach ((array) ($reponse['data'] ?? []) as $rang => $item) {
				$recus[(int) ($item['index'] ?? $rang)] = $item['embedding'] ?? null;
			}
			foreach (array_keys($lot) as $rang) {
				if (empty($recus[$rang]) || !is_array($recus[$rang])) {
					spip_log('Erreur embedding Basile : vecteur manquant dans la reponse', 'basile.' . _LOG_ERREUR);
					return null;
				}
				$vecteurs[] = $recus[$rang];
			}
		}
	} catch (RuntimeException $e) {
		spip_log('Erreur embedding Basile : ' . $e->getMessage(), 'basile.' . _LOG_ERREUR);
		return null;
	}

	return $vecteurs;
}

/**
 * Génère et persiste les embeddings des passages d'un article dans l'index.
 */
function basile_generer_et_stocker_embedding(int $id_article, array $config): bool {
	include_spip('base/abstract_sql');

	$ligne = sql_fetsel(
		'id_article, titre_index, texte_complet, hash_contenu',
		'spip_basile_index',
		'id_article=' . $id_article
	);
	if (!$ligne) {
		return false;
	}

	$passages = basile_decouper_passages((string) $ligne['texte_complet']);
	// Le titre donne à chaque passage le sujet de son article
	$titre = mb_substr((string) $ligne['titre_index'], 0, 300, 'UTF-8');
	$vecteurs = basile_generer_embeddings(
		array_map(static fn($passage) => $titre . "\n\n" . $passage['texte'], $passages),
		$config
	);
	if (!$vecteurs) {
		return false;
	}

	$donnees = [];
	foreach ($passages as $rang => $passage) {
		$donnees[] = [
			'd' => $passage['debut'],
			'l' => $passage['longueur'],
			'e' => array_map(static fn($valeur) => round((float) $valeur, 6), $vecteurs[$rang]),
		];
	}

	return (bool) sql_updateq(
		'spip_basile_index',
		[
			'embedding'        => json_encode($donnees),
			'modele_embedding' => basile_signature_embedding($config['embedding_model']),
		],
		// Ne rien écrire si l'article a changé pendant l'appel
		['id_article=' . $id_article, 'hash_contenu=' . sql_quote($ligne['hash_contenu'])]
	);
}

/**
 * Similarité cosinus entre deux vecteurs de même dimension.
 */
function basile_cosine_similarite(array $a, array $b): float {
	$n    = min(count($a), count($b));
	$dot  = $normA = $normB = 0.0;
	for ($i = 0; $i < $n; $i++) {
		$dot  += $a[$i] * $b[$i];
		$normA += $a[$i] * $a[$i];
		$normB += $b[$i] * $b[$i];
	}
	if ($normA < 1e-10 || $normB < 1e-10) {
		return 0.0;
	}
	return (float) ($dot / (sqrt($normA) * sqrt($normB)));
}

/**
 * Recherche vectorielle : compare la question à chaque passage indexé et retourne
 * les $limite meilleurs au-dessus du seuil, avec au plus 3 passages par article.
 * Retourne un tableau vide si aucun résultat ou si l'embedding échoue.
 */
function basile_chercher_par_vecteur(string $question, int $limite, array $config): array {
	include_spip('base/abstract_sql');
	include_spip('inc/filtres');
	include_spip('inc/texte');
	include_spip('inc/basile_contextes');

	$vecteurs = basile_generer_embeddings([$question], $config);
	if (!$vecteurs) {
		return [];
	}

	$seuil  = max(0.0, min(1.0, (float) ($config['embedding_seuil'] ?? 0.3)));
	$where = [
		'embedding IS NOT NULL',
		'modele_embedding=' . sql_quote(basile_signature_embedding($config['embedding_model'])),
	];

	// Filtre par rubriques si configuré
	$id_rubriques = basile_liste_ids((string) ($config['id_rubriques'] ?? ''));
	if ($id_rubriques) {
		$where[] = sql_in('id_rubrique', basile_rubriques_avec_descendantes($id_rubriques));
	}

	// Lecture ligne à ligne : seuls les scores restent en mémoire
	$scores = [];
	$res = sql_select('id_article, embedding', 'spip_basile_index', $where);
	while ($res && ($ligne = sql_fetch($res))) {
		foreach ((array) json_decode((string) $ligne['embedding'], true) as $passage) {
			if (!is_array($passage) || !is_array($passage['e'] ?? null)) {
				continue;
			}
			$sim = basile_cosine_similarite($vecteurs[0], $passage['e']);
			if ($sim >= $seuil) {
				$scores[] = [
					'sim' => $sim,
					'id_article' => (int) $ligne['id_article'],
					'debut' => (int) $passage['d'],
					'longueur' => (int) $passage['l'],
				];
			}
		}
	}

	$scores = basile_meilleurs_passages($scores, max(1, $limite), 3, 'basile_article_visible');
	if (!$scores) {
		return [];
	}

	$ids = array_values(array_unique(array_column($scores, 'id_article')));
	$index = basile_lire_index_articles($ids);
	$articles = [];
	$lignes = sql_allfetsel(
		'id_article, id_rubrique, titre',
		'spip_articles',
		[sql_in('id_article', $ids), 'statut=' . sql_quote('publie')]
	);
	foreach ($lignes as $ligne) {
		$articles[(int) $ligne['id_article']] = $ligne;
	}

	$resultats = [];
	foreach ($scores as $score) {
		$id_article = $score['id_article'];
		if (!isset($articles[$id_article], $index[$id_article])) {
			continue;
		}

		$resultats[] = [
			'type'        => 'article',
			'id'          => $id_article,
			'id_rubrique' => (int) $articles[$id_article]['id_rubrique'],
			'titre'       => textebrut(supprimer_numero($articles[$id_article]['titre'])),
			'url'         => url_absolue(generer_url_entite($id_article, 'article')),
			'extrait'     => trim(mb_substr((string) $index[$id_article]['texte_complet'], $score['debut'], $score['longueur'], 'UTF-8')),
			'score'       => $score['sim'],
		];
	}

	return $resultats;
}

/**
 * Garde les meilleurs passages sans laisser un seul long article occuper toute la place.
 * $visible, si fourni, reçoit un id_article et écarte ceux que la personne ne peut pas lire.
 */
function basile_meilleurs_passages(array $scores, int $limite, int $max_par_article = 3, ?callable $visible = null): array {
	usort($scores, static fn($a, $b) => $b['sim'] <=> $a['sim']);

	$retenus = [];
	$par_article = [];
	$visibles = [];
	foreach ($scores as $score) {
		$id = $score['id_article'];
		if ($visible && !($visibles[$id] ??= $visible($id))) {
			continue;
		}
		if (($par_article[$id] ?? 0) >= $max_par_article) {
			continue;
		}
		$par_article[$id] = ($par_article[$id] ?? 0) + 1;
		$retenus[] = $score;
		if (count($retenus) >= $limite) {
			break;
		}
	}

	return $retenus;
}
