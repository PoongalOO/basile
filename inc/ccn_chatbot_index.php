<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

/**
 * Réindexe tous les articles publiés dans les rubriques CCN configurées.
 * Supprime les entrées obsolètes (articles hors périmètre ou dépubliés).
 * Retourne les statistiques de l'opération.
 */
function ccn_chatbot_reindexer_tout(array $config): array {
	include_spip('inc/ccn_chatbot_contextes');
	include_spip('base/abstract_sql');

	if (!ccn_chatbot_table_index_disponible()) {
		return ['erreur' => _T('ccn_chatbot:index_table_non_disponible')];
	}

	$id_rubriques = ccn_chatbot_liste_ids((string) ($config['id_rubriques'] ?? ''));
	$rubriques_ccn = $id_rubriques ? ccn_chatbot_rubriques_avec_descendantes($id_rubriques) : [];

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
	foreach (sql_allfetsel('id_article, hash_contenu', 'spip_ccn_chatbot_index', []) as $row) {
		$hashes[(int) $row['id_article']] = (string) $row['hash_contenu'];
	}

	$ajoutes = 0;
	$modifies = 0;

	foreach ($articles as $article) {
		$id = (int) $article['id_article'];
		$hash = ccn_chatbot_hash_article($article);

		if (!isset($hashes[$id])) {
			sql_insertq('spip_ccn_chatbot_index', ccn_chatbot_ligne_index_article($article, $hash));
			$ajoutes++;
		} elseif ($hashes[$id] !== $hash) {
			$ligne_maj = ccn_chatbot_ligne_index_article($article, $hash);
			$ligne_maj['modele_embedding'] = '';  // Invalider l'embedding si le contenu a changé
			sql_updateq('spip_ccn_chatbot_index', $ligne_maj, 'id_article=' . $id);
			$modifies++;
		}
	}

	// Supprimer les entrées hors périmètre
	$ids_obsoletes = array_values(array_diff(array_keys($hashes), $ids_ccn));
	$supprimes = 0;
	if ($ids_obsoletes) {
		sql_delete('spip_ccn_chatbot_index', sql_in('id_article', $ids_obsoletes));
		$supprimes = count($ids_obsoletes);
	}

	// Générer les embeddings pour les articles qui en ont besoin (nouveaux, modifiés, ou modèle changé)
	$embeddings_generes = 0;
	if (!empty($config['embedding_api_url']) && !empty($config['embedding_model'])) {
		include_spip('inc/ccn_chatbot_embeddings');
		$modele_emb = ccn_chatbot_signature_embedding($config['embedding_model']);
		if ($ids_ccn) {
			$rows_need_emb = sql_allfetsel(
				'id_article',
				'spip_ccn_chatbot_index',
				[
					sql_in('id_article', $ids_ccn),
					'(modele_embedding!=' . sql_quote($modele_emb) . ' OR embedding IS NULL)',
				]
			);
			foreach ($rows_need_emb as $row) {
				if (ccn_chatbot_generer_et_stocker_embedding((int) $row['id_article'], $config)) {
					$embeddings_generes++;
				}
			}
		}
	}

	return [
		'total'              => count($articles),
		'ajoutes'            => $ajoutes,
		'modifies'           => $modifies,
		'supprimes'          => $supprimes,
		'inchanges'          => count($articles) - $ajoutes - $modifies,
		'embeddings_generes' => $embeddings_generes,
	];
}

/**
 * Retourne les statistiques de l'index.
 */
function ccn_chatbot_stats_index(array $config): array {
	include_spip('inc/ccn_chatbot_contextes');
	include_spip('base/abstract_sql');

	if (!ccn_chatbot_table_index_disponible()) {
		return ['disponible' => false, 'total_ccn' => 0, 'total_index' => 0, 'date_derniere_index' => ''];
	}

	$id_rubriques = ccn_chatbot_liste_ids((string) ($config['id_rubriques'] ?? ''));
	$rubriques_ccn = $id_rubriques ? ccn_chatbot_rubriques_avec_descendantes($id_rubriques) : [];

	$where = ['statut=' . sql_quote('publie')];
	if ($rubriques_ccn) {
		$where[] = sql_in('id_rubrique', $rubriques_ccn);
	}

	$total_ccn = (int) sql_countsel('spip_articles', $where);
	$total_index = (int) sql_countsel('spip_ccn_chatbot_index', []);
	$date = sql_getfetsel('date_index', 'spip_ccn_chatbot_index', [], '', 'date_index DESC', '0,1') ?: '';

	$modele_emb = (string) ($config['embedding_model'] ?? '');
	$total_avec_embedding = 0;
	if ($modele_emb) {
		include_spip('inc/ccn_chatbot_embeddings');
		$total_avec_embedding = (int) sql_countsel(
			'spip_ccn_chatbot_index',
			[
				'embedding IS NOT NULL',
				'modele_embedding=' . sql_quote(ccn_chatbot_signature_embedding($modele_emb)),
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
function ccn_chatbot_reindexer_article_par_id(int $id_article, array $config): void {
	include_spip('inc/ccn_chatbot_contextes');
	include_spip('base/abstract_sql');

	if (!$id_article || !ccn_chatbot_table_index_disponible()) {
		return;
	}

	$article = sql_fetsel(
		'id_article, id_rubrique, titre, surtitre, soustitre, chapo, texte, ps, date, maj, statut',
		'spip_articles',
		'id_article=' . $id_article
	);

	if (!$article || !in_array($article['statut'], ['publie'], true)) {
		// Dépublié ou supprimé : retirer de l'index
		sql_delete('spip_ccn_chatbot_index', 'id_article=' . $id_article);
		return;
	}

	// Vérifier que l'article est dans le périmètre CCN
	$id_rubriques = ccn_chatbot_liste_ids((string) ($config['id_rubriques'] ?? ''));
	if ($id_rubriques) {
		$rubriques_ccn = ccn_chatbot_rubriques_avec_descendantes($id_rubriques);
		if (!in_array((int) $article['id_rubrique'], $rubriques_ccn, true)) {
			// Hors périmètre : retirer de l'index si présent
			sql_delete('spip_ccn_chatbot_index', 'id_article=' . $id_article);
			return;
		}
	}

	ccn_chatbot_indexer_articles([$article]);

	// Générer/mettre à jour l'embedding si configuré
	if (!empty($config['embedding_api_url']) && !empty($config['embedding_model'])) {
		include_spip('inc/ccn_chatbot_embeddings');
		$signature = sql_getfetsel('modele_embedding', 'spip_ccn_chatbot_index', 'id_article=' . $id_article);
		if ($signature !== ccn_chatbot_signature_embedding($config['embedding_model'])) {
			ccn_chatbot_generer_et_stocker_embedding($id_article, $config);
		}
	}
}
