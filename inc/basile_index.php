<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

// Durée d'un lot de calcul d'embeddings, modifiable dans config/mes_options.php
if (!defined('_BASILE_EMBEDDINGS_SECONDES')) {
	define('_BASILE_EMBEDDINGS_SECONDES', 10);
}

/**
 * Réindexe tous les articles publiés dans les rubriques CCN configurées.
 * Supprime les entrées obsolètes (articles hors périmètre ou dépubliés).
 * Retourne les statistiques de l'opération.
 */
function basile_reindexer_tout(array $config): array {
	include_spip('inc/filtres');
	include_spip('inc/texte');
	include_spip('inc/basile_contextes');
	include_spip('base/abstract_sql');

	if (!basile_table_index_disponible()) {
		return ['erreur' => _T('basile:index_table_non_disponible')];
	}

	$id_rubriques = basile_liste_ids((string) ($config['id_rubriques'] ?? ''));
	$rubriques_ccn = $id_rubriques ? basile_rubriques_avec_descendantes($id_rubriques) : [];

	$where = ['statut=' . sql_quote('publie')];
	if ($rubriques_ccn) {
		$where[] = sql_in('id_rubrique', $rubriques_ccn);
	}

	$articles = sql_allfetsel(
		'id_article, id_rubrique, titre, surtitre, soustitre, chapo, texte, ps, date, maj',
		'spip_articles',
		$where
	);

	$ids_ccn = array_map('intval', array_column($articles, 'id_article'));

	// Charger les hashes existants
	$hashes = [];
	foreach (sql_allfetsel('id_article, hash_contenu', 'spip_basile_index', []) as $row) {
		$hashes[(int) $row['id_article']] = (string) $row['hash_contenu'];
	}

	$ajoutes = 0;
	$modifies = 0;

	foreach ($articles as $article) {
		$id = (int) $article['id_article'];
		$hash = basile_hash_article($article);

		if (!isset($hashes[$id])) {
			sql_insertq('spip_basile_index', basile_ligne_index_article($article, $hash));
			$ajoutes++;
		} elseif ($hashes[$id] !== $hash) {
			$ligne_maj = basile_ligne_index_article($article, $hash);
			$ligne_maj['modele_embedding'] = '';  // Invalider l'embedding si le contenu a changé
			sql_updateq('spip_basile_index', $ligne_maj, 'id_article=' . $id);
			$modifies++;
		}
	}

	// Supprimer les entrées hors périmètre
	$ids_obsoletes = array_values(array_diff(array_keys($hashes), $ids_ccn));
	$supprimes = 0;
	if ($ids_obsoletes) {
		sql_delete('spip_basile_index', sql_in('id_article', $ids_obsoletes));
		$supprimes = count($ids_obsoletes);
	}

	$embeddings_a_generer = basile_planifier_embeddings($config);

	return [
		'total'              => count($articles),
		'ajoutes'            => $ajoutes,
		'modifies'           => $modifies,
		'supprimes'          => $supprimes,
		'inchanges'          => count($articles) - $ajoutes - $modifies,
		'embeddings_a_generer' => $embeddings_a_generer,
	];
}

/**
 * Retourne les statistiques de l'index.
 */
function basile_stats_index(array $config): array {
	include_spip('inc/basile_contextes');
	include_spip('base/abstract_sql');

	if (!basile_table_index_disponible()) {
		return ['disponible' => false, 'total_ccn' => 0, 'total_index' => 0, 'date_derniere_index' => ''];
	}

	$id_rubriques = basile_liste_ids((string) ($config['id_rubriques'] ?? ''));
	$rubriques_ccn = $id_rubriques ? basile_rubriques_avec_descendantes($id_rubriques) : [];

	$where = ['statut=' . sql_quote('publie')];
	if ($rubriques_ccn) {
		$where[] = sql_in('id_rubrique', $rubriques_ccn);
	}

	$total_ccn = (int) sql_countsel('spip_articles', $where);
	$total_index = (int) sql_countsel('spip_basile_index', []);
	$date = sql_getfetsel('date_index', 'spip_basile_index', [], '', 'date_index DESC', '0,1') ?: '';

	$modele_emb = (string) ($config['embedding_model'] ?? '');
	$total_avec_embedding = 0;
	if ($modele_emb) {
		include_spip('inc/basile_embeddings');
		$total_avec_embedding = (int) sql_countsel(
			'spip_basile_index',
			[
				'embedding IS NOT NULL',
				'modele_embedding=' . sql_quote(basile_signature_embedding($modele_emb)),
			]
		);
	}

	return [
		'disponible'           => true,
		'total_ccn'            => $total_ccn,
		'total_index'          => $total_index,
		'date_derniere_index'  => $date,
		'total_avec_embedding' => $total_avec_embedding,
		'modele_embedding'     => $modele_emb,
	];
}

/**
 * Indexe ou désindexe un article unique d'après son id.
 * Appelé depuis le pipeline post_edition.
 */
function basile_reindexer_article_par_id(int $id_article, array $config): void {
	include_spip('inc/filtres');
	include_spip('inc/texte');
	include_spip('inc/basile_contextes');
	include_spip('base/abstract_sql');

	if (!$id_article || !basile_table_index_disponible()) {
		return;
	}

	$article = sql_fetsel(
		'id_article, id_rubrique, titre, surtitre, soustitre, chapo, texte, ps, date, maj, statut',
		'spip_articles',
		'id_article=' . $id_article
	);

	if (!$article || !in_array($article['statut'], ['publie'], true)) {
		// Dépublié ou supprimé : retirer de l'index
		sql_delete('spip_basile_index', 'id_article=' . $id_article);
		return;
	}

	// Vérifier que l'article est dans le périmètre CCN
	$id_rubriques = basile_liste_ids((string) ($config['id_rubriques'] ?? ''));
	if ($id_rubriques) {
		$rubriques_ccn = basile_rubriques_avec_descendantes($id_rubriques);
		if (!in_array((int) $article['id_rubrique'], $rubriques_ccn, true)) {
			// Hors périmètre : retirer de l'index si présent
			sql_delete('spip_basile_index', 'id_article=' . $id_article);
			return;
		}
	}

	basile_indexer_articles([$article]);

	basile_planifier_embeddings($config);
}

/**
 * Condition SQL des articles indexés dont l'embedding manque ou n'est plus à jour.
 */
function basile_where_embeddings_manquants(array $config): array {
	include_spip('inc/basile_embeddings');

	return [
		"texte_complet!=''",
		'(embedding IS NULL OR modele_embedding!=' . sql_quote(basile_signature_embedding($config['embedding_model'])) . ')',
	];
}

/**
 * Programme en tâche de fond le calcul des embeddings manquants.
 * Retourne le nombre d'articles concernés.
 */
function basile_planifier_embeddings(array $config): int {
	include_spip('base/abstract_sql');
	include_spip('inc/basile_contextes');
	include_spip('inc/basile_embeddings');

	if (!basile_embedding_disponible($config) || !basile_table_index_disponible()) {
		return 0;
	}

	$nb = (int) sql_countsel('spip_basile_index', basile_where_embeddings_manquants($config));
	if ($nb) {
		basile_programmer_lot(0, 0);
	}

	return $nb;
}

function basile_programmer_lot(int $apres, int $echecs): void {
	// Avec une date explicite, SPIP ne cherche les doublons que parmi les tâches en attente :
	// une modification faite pendant un calcul est donc bien reprogrammée
	job_queue_add(
		'basile_calculer_embeddings',
		'Basile : calcul des embeddings',
		[$apres, $echecs],
		'inc/basile_index',
		true,
		time()
	);
}

/**
 * Tâche de fond : calcule les embeddings manquants pendant quelques secondes, puis programme la suite.
 * S'arrête après 3 échecs consécutifs ; la tâche horaire reprendra.
 *
 * @param int $apres  Reprendre après cet id_article
 * @param int $echecs Échecs consécutifs du lot précédent
 */
function basile_calculer_embeddings(int $apres = 0, int $echecs = 0): void {
	include_spip('base/abstract_sql');
	include_spip('inc/basile');
	include_spip('inc/basile_embeddings');

	$config = basile_config();
	if (!basile_embedding_disponible($config)) {
		return;
	}

	$fin = time() + (int) _BASILE_EMBEDDINGS_SECONDES;
	do {
		$where = basile_where_embeddings_manquants($config);
		$where[] = 'id_article>' . $apres;
		$id_article = (int) sql_getfetsel('id_article', 'spip_basile_index', $where, '', 'id_article', '0,1');
		if (!$id_article) {
			return;
		}

		$echecs = basile_generer_et_stocker_embedding($id_article, $config) ? 0 : $echecs + 1;
		if ($echecs >= 3) {
			spip_log('Calcul des embeddings interrompu apres 3 echecs consecutifs', 'basile.' . _LOG_ERREUR);
			return;
		}
		$apres = $id_article;
	} while (time() < $fin);

	basile_programmer_lot($apres, $echecs);
}
