<?php
/**
 * Banc des partiels — sur les sources, sans WordPress.
 *
 *   php tests/test-partiels.php
 *
 * Trois règles :
 *   1. aucun partiel ne lit un champ qui n'est pas déclaré dans le groupe ACF,
 *      et aucun champ déclaré ne reste sans lecteur ;
 *   2. fond et espacement sont lus une seule fois, par l'enveloppe ;
 *   3. toute classe pa- écrite dans un partiel existe dans une feuille du thème.
 */
declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ );
$THEME   = dirname( __DIR__ );
$groupes = require $THEME . '/inc/acf/champs-sections.php';

$pass = 0; $fail = 0;
function check( string $label, bool $ok, string $detail = '' ): void {
	global $pass, $fail;
	if ( $ok ) { $pass++; echo "  ✓ $label\n"; }
	else { $fail++; echo "  ✗ $label" . ( $detail ? "\n      → $detail" : '' ) . "\n"; }
}

/** Noms de champs déclarés pour un layout, sous-champs compris. */
function declares( array $layout ): array {
	$noms = [];
	$f    = static function ( array $champs ) use ( &$f, &$noms ) {
		foreach ( $champs as $c ) {
			$noms[] = $c['name'];
			if ( ! empty( $c['sub_fields'] ) ) {
				$f( $c['sub_fields'] );
			}
		}
	};
	$f( $layout['sub_fields'] );
	return array_values( array_unique( $noms ) );
}

$layouts = [];
foreach ( $groupes as $g ) {
	foreach ( $g['fields'][0]['layouts'] as $l ) {
		$layouts[ $l['name'] ] = $l;
	}
}

// Clés de tableaux que WordPress et ACF fournissent eux-mêmes : lues sans être déclarées.
const CLES_ACF = [ 'acf_fc_layout', 'url', 'title', 'target', 'ID', 'rang', 'post_id', 'poste_id', 'poste', 'article', 'message', 'cache', 'type', 'objets', 'taxonomie' ];

echo "\n1. Un partiel par layout, et réciproquement\n";
$fichiers = array_map( static fn( $f ) => basename( $f, '.php' ), glob( $THEME . '/sections/*.php' ) );
sort( $fichiers );
$attendus = array_keys( $layouts );
sort( $attendus );
check( count( $attendus ) . ' layouts, ' . count( $fichiers ) . ' partiels, mêmes noms', $attendus === $fichiers,
	'sans partiel : ' . implode( ', ', array_diff( $attendus, $fichiers ) ) . ' · orphelins : ' . implode( ', ', array_diff( $fichiers, $attendus ) ) );

$rendu_src    = (string) file_get_contents( "$THEME/inc/class-pa-section-rendu.php" );
$reglages_src = (string) @file_get_contents( "$THEME/inc/reglages-formulaires.php" );

echo "\n2. Champs lus = champs déclarés\n";
foreach ( $layouts as $nom => $layout ) {
	$src = (string) @file_get_contents( "$THEME/sections/$nom.php" );
	// Lectures seulement : $args et $contexte sont écrits par le partiel, pas lus d'ACF.
	preg_match_all( "~\\$(\\w+)((?:\\[\\s*'[a-z_]+'\\s*\\])+)~", $src, $m, PREG_SET_ORDER );
	$lus = [];
	foreach ( $m as $chaine ) {
		if ( in_array( $chaine[1], [ 'args', 'contexte', 'schema' ], true ) ) {
			continue;
		}
		preg_match_all( "~'([a-z_]+)'~", $chaine[2], $idx );
		$lus = array_merge( $lus, $idx[1] );
	}
	$lus = array_values( array_unique( $lus ) );
	// Lecteurs hors partiel : l'aide des boutons, l'enveloppe (ancre), les réglages de formulaire.
	if ( str_contains( $src, '::boutons(' ) ) {
		$lus = array_merge( $lus, [ 'libelle', 'lien' ] );
	}
	if ( 'texte_riche' === $nom && str_contains( $rendu_src, "\$r['ancre']" ) ) {
		$lus[] = 'ancre';
	}
	if ( str_contains( $reglages_src, "'$nom' === \$r['acf_fc_layout']" ) ) {
		preg_match_all( "~\\[\\s*'([a-z_]+)'\\s*\\]~", $reglages_src, $mr );
		$lus = array_merge( $lus, array_intersect( $mr[1], declares( $layout ) ) );
	}
	$decl     = declares( $layout );
	$horsdecl = array_diff( $lus, $decl, CLES_ACF );
	check( "$nom : ne lit que des champs déclarés", ! $horsdecl, implode( ', ', $horsdecl ) );
	$sans = array_diff( $decl, $lus, [ 'fond', 'espacement' ] );
	check( "$nom : chaque champ déclaré a un lecteur", ! $sans, implode( ', ', $sans ) );
	check( "$nom : ne relit ni fond ni espacement (l'enveloppe s'en charge)", ! array_intersect( [ 'fond', 'espacement' ], $lus ) );
}

echo "\n3. Classes pa- définies dans les feuilles\n";
$css = '';
foreach ( glob( $THEME . '/assets/css/*.css' ) as $f ) {
	$css .= file_get_contents( $f );
}
preg_match_all( '~\.(pa-[a-z0-9_-]+)~', $css, $m );
$definies = array_flip( $m[1] );

$sources = array_merge( glob( "$THEME/sections/*.php" ), glob( "$THEME/pieces/*.php" ), glob( "$THEME/partiels/*.php" ), [ "$THEME/inc/class-pa-section-rendu.php", "$THEME/inc/formulaires.php" ] );
$utilisees = [];
foreach ( $sources as $f ) {
	$src = (string) file_get_contents( $f );
	// Attributs class="…" : on retire le PHP, on garde les jetons statiques.
	preg_match_all( '~class="([^"]*)"~', $src, $attrs );
	foreach ( $attrs[1] as $a ) {
		$a = preg_replace( '~<\?php.*?\?>~s', ' ', $a );
		foreach ( preg_split( '~\s+~', (string) $a ) as $c ) {
			// Un jeton construit (sprintf, concaténation) n'est pas une classe : %1$s, 'pa-rangee--' . n.
			if ( str_starts_with( $c, 'pa-' ) && ! str_ends_with( $c, '-' ) && ! preg_match( "~[%']~", $c ) ) {
				$utilisees[ $c ][] = basename( $f );
			}
		}
	}
	// Chaînes PHP qui composent des classes : 'pa-xxx'
	preg_match_all( "~'(pa-[a-z0-9_-]+(?: pa-[a-z0-9_-]+)*)'~", $src, $chaines );
	foreach ( $chaines[1] as $chaine ) {
		foreach ( explode( ' ', $chaine ) as $c ) {
			if ( ! str_ends_with( $c, '-' ) ) {
				$utilisees[ $c ][] = basename( $f );
			}
		}
	}
}
// Classes composées dynamiquement : leurs valeurs possibles, une par une.
$dynamiques = [
	'pa-section--' => array_keys( $layouts ),
	'pa-fond--' => [ 'clair', 'vert', 'vert_motif' ],
	'pa-esp--' => [ 'serre', 'normal', 'large' ],
	'pa-hero--' => [ 'compacte', 'normale', 'haute' ],
	'pa-bande-images--' => [ 'compacte' ],
	'pa-texte-riche--' => [ 'etroite' ],
	'pa-deux-colonnes--' => [ 'un_tiers', 'moitie', 'deux_tiers' ],
	'pa-texte-image--image-' => [ 'gauche' ],
	'pa-citation--image-' => [ 'gauche', 'droite' ],
	'pa-grille--' => [ '2', '3', '4' ],
	'pa-panneau-formulaire--' => [ 'depot-cv', 'employeur', 'contact' ],
];
// Classes posées par l'enveloppe mais volontairement sans règle propre.
$sans_regle = [ 'pa-section--hero' => 0 ];
foreach ( $dynamiques as $prefixe => $valeurs ) {
	foreach ( $valeurs as $v ) {
		$utilisees[ $prefixe . $v ][] = 'dynamique';
	}
}
// Des sections n'ont pas besoin de règle à leur nom : seules celles qui en ont une sont vérifiées par le CSS.
foreach ( array_keys( $layouts ) as $l ) {
	if ( ! isset( $definies[ 'pa-section--' . $l ] ) ) {
		unset( $utilisees[ 'pa-section--' . $l ] );
	}
}
$manquantes = array_diff_key( $utilisees, $definies );
foreach ( [ 'pa-clair', 'pa-fonce' ] as $c ) {
	unset( $manquantes[ $c ] ); // définies dans base.css sous forme de sélecteur de contexte
}
check( count( $utilisees ) . ' classes utilisées, toutes définies', ! $manquantes,
	implode( ', ', array_map( static fn( $c, $f ) => $c . ' (' . implode( ',', array_unique( $f ) ) . ')', array_keys( $manquantes ), $manquantes ) ) );

echo "\n4. Sécurité de sortie\n";
foreach ( $sources as $f ) {
	$src = (string) file_get_contents( $f );
	$nus = preg_match_all( '~echo\s+\$(r|item|q|e|h|b|logo|etape|poste|a)\[~', $src );
	check( basename( $f ) . ' : aucun champ écrit sans échappement', 0 === $nus );
}

echo "\n5. Points de comportement\n";
$faq = (string) file_get_contents( "$THEME/sections/faq.php" );
check( 'FAQ : bouton dans un titre, aria-expanded, réponse dans le HTML', str_contains( $faq, '<h3 class="pa-faq__question">' ) && str_contains( $faq, 'aria-expanded="false"' ) && str_contains( $faq, 'pa-faq__reponse' ) );
check( 'FAQ : pas de <details>', ! str_contains( $faq, '<details' ) );
$rendu = (string) file_get_contents( "$THEME/inc/class-pa-section-rendu.php" );
check( 'une seule fonction d\'ancre, appelée par le sommaire', 1 === substr_count( $rendu, 'function ancre_de' ) && str_contains( (string) file_get_contents( "$THEME/sections/sommaire.php" ), '::ancre_de(' ) );
foreach ( [ 'formulaire_candidature', 'formulaire_depot_cv', 'formulaire_employeur', 'formulaire_contact' ] as $f ) {
	$src = (string) file_get_contents( "$THEME/sections/$f.php" );
	check( "$f : délègue à l'action pa_formulaire, n'écrit aucun champ de formulaire", str_contains( $src, "do_action( 'pa_formulaire'" ) && ! str_contains( $src, '<input' ) );
}
check( 'carte de poste : un seul élément interactif', 1 === substr_count( (string) file_get_contents( "$THEME/pieces/carte-poste.php" ), '<a ' ) );

printf( "\n%s  %d réussis, %d échoués\n\n", $fail ? '⚠' : '✓', $pass, $fail );
exit( $fail ? 1 : 0 );
