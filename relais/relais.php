<?php
/*
 * Relais VosTickets du Theatre Victoire.
 * Lit VosTickets hors de l'hebergement du site et publie un releve JSON que l'extension
 * Influa VosTickets Sync du site recupere. Jerome Libes - Influa, marque du groupe IA GROUP.
 *
 * php relais.php [fichier de sortie] [horizon des tarifs par date, en jours]
 */

require __DIR__ . '/lecteur.php';

$sortie  = isset($argv[1]) ? $argv[1] : __DIR__ . '/../donnees/vostickets.json';
$horizon = isset($argv[2]) ? (int) $argv[2] : 120;

/* Produits cadeaux et exclus : pas de tarifs par date a relire. */
$sans_dates = array(18397, 25309, 25315, 35838, 20531, 22070);

$avant = is_file($sortie) ? json_decode((string) file_get_contents($sortie), true) : null;
$cat   = VT_Lecteur::catalogue();
if (!$cat) {
	fwrite(STDERR, "Catalogue VosTickets illisible : releve precedent conserve.\n");
	exit(1);
}

$fiches  = array();
$erreurs = 0;
foreach ($cat as $spc => $titre) {
	$f = VT_Lecteur::fiche($spc, in_array($spc, $sans_dates, true) ? 0 : $horizon);
	if (!$f || !$f['vue']) {
		$erreurs++;
		/* Fiche illisible : on reprend celle du releve precedent pour ne rien effacer. */
		if (is_array($avant) && isset($avant['fiches'][$spc])) {
			$fiches[$spc] = $avant['fiches'][$spc] + array('ancienne' => 1);
		}
		continue;
	}
	unset($f['vue']);
	$fiches[$spc] = $f;
}

if ($erreurs > max(2, count($cat) / 3)) {
	fwrite(STDERR, "Trop de fiches illisibles ($erreurs) : releve precedent conserve.\n");
	exit(1);
}

$releve = array(
	'format'    => 1,
	'genere'    => gmdate('c'),
	'requetes'  => VT_Lecteur::$requetes,
	'erreurs'   => $erreurs,
	'catalogue' => $cat,
	'fiches'    => $fiches,
);
@mkdir(dirname($sortie), 0755, true);
file_put_contents($sortie, json_encode($releve, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
echo count($fiches) . ' fiches, ' . VT_Lecteur::$requetes . ' requetes, ' . $erreurs . " erreurs.\n";
