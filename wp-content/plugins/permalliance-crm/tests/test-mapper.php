<?php
/**
 * Banc d'essai du mappeur — la pièce critique pour la confidentialité client.
 * Stubs WordPress minimaux, puis fiche réelle tirée du CRM Permalliance.
 */
declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );

function apply_filters( string $h, $v, ...$a ) { return $v; }
function wp_strip_all_tags( string $s ): string { return trim( strip_tags( $s ) ); }
function remove_accents( string $s ): string {
	return strtr( $s, [ 'é'=>'e','è'=>'e','ê'=>'e','à'=>'a','â'=>'a','ô'=>'o','î'=>'i','ï'=>'i','ç'=>'c','û'=>'u','ù'=>'u' ] );
}
function wp_kses( string $html, array $allowed ): string {
	return strip_tags( $html, '<' . implode( '><', array_keys( $allowed ) ) . '>' );
}

require __DIR__ . '/../includes/class-pa-mapper.php';

$pass = 0; $fail = 0;
function check( string $label, bool $ok, string $detail = '' ): void {
	global $pass, $fail;
	if ( $ok ) { $pass++; echo "  ✓ $label\n"; }
	else { $fail++; echo "  ✗ $label" . ( $detail ? "\n      → $detail" : '' ) . "\n"; }
}

// ---------------------------------------------------------------- fiche réelle
$job = [
	'slug'            => '17865482292760087218Wpm',
	'name'            => 'Commis aux comptes payables et recevables',
	'city'            => 'Montréal', 'state' => 'Québec', 'country' => 'Canada',
	'createdOn'       => 1786548229, 'updatedOn' => 1788099079,
	'jobType'         => 'fulltime', 'jobTypeLabel' => 'Full Time', 'remote' => '0',
	'annualSalaryMin' => 50000, 'annualSalaryMax' => 70000,
	'salaryType'      => 'annual', 'symbol' => '$CAD ',
	'minExperienceInYears' => 3, 'noOfOpenings' => 1,
	'jobCategory'     => 'comptabilité', 'jobSkill' => 'recevable,payable',
	'jobStatus'       => 1, 'customColumn5' => 'YES', 'showCompany' => 0,
	'jdText'          => '<h1>Commis aux comptes</h1><p>Entreprise du secteur Chabanel.</p>'
		. '<h2>Profil recherché</h2><ul><li><p>3 ans d\'expérience.</p></li></ul>'
		. '<h2>Pour soumettre votre candidature</h2>'
		. '<p>Faites parvenir votre CV à :</p>'
		. '<p><strong><a href="mailto:mroy@permalliance.ca">mroy@permalliance.ca</a></strong></p>'
		. '<p>Seules les candidatures retenues seront contactées.</p>',
	// Champs qui ne doivent JAMAIS ressortir :
	'companyName'     => 'WC&Co Brands',
	'companyAddress'  => '1505 Antonio Barbeau Street, Montreal, Quebec H4N 2R5, CA',
	'companyWebsite'  => 'https://www.wccobrands.com/',
	'contactName'     => 'Richard W.',
	'contactEmail'    => 'richard@wccobrands.com',
	'billRate'        => 0,
	'customColumn2'   => 22.5,
	'customColumn3'   => 'PO-2026-118',
];

echo "\n1. Publiabilité\n";
check( 'YES + Open publie', PA_Mapper::is_publishable( $job ) );
check( 'NO + Open ne publie pas', ! PA_Mapper::is_publishable( array_merge( $job, [ 'customColumn5' => 'NO' ] ) ) );
check( 'YES + Closed ne publie pas', ! PA_Mapper::is_publishable( array_merge( $job, [ 'jobStatus' => 0 ] ) ) );
check( 'YES + Placed ne publie pas', ! PA_Mapper::is_publishable( array_merge( $job, [ 'jobStatus' => 5119 ] ) ) );
check( 'drapeau vide ne publie pas', ! PA_Mapper::is_publishable( array_merge( $job, [ 'customColumn5' => '' ] ) ) );
check( 'titre vide ne publie pas', ! PA_Mapper::is_publishable( array_merge( $job, [ 'name' => '  ' ] ) ) );

$out = PA_Mapper::to_public( $job );

echo "\n2. Confidentialité client — aucune fuite\n";
$blob = strtolower( json_encode( $out, JSON_UNESCAPED_UNICODE ) );
foreach ( [ 'wc&co', 'wccobrands', 'antonio barbeau', 'richard', 'po-2026' ] as $secret ) {
	check( "« $secret » absent de la sortie", ! str_contains( $blob, strtolower( $secret ) ) );
}
foreach ( PA_Mapper::FORBIDDEN as $f ) {
	check( "clé $f absente", ! array_key_exists( $f, $out ) );
}

echo "\n3. Description assainie\n";
check( 'adresse courriel retirée', ! str_contains( $out['description'], '@' ), $out['description'] );
check( 'section « soumettre votre candidature » retirée',
	! str_contains( mb_strtolower( $out['description'] ), 'soumettre votre candidature' ) );
check( 'contenu utile conservé', str_contains( $out['description'], 'Profil recherché' ) );
check( 'h1 rétrogradé en h2', ! str_contains( $out['description'], '<h1' ) && str_contains( $out['description'], '<h2' ) );
check( 'liste conservée', str_contains( $out['description'], '<li>' ) );

echo "\n4. Salaire\n";
check( 'min/max lus', 50000 === $out['salaire']['min'] && 70000 === $out['salaire']['max'] );
check( 'devise extraite de « $CAD »', 'CAD' === $out['salaire']['devise'], $out['salaire']['devise'] );
check( 'unité annuelle', 'YEAR' === $out['salaire']['unite'] );
$inv = PA_Mapper::to_public( array_merge( $job, [ 'annualSalaryMin' => 70000, 'annualSalaryMax' => 50000 ] ) );
check( 'fourchette inversée corrigée', 50000 === $inv['salaire']['min'] && 70000 === $inv['salaire']['max'] );
$nosal = PA_Mapper::to_public( array_merge( $job, [ 'annualSalaryMin' => 0, 'annualSalaryMax' => 0 ] ) );
check( 'absence de salaire tolérée', null === $nosal['salaire'] );

echo "\n5. Catégories — les incohérences relevées à l'audit\n";
$cas = [
	'administration'          => 'Administration',
	'Administration'          => 'Administration',
	'comptabilité'            => 'Finance et comptabilité',
	'Finance et comptabilité' => 'Finance et comptabilité',
	'Atelier mécanique'       => 'Mécanique',
	'Mécanique'               => 'Mécanique',
	'Logistique'              => 'Logistique',
	'Ventes'                  => 'Ventes',
	''                        => '',
];
foreach ( $cas as $in => $expected ) {
	$got = PA_Mapper::normalize_category( (string) $in );
	check( sprintf( '« %s » → « %s »', $in ?: '(vide)', $expected ?: '(vide)' ), $got === $expected, "obtenu : $got" );
}

echo "\n6. Date d'expiration\n";
check( 'dérivée de la dernière mise à jour, pas de la création',
	$out['valid_through'] === 1788099079 + 90 * 86400,
	date( 'Y-m-d', $out['valid_through'] ) );
check( 'un poste vieux mais actif reste valide', $out['valid_through'] > time() );

echo "\n7. Divers\n";
check( 'type d\'emploi mappé', 'FULL_TIME' === $out['type_emploi'] );
check( 'mode présentiel', 'Présentiel' === $out['mode'] );
check( 'télétravail (remote=1)', 'Télétravail' === PA_Mapper::to_public( array_merge( $job, [ 'remote' => '1' ] ) )['mode'] );
check( 'hybride (remote=2)', 'Hybride' === PA_Mapper::to_public( array_merge( $job, [ 'remote' => '2' ] ) )['mode'] );
check( 'compétences séparées', [ 'recevable', 'payable' ] === $out['competences'] );
check( 'identifiant CRM conservé', '17865482292760087218Wpm' === $out['crm_slug'] );

printf( "\n%s  %d réussis, %d échoués\n\n", $fail ? '⚠' : '✓', $pass, $fail );
exit( $fail ? 1 : 0 );
