<?php
/**
 * Banc des routes publiques — sans WordPress.
 *
 * Exécute les quatre routes contre un CRM et une messagerie factices, et
 * vérifie : le contrat des champs, la lecture de tout ce qui est déclaré,
 * la revalidation des listes contre la page, les messages de refus, la
 * destruction du fichier temporaire et l'absence de stockage local.
 *
 *   php tests/test-demandes.php
 */
declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MB_IN_BYTES', 1048576 );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/pa-banc-' . getmypid() );
define( 'AUTH_KEY', 'banc' );

// ------------------------------------------------------------ bouchons WordPress
$GLOBALS['_t']      = [];   // transients
$GLOBALS['_mails']  = [];
$GLOBALS['_crm']    = [];   // appels CRM
$GLOBALS['_alerts'] = [];
$GLOBALS['_crm_panne'] = false;
$GLOBALS['_filtres'] = [];

class WP_REST_Response { public function __construct( public array $data, public int $status ) {} }
class WP_REST_Request {
	public function __construct( private string $route, private array $params, private array $files = [] ) {}
	public function get_route(): string { return $this->route; }
	public function get_param( string $k ) { return $this->params[ $k ] ?? null; }
	public function get_file_params(): array { return $this->files; }
	public function lus(): array { return $GLOBALS['_lus'] ?? []; }
}
class WP_Post { public function __construct( public int $ID, public string $post_type, public string $post_status ) {} }

function add_action( ...$a ) {} function register_rest_route( ...$a ) {}
function wp_next_scheduled( ...$a ) { return 1; }
function add_filter( string $h, callable $f ) { $GLOBALS['_filtres'][ $h ] = $f; }
function apply_filters( string $h, $v, ...$a ) { return isset( $GLOBALS['_filtres'][ $h ] ) ? $GLOBALS['_filtres'][ $h ]( $v, ...$a ) : $v; }
function do_action( string $h, ...$a ) { $GLOBALS['_actions'][] = $h; }
function get_transient( $k ) { return $GLOBALS['_t'][ $k ] ?? false; }
function set_transient( $k, $v, $t ) { $GLOBALS['_t'][ $k ] = $v; }
function sanitize_text_field( string $s ): string { return trim( strip_tags( $s ) ); }
function sanitize_textarea_field( string $s ): string { return trim( strip_tags( $s ) ); }
function sanitize_email( string $s ): string { return trim( $s ); }
function sanitize_file_name( string $s ): string { return preg_replace( '~[^\w.\-]~', '', $s ); }
function esc_url_raw( string $s ): string { return filter_var( $s, FILTER_VALIDATE_URL ) ? $s : ''; }
function is_email( string $s ) { return filter_var( $s, FILTER_VALIDATE_EMAIL ) ? $s : false; }
function get_option( string $k ) { return 'admin_email' === $k ? 'admin@permalliance.test' : false; }
function wp_mail( $to, $sujet, $corps, $entetes = [] ) { $GLOBALS['_mails'][] = compact( 'to', 'sujet', 'corps', 'entetes' ); return true; }
function get_post( int $id ) {
	return match ( $id ) {
		10 => new WP_Post( 10, 'page', 'publish' ),
		11 => new WP_Post( 11, 'page', 'draft' ),
		20 => new WP_Post( 20, 'poste', 'publish' ),
		default => null,
	};
}
function get_post_meta( $id, $k, $s ) { return '_pa_crm_slug' === $k ? 'JOB123' : ''; }
function get_the_title( $p ) { return 'Estimateur(trice) électrique'; }
function wp_date( $f, $t = null ) { return date( $f, $t ?? time() ); } // signature réelle : horodatage facultatif
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_remote_post( ...$a ) { return []; }
function wp_generate_uuid4() { return 'uuid'; }
function wp_mkdir_p( $d ) { return @mkdir( $d, 0777, true ); }
function pa_secret( string $n ): string { return ''; }

final class PA_Log { public static function alert( string $m ): void { $GLOBALS['_alerts'][] = $m; } }
final class PA_Poste {
	public const CPT = 'poste'; public const M_CRM_SLUG = '_pa_crm_slug';
	public static function is_comble( int $id ): bool { return false; }
}
final class PA_CRM_Client {
	private function appel( string $m, array $a ): array {
		if ( $GLOBALS['_crm_panne'] ) { throw new RuntimeException( 'CRM injoignable' ); }
		$GLOBALS['_crm'][] = [ $m, $a ];
		return [ 'slug' => 'CAND1' ];
	}
	public function create_candidate( array $f ): array { return $this->appel( __FUNCTION__, $f ); }
	public function upload_resume( string $s, string $p, string $n ): array {
		$GLOBALS['_cv_lu'] = is_readable( $p );
		return $this->appel( __FUNCTION__, [ $s, $n ] );
	}
	public function assign_candidate_to_job( string $c, string $j ): array { return $this->appel( __FUNCTION__, [ $c, $j ] ); }
	public function create_note( array $n ): array { return $this->appel( __FUNCTION__, $n ); }
	public function create_task( array $t ): array { return $this->appel( __FUNCTION__, $t ); }
}
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }

require __DIR__ . '/../includes/class-pa-consentements.php';
require __DIR__ . '/../includes/class-pa-garde.php';
require __DIR__ . '/../includes/class-pa-application.php';
require __DIR__ . '/../includes/class-pa-demandes.php';

$pass = 0; $fail = 0;
function check( string $label, bool $ok, string $detail = '' ): void {
	global $pass, $fail;
	if ( $ok ) { $pass++; echo "  ✓ $label\n"; }
	else { $fail++; echo "  ✗ $label" . ( $detail ? "\n      → $detail" : '' ) . "\n"; }
}
function reset_banc(): void {
	$GLOBALS['_t'] = []; $GLOBALS['_mails'] = []; $GLOBALS['_crm'] = [];
	$GLOBALS['_alerts'] = []; $GLOBALS['_crm_panne'] = false; $GLOBALS['_actions'] = [];
}
function envoyer( string $route, array $p, array $f = [] ): WP_REST_Response {
	reset_banc();
	return PA_Demandes::recevoir( new WP_REST_Request( '/permalliance/v1/' . $route, $p, $f ) );
}
function pdf( int $octets = 2000 ): array {
	$f = tempnam( sys_get_temp_dir(), 'cv' );
	file_put_contents( $f, "%PDF-1.4\n" . str_repeat( 'x', max( 0, $octets - 9 ) ) );
	return [ 'name' => 'cv.pdf', 'tmp_name' => $f, 'size' => filesize( $f ), 'error' => UPLOAD_ERR_OK ];
}

// Réglages que le thème fournit, par la même voie qu'en production.
add_filter( 'pa_formulaire_reglages', static function ( $r, string $route, int $page ) {
	return match ( $route ) {
		'contact'   => [ 'sujets' => [ 'Je cherche un emploi', 'Je veux recruter' ] ],
		'depot-cv'  => [ 'secteurs' => [ 'Construction', 'Manufacturier' ] ],
		default     => [],
	};
} );

$base = [ 'page_id' => 10, 'prenom' => 'Bruno', 'nom' => 'Lalonde', 'courriel' => 'b@exemple.ca', 'turnstile' => 'x' ];

// ------------------------------------------------------------------------------
echo "\n1. Contrat des champs\n";
foreach ( PA_Demandes::CHAMPS as $route => $champs ) {
	foreach ( [ 'page_id', 'prenom', 'nom', 'courriel', 'turnstile' ] as $c ) {
		check( "$route déclare $c", isset( $champs[ $c ] ) );
	}
}
check( 'contact : téléphone facultatif (Figma, pas d\'astérisque)', false === PA_Demandes::CHAMPS['contact']['telephone']['requis'] );
check( 'dépôt de CV : secteur obligatoire', true === PA_Demandes::CHAMPS['depot-cv']['secteur']['requis'] );
check( 'employeur : entreprise obligatoire', true === PA_Demandes::CHAMPS['employeur']['entreprise']['requis'] );
check( 'contact : consentement obligatoire (décision du 20 nov.)', true === ( PA_Demandes::CHAMPS['contact']['consentement_demande']['requis'] ?? null ) );
check( 'employeur : aucun consentement', ! array_filter( array_keys( PA_Demandes::CHAMPS['employeur'] ), static fn( $k ) => str_starts_with( $k, 'consentement' ) ) );
check( 'responsables relevés au CRM : Bruno 86469, Mélanie 87218', 86469 === PA_Demandes::RESPONSABLE && [ 87218 ] === PA_Demandes::COLLABORATEURS );
check( 'candidature : ni téléphone, ni disponibilité, ni expérience (décision du 19 sept.)',
	! array_intersect( [ 'telephone', 'disponibilite', 'experience' ], array_keys( PA_Application::CHAMPS ) ) );
foreach ( [ 'depot-cv', 'candidature' ] as $r ) {
	$ch = 'candidature' === $r ? PA_Application::CHAMPS : PA_Demandes::CHAMPS[ $r ];
	foreach ( PA_Consentements::cases() as $case ) {
		check( "$r déclare {$case['nom']}, requis = " . var_export( $case['requis'], true ),
			isset( $ch[ $case['nom'] ] ) && $ch[ $case['nom'] ]['requis'] === $case['requis'] );
	}
}

echo "\n2. Chaque champ déclaré est lu\n";
foreach ( array_keys( PA_Demandes::CHAMPS ) as $route ) {
	$p = [];
	foreach ( PA_Demandes::CHAMPS[ $route ] as $nom => $def ) {
		$p[ $nom ] = match ( $def['type'] ) { 'case' => '1', 'courriel' => 'a@b.ca', 'url' => 'https://linkedin.com/in/x', default => 'v' };
	}
	$lu = PA_Demandes::lire( $route, new WP_REST_Request( '/x/' . $route, $p ) );
	check( "$route : tout est lu", array_keys( $lu ) === array_keys( PA_Demandes::CHAMPS[ $route ] ) );
	$lu2 = PA_Demandes::lire( $route, new WP_REST_Request( '/x/' . $route, $p + [ 'intrus' => 'x' ] ) );
	check( "$route : un champ hors contrat est ignoré", ! isset( $lu2['intrus'] ) );
}

echo "\n3. Contact\n";
$ct = $base + [ 'sujet' => 'Je veux recruter', 'message' => 'Bonjour', 'consentement_demande' => '1' ];
$r = envoyer( 'contact', $ct );
check( 'accepté', 200 === $r->status, json_encode( $r->data ) );
check( 'une tâche au CRM, aucun courriel', [ 'create_task' ] === array_column( $GLOBALS['_crm'], 0 ) && [] === $GLOBALS['_mails'] );
$t = $GLOBALS['_crm'][0][1];
check( 'tâche assignée à Bruno, Mélanie collaboratrice', 86469 === $t['owner_id'] && '87218' === $t['collaborators'] );
check( 'type « Follow up »', 145135 === $t['task_type_id'] );
check( 'titre : sujet et nom', 'Demande de contact — Je veux recruter — Bruno Lalonde' === $t['title'], $t['title'] );
check( 'la tâche recopie le texte de consentement', str_contains( $t['description'], htmlspecialchars( PA_Consentements::DEMANDE_TEXTE, ENT_QUOTES ) ) );
check( 'la tâche porte le courriel de la personne', str_contains( $t['description'], 'b@exemple.ca' ) );
$r = envoyer( 'contact', array_merge( $ct, [ 'consentement_demande' => '' ] ) );
check( 'sans consentement : refusé, rien au CRM', 422 === $r->status && 'consentement_demande' === $r->data['champ'] && [] === $GLOBALS['_crm'] );
$r = envoyer( 'contact', array_merge( $ct, [ 'sujet' => 'Sujet inventé' ] ) );
check( 'sujet hors liste refusé', 422 === $r->status && 'sujet' === ( $r->data['champ'] ?? '' ) );
$r = envoyer( 'contact', $ct + [ 'telephone' => '450 123-45' ] );
check( 'téléphone incomplet : nomme ce qui manque', 'Un numéro canadien compte dix chiffres — il en manque deux.' === $r->data['message'], $r->data['message'] );
$r = envoyer( 'contact', $ct + [ 'telephone' => '1 450 123-4567' ] );
check( 'indicatif 1 accepté', 200 === $r->status );
$r = envoyer( 'contact', array_merge( $ct, [ 'page_id' => 11 ] ) );
check( 'page non publiée refusée', 404 === $r->status );
$r = envoyer( 'contact', array_merge( $ct, [ 'courriel' => 'bruno.exemple.ca' ] ) );
check( 'courriel sans @', 'Il manque le @ dans l\'adresse.' === $r->data['message'] );
$r = envoyer( 'contact', array_merge( $ct, [ 'courriel' => 'bruno@exemple' ] ) );
check( 'courriel sans domaine', str_starts_with( $r->data['message'], 'Il manque le domaine après le @' ) );
$r = envoyer( 'contact', array_merge( $ct, [ 'prenom' => '' ] ) );
check( 'prénom vide : champ désigné', 422 === $r->status && 'prenom' === $r->data['champ'] && 'Ce champ est obligatoire.' === $r->data['message'] );
reset_banc();
$GLOBALS['_crm_panne'] = true;
$r = PA_Demandes::recevoir( new WP_REST_Request( '/permalliance/v1/contact', $ct ) );
check( 'CRM en panne : 503, journalisé, aucun courriel de repli', 503 === $r->status && 1 === count( $GLOBALS['_alerts'] ) && [] === $GLOBALS['_mails'] );

echo "\n4. Employeur\n";
$r = envoyer( 'employeur', $base + [ 'entreprise' => 'Acme', 'poste' => 'Superviseur' ] );
check( 'accepté', 200 === $r->status );
check( 'une tâche au CRM, aucun courriel', [ 'create_task' ] === array_column( $GLOBALS['_crm'], 0 ) && [] === $GLOBALS['_mails'] );
$t = $GLOBALS['_crm'][0][1];
check( 'type « Business Development », assignée à Bruno', 242647 === $t['task_type_id'] && 86469 === $t['owner_id'] );
check( 'titre : entreprise', "Demande d'employeur — Acme" === $t['title'], $t['title'] );
check( 'aucun texte de consentement dans la tâche', ! str_contains( $t['description'], 'consentement' ) );
check( 'crochet pa_demande_employeur déclenché', in_array( 'pa_demande_employeur', $GLOBALS['_actions'], true ) );
$r = envoyer( 'employeur', $base );
check( 'entreprise manquante refusée', 422 === $r->status && 'entreprise' === $r->data['champ'] );

echo "\n5. Dépôt de CV\n";
$cvp = $base + [ 'secteur' => 'Construction', 'consentement_candidature' => '1' ];
$cv  = pdf();
$r   = envoyer( 'depot-cv', $cvp, [ 'cv' => $cv ] );
check( 'accepté avec CV', 200 === $r->status, json_encode( $r->data ) );
check( 'candidat créé, CV téléversé, note — sans poste', [ 'create_candidate', 'upload_resume', 'create_note' ] === array_column( $GLOBALS['_crm'], 0 ) );
check( 'le fichier temporaire était lisible au téléversement', true === ( $GLOBALS['_cv_lu'] ?? false ) );
check( 'puis détruit', ! file_exists( $cv['tmp_name'] ) );
$note = $GLOBALS['_crm'][2][1]['note_content'];
check( 'la note recopie les textes de consentement', str_contains( $note, PA_Consentements::TRAITEMENT_TEXTE ) );
check( 'la note porte le secteur', str_contains( $note, 'Construction' ) );
$r = envoyer( 'depot-cv', $cvp + [ 'linkedin' => 'https://linkedin.com/in/bruno' ] );
check( 'accepté avec LinkedIn seul', 200 === $r->status );
$r = envoyer( 'depot-cv', $cvp );
check( 'ni CV ni LinkedIn : erreur de groupe, aucun champ désigné',
	422 === $r->status && 'cv_linkedin' === ( $r->data['groupe'] ?? '' ) && ! isset( $r->data['champ'] ) );
check( '… avec le message de la décision du 18 sept.', PA_Garde::MESSAGES['cv_ou_linkedin'] === $r->data['message'] );
$r = envoyer( 'depot-cv', array_merge( $cvp, [ 'consentement_candidature' => '' ] ) + [ 'linkedin' => 'https://linkedin.com/in/b' ] );
check( 'sans consentement : refusé', 422 === $r->status && 'consentement_candidature' === $r->data['champ'] );
check( '… et rien n\'est parti au CRM', [] === $GLOBALS['_crm'] );
$r = envoyer( 'depot-cv', array_merge( $cvp, [ 'secteur' => 'Aérospatiale' ] ) + [ 'linkedin' => 'https://linkedin.com/in/b' ] );
check( 'secteur hors liste refusé', 422 === $r->status && 'secteur' === $r->data['champ'] );
$gros = pdf( 13 * 1048576 );
$r = envoyer( 'depot-cv', $cvp, [ 'cv' => $gros ] );
check( 'CV de 13 Mo : nomme la taille', 'Ce fichier fait 13,0 Mo, la limite est de 10 Mo.' === $r->data['message'], $r->data['message'] );
@unlink( $gros['tmp_name'] );
$png = tempnam( sys_get_temp_dir(), 'cv' );
file_put_contents( $png, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ) );
$r = envoyer( 'depot-cv', $cvp, [ 'cv' => [ 'name' => 'cv.png', 'tmp_name' => $png, 'size' => filesize( $png ), 'error' => 0 ] ] );
check( 'PNG refusé, le message nomme le fichier', str_starts_with( $r->data['message'], '« cv.png » est un fichier .png.' ), $r->data['message'] );
$fauxpdf = tempnam( sys_get_temp_dir(), 'cv' );
file_put_contents( $fauxpdf, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ) );
$r = envoyer( 'depot-cv', $cvp, [ 'cv' => [ 'name' => 'cv.pdf', 'tmp_name' => $fauxpdf, 'size' => 70, 'error' => 0 ] ] );
check( 'image renommée .pdf refusée : le type est lu dans le fichier', 422 === $r->status );
@unlink( $png ); @unlink( $fauxpdf );
$cv = pdf();
reset_banc();
$GLOBALS['_crm_panne'] = true;
$r = PA_Demandes::recevoir( new WP_REST_Request( '/permalliance/v1/depot-cv', $cvp, [ 'cv' => $cv ] ) );
check( 'CRM en panne : 503, et on le dit', 503 === $r->status && PA_Garde::MESSAGES['indisponible'] === $r->data['message'] );
check( '… le fichier est quand même détruit', ! file_exists( $cv['tmp_name'] ) );
check( '… la panne est journalisée', 1 === count( $GLOBALS['_alerts'] ) );
check( '… rien n\'est conservé sur le site', ! is_dir( WP_CONTENT_DIR . '/pa-file-attente' ) );
$r = envoyer( 'depot-cv', $cvp + [ 'linkedin' => 'https://linkedin.com/in/b', 'consentement_version' => '2026-08-28' ] );
check( 'version affichée périmée : transmis, mais signalé', 200 === $r->status && 1 === count( $GLOBALS['_alerts'] ) );

echo "\n6. Garde-fous communs\n";
reset_banc();
for ( $i = 0; $i < 5; $i++ ) { PA_Garde::debit_compter( '1.2.3.4' ); }
check( 'débit : cinq envois par heure, pas six', ! PA_Garde::debit_ok( '1.2.3.4' ) && PA_Garde::debit_ok( '5.6.7.8' ) );
check( '10 Mo exactement acceptés', 10 * 1048576 === PA_Garde::CV_MAX_OCTETS );
check( 'mo() : virgule décimale', '12,4' === PA_Garde::mo( 13002342 ) );
foreach ( PA_Garde::MESSAGES as $cle => $m ) {
	check( "message « $cle » : apostrophes non échappées à l'affichage", ! str_contains( $m, '\\' ) );
}

printf( "\n%s  %d réussis, %d échoués\n\n", $fail ? '⚠' : '✓', $pass, $fail );
exit( $fail ? 1 : 0 );
