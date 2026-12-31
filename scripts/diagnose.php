<?php

declare(strict_types=1);

$racine = dirname(__DIR__);
$erreurs = 0;

function ccn_chatbot_diag_exec(string $commande, string $libelle, bool $obligatoire = true): bool {
	global $erreurs;

	echo "==> " . $libelle . "\n";
	exec($commande . ' 2>&1', $sortie, $code);
	echo implode("\n", $sortie) . (count($sortie) ? "\n" : '');

	if ($code !== 0) {
		$message = $obligatoire ? 'ECHEC' : 'AVERTISSEMENT';
		echo $message . " : " . $libelle . "\n";
		if ($obligatoire) {
			$erreurs++;
		}
		return false;
	}

	echo "OK : " . $libelle . "\n\n";
	return true;
}

$php_files = array_merge(
	glob($racine . '/*.php') ?: [],
	glob($racine . '/action/*.php') ?: [],
	glob($racine . '/base/*.php') ?: [],
	glob($racine . '/formulaires/*.php') ?: [],
	glob($racine . '/genie/*.php') ?: [],
	glob($racine . '/inc/*.php') ?: [],
	glob($racine . '/lang/*.php') ?: []
);
sort($php_files);

foreach ($php_files as $fichier) {
	ccn_chatbot_diag_exec('php -l ' . escapeshellarg($fichier), 'Syntaxe PHP ' . str_replace($racine . '/', '', $fichier));
}

ccn_chatbot_diag_exec(
	'php -r ' . escapeshellarg('simplexml_load_file("paquet.xml") !== false || exit(1); echo "paquet.xml: XML OK\n";'),
	'Validite XML paquet.xml'
);

if (file_exists($racine . '/javascript/ccn_chatbot.js')) {
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));
	if ($node !== '') {
		ccn_chatbot_diag_exec('node --check ' . escapeshellarg($racine . '/javascript/ccn_chatbot.js'), 'Syntaxe JavaScript');
	} else {
		echo "AVERTISSEMENT : node absent, verification JavaScript ignoree.\n\n";
	}
}

ccn_chatbot_diag_exec('php ' . escapeshellarg($racine . '/tests/pure_functions_test.php'), 'Tests fonctions pures');

if ($erreurs > 0) {
	echo "Diagnostic termine avec " . $erreurs . " erreur(s).\n";
	exit(1);
}

echo "Diagnostic OK.\n";
