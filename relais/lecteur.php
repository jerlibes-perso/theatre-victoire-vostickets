<?php
/*
 * Lecteur VosTickets du Theatre Victoire, sans WordPress.
 * Lit le catalogue, chaque fiche, ses tarifs, ses places restantes et les tarifs propres a chaque date.
 * Jerome Libes - Influa, marque du groupe IA GROUP.
 */

final class VT_Lecteur {

	const HOTE  = 'https://vostickets.fr';
	const SITE  = 'THEATRE_VICTOIRE';
	const PROC  = "PGE_SPECTACLE_FCH_WEB2.fctVueServeurSerialis\xC3\xA9_cha";
	const AGENT = 'TheatreVictoireRelais/1.0 (+https://www.theatrevictoire.com)';

	/* Pause entre deux requetes, en microsecondes : la lecture reste discrete. */
	public static $pause = 1200000;
	public static $requetes = 0;

	private static function http($url, $post = null, $jar = null) {
		usleep(self::$requetes ? self::$pause : 0);
		self::$requetes++;
		for ($i = 0; $i < 2; $i++) {
			$c = curl_init($url);
			curl_setopt_array($c, array(
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_TIMEOUT        => 30,
				CURLOPT_CONNECTTIMEOUT => 15,
				CURLOPT_USERAGENT      => self::AGENT,
				CURLOPT_ENCODING       => '',
			));
			if ($jar) {
				curl_setopt($c, CURLOPT_COOKIEJAR, $jar);
				curl_setopt($c, CURLOPT_COOKIEFILE, $jar);
			}
			if (null !== $post) {
				curl_setopt($c, CURLOPT_POST, true);
				curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
			}
			$b    = curl_exec($c);
			$code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
			curl_close($c);
			if (false !== $b && 200 === $code) {
				return (string) $b;
			}
			usleep(3000000);
		}
		return null;
	}

	private static function cle($date, $heure) {
		return substr($date, 0, 4) . '-' . substr($date, 4, 2) . '-' . substr($date, 6, 2) . ' ' . substr($heure, 0, 2) . ':' . substr($heure, 2, 2);
	}

	private static function propre($s) {
		return trim(preg_replace('/\s+/', ' ', (string) $s));
	}

	/** Catalogue : SPC => titre, dans l'ordre de VosTickets. Null si illisible. */
	public static function catalogue() {
		$h = self::http(self::HOTE . '/Billet/FR/catalogue-' . self::SITE . '.wb');
		if (null === $h) {
			return null;
		}
		$out = array();
		if (preg_match_all("/MurSpectacleClic\((\d+),\d+,'((?:[^'\\\\]|\\\\.)*)'/", $h, $m, PREG_SET_ORDER)) {
			foreach ($m as $x) {
				$out[(int) $x[1]] = self::propre(html_entity_decode(str_replace('&nbsp;', ' ', stripslashes($x[2])), ENT_QUOTES, 'UTF-8'));
			}
		}
		return $out;
	}

	/** Page d'une representation (0 : la premiere date) et sa vue serveur, dans la meme session. */
	private static function page($spc, $rpr) {
		$jar = tempnam(sys_get_temp_dir(), 'vt');
		$h   = self::http(self::HOTE . '/Billet/FR/representation-' . self::SITE . '-' . (int) $spc . '-' . (int) $rpr . '.wb', null, $jar);
		$j   = null;
		if (null !== $h && preg_match('~<form name="PGE_SPECTACLE_FCH_WEB2" action="([^"]+)"~', $h, $m)) {
			$r = self::http(self::HOTE . html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), array('WD_ACTION_' => 'AJAXEXECUTE', 'EXECUTEPROC' => self::PROC, 'WD_CONTEXTE_' => ''), $jar);
			$j = null === $r ? null : json_decode($r, true);
		}
		@unlink($jar);
		return array($h, is_array($j) ? $j : null);
	}

	private static function tarifs($j) {
		$out = array();
		foreach ((array) (isset($j['tblZNRSAISIE']) ? $j['tblZNRSAISIE'] : array()) as $t) {
			if (isset($t['chaTarifLib'])) {
				$out[] = array(
					'lib'  => self::propre($t['chaTarifLib']),
					'prix' => (float) (isset($t['numTarifPU']) ? $t['numTarifPU'] : 0),
					'com'  => self::propre(isset($t['chaTarifCom']) ? $t['chaTarifCom'] : ''),
				);
			}
		}
		return $out;
	}

	/**
	 * Fiche complete. $jours : horizon en jours pour relire les tarifs propres a chaque date (0 : aucune relecture).
	 */
	public static function fiche($spc, $jours = 0) {
		list($h, $j) = self::page($spc, 0);
		if (null === $h) {
			return null;
		}
		$f = array('spc' => (int) $spc, 'titre' => '', 'dates' => array(), 'places' => array(), 'tarifs' => array(), 'rpr' => array(), 'desc_url' => '', 'img' => '', 'tarifs_dates' => array(), 'vue' => null !== $j);
		if (preg_match('~<title>(.*?)</title>~s', $h, $m)) {
			$f['titre'] = self::propre(html_entity_decode(str_replace('&nbsp;', ' ', $m[1]), ENT_QUOTES, 'UTF-8'));
		}
		if (preg_match_all('~data-date="(\d{8})" data-heure="(\d{4})"~', $h, $m, PREG_SET_ORDER)) {
			foreach ($m as $x) {
				$f['dates'][] = self::cle($x[1], $x[2]);
			}
			$f['dates'] = array_values(array_unique($f['dates']));
			sort($f['dates']);
		}
		if (preg_match_all('~<option\b[^>]*>~i', $h, $m)) {
			foreach ($m[0] as $o) {
				if (preg_match('~data-idrpr="(\d+)"~', $o, $a) && preg_match('~data-date="(\d{8})"~', $o, $d) && preg_match('~data-heure="(\d{4})"~', $o, $u)) {
					$f['rpr'][self::cle($d[1], $u[1])] = (int) $a[1];
				}
			}
			ksort($f['rpr']);
		}
		if (preg_match('~(https://vosbillets-images[^"\']+/spectacle/' . (int) $spc . '/desc/[^"\']+\.html)~', $h, $m)) {
			$f['desc_url'] = $m[1];
		}
		if (preg_match('~(https://vosbillets-images[^"\']+/spectacle/' . (int) $spc . '/images/[^"\'\s]+\.(?:webp|jpe?g|png))~i', $h, $m)) {
			$f['img'] = $m[1];
		}
		if ($j) {
			$f['tarifs'] = self::tarifs($j);
			foreach ((array) (isset($j['tblCmb_jour']) ? $j['tblCmb_jour'] : array()) as $d) {
				if (!empty($d['chaDate']) && isset($d['entReste'])) {
					$f['places'][self::cle($d['chaDate'], $d['chaHeure'])] = (int) $d['entReste'];
				}
			}
		}
		if ($jours > 0 && $f['rpr']) {
			$maintenant = new DateTime('now', new DateTimeZone('Europe/Paris'));
			$debut      = $maintenant->format('Y-m-d H:i');
			$fin        = $maintenant->modify('+' . (int) $jours . ' days')->format('Y-m-d H:i');
			$premier    = true;
			foreach ($f['rpr'] as $k => $rpr) {
				if ($k < $debut || $k > $fin) {
					continue;
				}
				if ($premier && $f['dates'] && $k === $f['dates'][0] && $j) {
					/* La page par defaut montre deja la premiere date. */
					$f['tarifs_dates'][$k] = $f['tarifs'];
				} else {
					list(, $jr) = self::page($spc, $rpr);
					if ($jr) {
						$f['tarifs_dates'][$k] = self::tarifs($jr);
					}
				}
				$premier = false;
			}
		}
		return $f;
	}
}
