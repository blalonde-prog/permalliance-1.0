<?php
/**
 * Banc du groupe de champs ACF — sans WordPress.
 *
 *   php tests/test-champs-acf.php
 *
 * La conformité aux descriptions Figma est contrôlée par inc/acf/gen.py, qui
 * refuse d'écrire le fichier sinon. Ce banc contrôle le fichier écrit.
 */
declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ );
$groupes = require __DIR__ . '/../inc/acf/champs-sections.php';

$pass = 0; $fail = 0;
function check( string $label, bool $ok, string $detail = '' ): void {
	global $pass, $fail;
	if ( $ok ) { $pass++; echo "  ✓ $label\n"; }
	else { $fail++; echo "  ✗ $label" . ( $detail ? "\n      → $detail" : '' ) . "\n"; }
}

/** Parcourt tous les champs, sous-champs compris. */
function tous( array $champs, string $chemin = '' ): array {
	$out = [];
	foreach ( $champs as $c ) {
		$p         = $chemin . '/' . $c['name'];
		$out[ $p ] = $c;
		if ( ! empty( $c['sub_fields'] ) ) {
			$out += tous( $c['sub_fields'], $p );
		}
		foreach ( $c['layouts'] ?? [] as $l ) {
			$out += tous( $l['sub_fields'], $p . '/' . $l['name'] );
		}
	}
	return $out;
}

$par_cle = [];
foreach ( $groupes as $g ) {
	foreach ( $g['fields'] as $f ) {
		$par_cle[ $f['key'] ] = $f;
	}
}

echo "\n1. Groupes\n";
check( 'deux groupes', 2 === count( $groupes ) );
[ $sections, $blocs ] = $groupes;
check( 'sections : sur les pages et les articles',
	[ 'page', 'post' ] === array_map( static fn( $r ) => $r[0]['value'], $sections['location'] ) );
check( 'blocs d\'article : sur les articles seulement', [ [ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ] ] ] === $blocs['location'] );

$L  = array_column( $sections['fields'][0]['layouts'], null, 'name' );
$LB = array_column( $blocs['fields'][0]['layouts'], null, 'name' );

echo "\n2. Layouts\n";
check( '22 layouts de section', 22 === count( $L ), (string) count( $L ) );
check( '3 blocs d\'article', [ 'sommaire', 'encadre_a_retenir', 'signature_auteur' ] === array_keys( $LB ) );
foreach ( array_merge( array_keys( $L ), array_keys( $LB ) ) as $nom ) {
	check( "« $nom » est un nom de fichier valide (le layout EST le partiel)", 1 === preg_match( '~^[a-z0-9_]+$~', $nom ) );
}
check( 'chaque bloc d\'article ne s\'ajoute qu\'une fois', [ 1, 1, 1 ] === array_values( array_column( $LB, 'max', 'name' ) ) );

echo "\n3. Champs communs\n";
$noms = static fn( array $layout ) => array_column( $layout['sub_fields'], 'name' );
foreach ( $L as $nom => $layout ) {
	check( "$nom porte fond", in_array( 'fond', $noms( $layout ), true ) );
	if ( 'hero' === $nom ) {
		check( 'hero ne porte pas espacement (sa description ne le nomme pas ; la hauteur en tient lieu)', ! in_array( 'espacement', $noms( $layout ), true ) );
	} else {
		check( "$nom porte espacement", in_array( 'espacement', $noms( $layout ), true ) );
	}
}
foreach ( $LB as $nom => $layout ) {
	check( "bloc $nom : ni fond ni espacement (colonne de lecture)", ! array_intersect( [ 'fond', 'espacement' ], $noms( $layout ) ) );
}
$fond = array_column( $L['texte_riche']['sub_fields'], null, 'name' )['fond'];
check( 'fond : trois surfaces', [ 'clair', 'vert', 'vert_motif' ] === array_keys( $fond['choices'] ) );

echo "\n4. Clés\n";
$tout = tous( $sections['fields'] ) + tous( $blocs['fields'] );
$cles = array_column( $tout, 'key' );
foreach ( $sections['fields'][0]['layouts'] + $blocs['fields'][0]['layouts'] as $l ) {
	$cles[] = $l['key'];
}
check( count( $cles ) . ' clés, toutes uniques', count( $cles ) === count( array_unique( $cles ) ) );
check( 'format field_/layout_ + 13 hexadécimaux', ! array_filter( $cles, static fn( $k ) => ! preg_match( '~^(field|layout)_[0-9a-f]{13}$~', $k ) ) );
$par_cle = array_column( $tout, null, 'key' );
$renvois = 0;
foreach ( $tout as $chemin => $c ) {
	foreach ( $c['conditional_logic'] ?? [] as $ou ) {
		foreach ( $ou as $et ) {
			$renvois++;
			check( "renvoi conditionnel de $chemin vers une clé qui existe", isset( $par_cle[ $et['field'] ] ) );
		}
	}
}
check( 'au moins un renvoi conditionnel contrôlé', $renvois > 0 );

echo "\n5. Champs qui portent une décision\n";
$c = static fn( string $layout, string $champ, array $src ) => array_column( $src[ $layout ]['sub_fields'], null, 'name' )[ $champ ] ?? null;
check( 'grille_postes.etat_vide', null !== $c( 'grille_postes', 'etat_vide', $L ) );
check( 'grille_articles.etat_vide (décision du 18 septembre)', null !== $c( 'grille_articles', 'etat_vide', $L ) );
check( 'faq.balisage_faq, oui par défaut', 1 === $c( 'faq', 'balisage_faq', $L )['default_value'] );
check( 'logos_partenaires.niveaux_de_gris, oui par défaut', 1 === $c( 'logos_partenaires', 'niveaux_de_gris', $L )['default_value'] );
check( 'texte_riche.mesure et ancre', null !== $c( 'texte_riche', 'mesure', $L ) && null !== $c( 'texte_riche', 'ancre', $L ) );
check( 'hero.image', null !== $c( 'hero', 'image', $L ) );
$g = $c( 'bande_images', 'images', $L );
check( 'bande_images : galerie de 4 à 8', 'gallery' === $g['type'] && 4 === $g['min'] && 8 === $g['max'] );
check( 'formulaire_employeur : aucun destinataire (décision du 20 novembre)', null === $c( 'formulaire_employeur', 'destinataire', $L ) );
check( 'formulaire_contact : sujets → libellé', 'libelle' === $c( 'formulaire_contact', 'sujets', $L )['sub_fields'][0]['name'] );
check( 'formulaire_depot_cv : secteurs sur la taxonomie des postes', 'poste_categorie' === $c( 'formulaire_depot_cv', 'secteurs', $L )['taxonomy'] );
check( 'hero : boutons au plus 2, sans champ de style', 2 === $c( 'hero', 'boutons', $L )['max']
	&& [ 'libelle', 'lien' ] === array_column( $c( 'hero', 'boutons', $L )['sub_fields'], 'name' ) );
check( 'signature_auteur : pas de bascule « surcharger » (description)', null === $c( 'signature_auteur', 'surcharger', $LB ) );
$p = $c( 'encadre_a_retenir', 'points', $LB );
check( 'encadre_a_retenir : 3 à 5 points', 3 === $p['min'] && 5 === $p['max'] );
check( 'sommaire : entrées affichées seulement en saisie manuelle', isset( $c( 'sommaire', 'entrees', $LB )['conditional_logic'] ) );

printf( "\n%s  %d réussis, %d échoués\n\n", $fail ? '⚠' : '✓', $pass, $fail );
exit( $fail ? 1 : 0 );
