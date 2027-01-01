<?php

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function basile_upgrade(string $nom_meta_base_version, string $version_cible): void {
	$maj = [];
	$maj['create'] = [
		['maj_tables', ['spip_basile_logs', 'spip_basile_index']],
	];

	include_spip('base/upgrade');
	maj_plugin($nom_meta_base_version, $version_cible, $maj);
}

function basile_vider_tables(string $nom_meta_base_version): void {
	sql_drop_table('spip_basile_index');
	sql_drop_table('spip_basile_logs');
	// La configuration contient les clés API en clair : ne pas la laisser dans spip_meta
	effacer_meta('basile');
	effacer_meta($nom_meta_base_version);
}
