<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function ccn_chatbot_upgrade(string $nom_meta_base_version, string $version_cible): void {
	$maj = [];
	$maj['create'] = [
		['maj_tables', ['spip_ccn_chatbot_logs', 'spip_ccn_chatbot_index']],
	];
	$maj['1.1.0'] = [
		['maj_tables', ['spip_ccn_chatbot_index']],
	];
	$maj['1.3.0'] = [
		['maj_tables', ['spip_ccn_chatbot_index']],
	];

	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

function ccn_chatbot_vider_tables(string $nom_meta_base_version): void {
	sql_drop_table('spip_ccn_chatbot_index');
	sql_drop_table('spip_ccn_chatbot_logs');
	effacer_meta($nom_meta_base_version);
}
