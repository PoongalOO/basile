<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function ccn_chatbot_declarer_tables_principales(array $tables_principales): array {
	$tables_principales['spip_ccn_chatbot_logs'] = [
		'field' => [
			'id_ccn_chatbot_log' => 'bigint(21) NOT NULL',
			'id_auteur' => 'bigint(21) NOT NULL DEFAULT 0',
			'question' => 'text NOT NULL',
			'reponse' => 'longtext NOT NULL',
			'provider' => "varchar(40) NOT NULL DEFAULT ''",
			'statut' => "varchar(20) NOT NULL DEFAULT 'ok'",
			'message' => 'text NOT NULL',
			'date_creation' => "datetime NOT NULL DEFAULT '0000-00-00 00:00:00'",
			'maj' => 'timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
		],
		'key' => [
			'PRIMARY KEY' => 'id_ccn_chatbot_log',
			'KEY id_auteur' => 'id_auteur',
			'KEY provider' => 'provider',
			'KEY statut' => 'statut',
		],
	];

	$tables_principales['spip_ccn_chatbot_index'] = [
		'field' => [
			'id_ccn_chatbot_index' => 'bigint(21) NOT NULL',
			'id_article'           => 'bigint(21) NOT NULL DEFAULT 0',
			'id_rubrique'          => 'bigint(21) NOT NULL DEFAULT 0',
			'titre_index'          => 'text NOT NULL',
			'chapo_index'          => 'text NOT NULL',
			'texte_index'          => 'longtext NOT NULL',
			'texte_complet'        => 'longtext NOT NULL',
			'hash_contenu'         => "varchar(40) NOT NULL DEFAULT ''",
			'embedding'            => 'mediumtext DEFAULT NULL',
			'modele_embedding'     => "varchar(200) NOT NULL DEFAULT ''",
			'date_index'           => "datetime NOT NULL DEFAULT '0000-00-00 00:00:00'",
			'maj'                  => 'timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
		],
		'key' => [
			'PRIMARY KEY'           => 'id_ccn_chatbot_index',
			'UNIQUE KEY id_article' => 'id_article',
			'KEY id_rubrique'       => 'id_rubrique',
			'KEY modele_embedding'  => 'modele_embedding',
			'KEY date_index'        => 'date_index',
			'KEY hash_contenu'      => 'hash_contenu',
		],
	];

	return $tables_principales;
}

function ccn_chatbot_declarer_tables_interfaces(array $interfaces): array {
	$interfaces['table_des_tables']['ccn_chatbot_logs'] = 'ccn_chatbot_logs';
	$interfaces['table_des_tables']['ccn_chatbot_index'] = 'ccn_chatbot_index';

	return $interfaces;
}
