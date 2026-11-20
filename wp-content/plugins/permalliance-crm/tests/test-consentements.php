<?php
/**
 * Banc des consentements — sans WordPress.
 *
 * SI CE TEST CASSE APRÈS UNE RETOUCHE DE TEXTE : incrémenter
 * PA_Consentements::VERSION d'abord, reporter l'empreinte ensuite. Reporter
 * l'empreinte sans toucher à la version vide ce banc de son sens.
 *
 *   php tests/test-consentements.php
 */
declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../includes/class-pa-consentements.php';

$pass = 0; $fail = 0;
function check( string $label, bool $ok, string $detail = '' ): void {
	global $pass, $fail;
	if ( $ok ) { $pass++; echo "  ✓ $label\n"; }
	else { $fail++; echo "  ✗ $label" . ( $detail ? "\n      → $detail" : '' ) . "\n"; }
}

echo "\n1. Version\n";
check( 'format AAAA-MM-JJ, suffixe .N admis', 1 === preg_match( '~^\d{4}-\d{2}-\d{2}(\.\d+)?$~', PA_Consentements::VERSION ) );
check( 'date de la version plausible', strtotime( substr( PA_Consentements::VERSION, 0, 10 ) ) !== false );

echo "\n2. Empreinte — le texte n'a pas bougé sans que la version bouge\n";
check( 'empreinte calculée = empreinte inscrite', PA_Consentements::empreinte() === PA_Consentements::EMPREINTE,
	'calculée : ' . PA_Consentements::empreinte() );

echo "\n3. Corpus relevé dans Figma le 20 novembre 2026 (longueurs en caractères)\n";
$attendu = [
	'TRAITEMENT_LIBELLE' => 115,
	'TRAITEMENT_TEXTE'   => 563,
	'BASSIN_LIBELLE'     => 92,
	'BASSIN_TEXTE'       => 345,
];
// Texte du contact : approuvé par Bruno le 20 novembre 2026, pas encore dans Figma.
$attendu_demande = [
	'DEMANDE_LIBELLE' => mb_strlen( 'Nous avons besoin de votre autorisation afin de traiter votre demande selon notre politique de confidentialité.' ),
	'DEMANDE_TEXTE'   => mb_strlen( "J'autorise Permalliance à recueillir et à utiliser les renseignements de ce formulaire uniquement pour répondre à ma demande. Ils ne servent pas à de la prospection et sont conservés seulement le temps nécessaire au suivi de ma demande. Je peux retirer mon consentement en tout temps." ),
];
foreach ( $attendu as $const => $len ) {
	$v = constant( 'PA_Consentements::' . $const );
	check( "$const : $len caractères", mb_strlen( $v ) === $len, (string) mb_strlen( $v ) );
}
$cases = PA_Consentements::cases();
check( 'deux cases, dans l\'ordre traitement puis bassin', [ 'traitement', 'bassin' ] === array_keys( $cases ) );
check( 'traitement obligatoire', true === $cases['traitement']['requis'] );
check( 'bassin facultatif', false === $cases['bassin']['requis'] );
foreach ( $attendu_demande as $const => $len ) {
	$v = constant( 'PA_Consentements::' . $const );
	check( "$const : $len caractères (texte approuvé)", mb_strlen( $v ) === $len, (string) mb_strlen( $v ) );
}
$cd = PA_Consentements::case_demande();
check( 'contact : une case, obligatoire, nommée consentement_demande', true === $cd['requis'] && 'consentement_demande' === $cd['nom'] );
check( 'noms de champs attendus par les routes',
	'consentement_candidature' === $cases['traitement']['nom'] && 'consentement_bassin' === $cases['bassin']['nom'] );

echo "\n4. Mentions exigées (Loi 25)\n";
$t = PA_Consentements::corpus();
$mentions = [
	'finalité'                       => 'afin d\'évaluer ma candidature',
	'communication à des tiers'      => 'les communiquer aux employeurs',
	'traitement automatisé et IA'    => 'intelligence artificielle',
	'aucune décision uniquement automatisée' => 'aucune décision me concernant n\'est prise uniquement par un traitement automatisé',
	'révision humaine'               => 'une personne révise toujours le dossier',
	'retrait du consentement'        => 'retirer mon consentement en tout temps',
	'durée de conservation'          => 'durée maximale de trois ans',
	'destruction'                    => 'mon dossier sera détruit',
	'renvoi à la politique'          => 'politique de confidentialité',
];
foreach ( $mentions as $nom => $extrait ) {
	check( $nom, str_contains( $t, $extrait ) );
}
$td = PA_Consentements::DEMANDE_LIBELLE . ' ' . PA_Consentements::DEMANDE_TEXTE;
foreach ( [
	'contact — finalité limitée'      => 'uniquement pour répondre à ma demande',
	'contact — pas de prospection'    => 'ne servent pas à de la prospection',
	'contact — conservation bornée'   => 'le temps nécessaire au suivi de ma demande',
	'contact — retrait'               => 'retirer mon consentement en tout temps',
	'contact — renvoi à la politique' => 'politique de confidentialité',
] as $nom => $extrait ) {
	check( $nom, str_contains( $td, $extrait ) );
}

echo "\n5. Typographie\n";
check( 'aucun double espace', ! str_contains( $t, '  ' ) );
check( 'aucune barre oblique inverse', ! str_contains( $t, '\\' ) );
check( 'aucune balise', $t === strip_tags( $t ) );
foreach ( array_merge( $attendu, $attendu_demande ) as $const => $_ ) {
	$v = constant( 'PA_Consentements::' . $const );
	check( "$const sans espace en bordure", $v === trim( $v ) );
}

echo "\n6. Note au dossier\n";
$oui = PA_Consentements::pour_le_dossier( true );
$non = PA_Consentements::pour_le_dossier( false );
check( 'porte la version et l\'empreinte', str_contains( $oui, PA_Consentements::VERSION ) && str_contains( $oui, PA_Consentements::EMPREINTE ) );
check( 'recopie les quatre textes intégraux', str_contains( $oui, PA_Consentements::TRAITEMENT_TEXTE ) && str_contains( $oui, PA_Consentements::BASSIN_TEXTE )
	&& str_contains( $oui, PA_Consentements::TRAITEMENT_LIBELLE ) && str_contains( $oui, PA_Consentements::BASSIN_LIBELLE ) );
check( 'bassin coché quand accepté', str_contains( $oui, '[X] ' . PA_Consentements::BASSIN_LIBELLE ) );
check( 'bassin décoché quand refusé', str_contains( $non, '[ ] ' . PA_Consentements::BASSIN_LIBELLE ) );
$dem = PA_Consentements::pour_le_dossier_demande();
check( 'note de contact : version, empreinte et texte intégral',
	str_contains( $dem, PA_Consentements::VERSION ) && str_contains( $dem, PA_Consentements::EMPREINTE ) && str_contains( $dem, PA_Consentements::DEMANDE_TEXTE ) );
check( 'note de contact : ne porte pas les textes de candidature', ! str_contains( $dem, PA_Consentements::BASSIN_TEXTE ) );

echo "\n7. Version affichée — comparée, jamais consignée\n";
check( 'version identique conforme', PA_Consentements::version_affichee_conforme( PA_Consentements::VERSION ) );
check( 'version absente tolérée', PA_Consentements::version_affichee_conforme( '' ) );
check( 'version différente signalée', ! PA_Consentements::version_affichee_conforme( '2026-08-28' ) );

printf( "\n%s  %d réussis, %d échoués\n\n", $fail ? '⚠' : '✓', $pass, $fail );
exit( $fail ? 1 : 0 );
