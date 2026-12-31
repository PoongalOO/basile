<?php

declare(strict_types=1);

define('_ECRIRE_INC_VERSION', 'test');

function translitteration($texte) {
	$converti = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $texte);
	return $converti === false ? (string) $texte : $converti;
}

function propre($texte) {
	return (string) $texte;
}

function textebrut($texte) {
	return trim(strip_tags((string) $texte));
}

require_once dirname(__DIR__) . '/inc/basile_contextes.php';
require_once dirname(__DIR__) . '/inc/basile_embeddings.php';
require_once dirname(__DIR__) . '/inc/basile_ia.php';
require_once dirname(__DIR__) . '/inc/basile.php';

function _T($cle) {
	return $cle === 'basile:reponse_refus' ? "Je n'ai rien trouvé." : $cle;
}

$tests = 0;

function assert_same($attendu, $obtenu, string $message): void {
	global $tests;
	$tests++;
	if ($attendu !== $obtenu) {
		fwrite(STDERR, "ECHEC: " . $message . "\nAttendu: " . var_export($attendu, true) . "\nObtenu: " . var_export($obtenu, true) . "\n");
		exit(1);
	}
}

function assert_true(bool $condition, string $message): void {
	global $tests;
	$tests++;
	if (!$condition) {
		fwrite(STDERR, "ECHEC: " . $message . "\n");
		exit(1);
	}
}

assert_same(
	['budget', 'previsionnel', 'ccn', '2026'],
	basile_mots_question('Comment est le budget prévisionnel CCN 2026 ?'),
	'extraction des mots significatifs, translitteration et stopwords'
);

assert_same(
	[12, 5, 7],
	basile_liste_ids('12, 5; 7 5 abc 0'),
	'parsing et dedoublonnage des IDs'
);

assert_same(
	0,
	basile_score_texte('budgétisation seulement', ['budget']),
	'pas de faux positif dans un mot plus long'
);

assert_same(
	3,
	basile_score_texte('Budget budget, budget-projet.', ['budget']),
	'score par mots complets avec ponctuation'
);

$article = [
	'titre' => 'Budget CCN',
	'surtitre' => '',
	'soustitre' => '',
	'chapo' => 'Budget du projet',
	'texte' => 'Le budget finance le projet CCN.',
	'ps' => '',
];
assert_same(
	13,
	basile_score_article($article, ['budget', 'projet']),
	'score pondere titre/chapo/texte'
);

$article_indexe = [
	'titre_index' => 'Budget CCN',
	'chapo_index' => 'Budget du projet',
	'texte_index' => 'Le budget finance le projet CCN.',
	'texte_complet' => 'Budget CCN Budget du projet Le budget finance le projet CCN.',
];
assert_same(
	13,
	basile_score_article($article_indexe, ['budget', 'projet']),
	'score pondere depuis index documentaire'
);

assert_same(
	'Budget CCN Budget du projet Le budget finance le projet CCN.',
	basile_article_texte($article_indexe),
	'utilisation du texte complet indexe'
);

// Extraits : UTF-8 valide quelle que soit la position de coupe
for ($i = 0; $i < 50; $i++) {
	$extrait = basile_extrait(str_repeat('a', $i) . str_repeat('é', 1000) . ' budget ' . str_repeat('aé', 1000), ['budget']);
	assert_true(json_encode($extrait) !== false, 'extrait en UTF-8 valide');
	assert_true(str_contains($extrait, 'budget'), 'extrait contenant le mot recherche malgre les accents');
}
$long = 'conges ' . str_repeat('texte neutre ', 400) . 'les congés de maternité durent seize semaines ' . str_repeat('texte neutre ', 400);
assert_true(
	str_contains(basile_extrait($long, ['conges', 'maternite'], 2000), 'seize semaines'),
	'extrait : passage couvrant le plus de mots de la question'
);
assert_same(
	mb_substr(str_repeat('é', 3000), 0, 2000),
	basile_extrait(str_repeat('é', 3000), ['absent'], 2000),
	'extrait : debut du texte sans correspondance'
);
assert_same('Texte court', basile_extrait('Texte court', ['court']), 'extrait : texte court entier');

$hash1 = basile_hash_article(['id_article' => 1, 'maj' => '2026-01-01', 'titre' => 'A', 'texte' => 'B']);
$hash2 = basile_hash_article(['id_article' => 1, 'maj' => '2026-01-02', 'titre' => 'A', 'texte' => 'B']);
assert_true($hash1 !== $hash2, 'hash modifie quand le contenu ou la date de maj change');

$ligne = basile_ligne_index_article([
	'id_article' => 42,
	'titre' => '<strong>Titre</strong>',
	'surtitre' => 'Sur',
	'soustitre' => 'Sous',
	'chapo' => '<p>Chapo</p>',
	'texte' => '<p>Texte</p>',
	'ps' => 'PS',
], 'hash-test');
assert_same(42, $ligne['id_article'], 'ligne index : id_article');
assert_same('Titre Sur Sous', $ligne['titre_index'], 'ligne index : titre nettoye');
assert_same('Chapo', $ligne['chapo_index'], 'ligne index : chapo nettoye');
assert_same('Texte PS', $ligne['texte_index'], 'ligne index : texte nettoye');
assert_same('hash-test', $ligne['hash_contenu'], 'ligne index : hash');

// Passages : couverture complète, sans trou, positions fidèles au texte
foreach ([str_repeat('Les salariés ont été augmentés. ', 400), str_repeat('é', 5000), 'court'] as $texte) {
	$passages = basile_decouper_passages($texte);
	$couvert = 0;
	foreach ($passages as $passage) {
		assert_true($passage['debut'] <= $couvert, 'passages : pas de trou');
		assert_true($passage['longueur'] <= 1500, 'passages : taille maximale');
		assert_same(mb_substr($texte, $passage['debut'], $passage['longueur']), $passage['texte'], 'passages : positions');
		$couvert = $passage['debut'] + $passage['longueur'];
	}
	assert_same(mb_strlen($texte), $couvert, 'passages : texte couvert jusqu\'au bout');
}
assert_same([], basile_decouper_passages(''), 'passages : texte vide');

$scores = [];
foreach ([[1, .9], [1, .8], [1, .7], [1, .6], [2, .5], [3, .4]] as [$id, $sim]) {
	$scores[] = ['id_article' => $id, 'sim' => $sim];
}
assert_same([1, 1, 1, 2], array_column(basile_meilleurs_passages($scores, 4), 'id_article'), 'trois passages au plus par article');

assert_same(
	[2, 3],
	array_column(basile_meilleurs_passages($scores, 4, 3, static fn(int $id): bool => $id !== 1), 'id_article'),
	'articles non visibles ecartes sans occuper de place'
);

$maintenant = strtotime('2026-06-01 12:00:00');
assert_same(true, basile_est_postdate('2026-06-02 00:00:00', $maintenant), 'article postdate');
assert_same(false, basile_est_postdate('2026-05-31 00:00:00', $maintenant), 'article deja publie');

// Anthropic
assert_same('Bonjour', basile_texte_anthropic(['content' => [
	['type' => 'thinking', 'thinking' => 'secret'],
	['type' => 'text', 'text' => 'Bon'],
	['type' => 'text', 'text' => 'jour'],
]]), 'bloc de reflexion ignore, textes reunis');
assert_same('', basile_texte_anthropic([]), 'reponse Anthropic sans contenu');

// Sources
$contextes = [['id' => 1, 'titre' => 'A', 'url' => 'u1'], ['id' => 1, 'titre' => 'A', 'url' => 'u1'], ['id' => 2, 'titre' => 'B', 'url' => 'u2']];
assert_same([['titre' => 'A', 'url' => 'u1'], ['titre' => 'B', 'url' => 'u2']], basile_sources('Reponse', $contextes), 'sources sans doublon');
assert_same([], basile_sources('« Je n’ai rien trouvé. »', $contextes), 'pas de sources en cas de refus');

echo "Tests fonctions pures OK (" . $tests . " assertions).\n";
