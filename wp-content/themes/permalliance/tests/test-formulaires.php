<?php
/**
 * Banc des formulaires — sans WordPress.
 *
 *   php tests/test-formulaires.php
 *
 * Charge les classes de l'extension (contrat, messages, consentements) et le
 * rendu du thème, puis vérifie :
 *  1. chaque formulaire rend exactement les champs que sa route lit, et
 *     l'obligation (required) suit le contrat ;
 *  2. aucun réglage ne voyage dans le navigateur : la liste rendue vient de
 *     la page, aucun champ masqué hors contrat ;
 *  3. les consentements sont ceux de l'extension, mot pour mot, jamais
 *     pré-cochés, et aucun texte de consentement n'est recopié dans le thème ;
 *  4. le navigateur dit les mêmes phrases que le serveur : toute clé de
 *     message employée par le script existe dans PA_Garde::MESSAGES, et
 *     aucune phrase de refus n'est écrite dans le script ;
 *  5. la limite du CV et les types acceptés viennent de l'extension.
 */
declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );

$THEME  = dirname( __DIR__ );
$PLUGIN = dirname( $THEME, 2 ) . '/plugins/permalliance-crm';

// ------------------------------------------------------------ bouchons WordPress
$GLOBALS['_filtres'] = [];
$GLOBALS['_secret']  = '';
$GLOBALS['_scripts'] = [];
class WP_REST_Response { public function __construct( public array $data, public int $status ) {} }
class WP_Term { public function __construct( public string $name ) {} }
function add_action( ...$a ) {}
function add_filter( string $h, callable $f, ...$a ) { $GLOBALS['_filtres'][ $h ] = $f; }
function apply_filters( string $h, $v, ...$a ) { return isset( $GLOBALS['_filtres'][ $h ] ) ? $GLOBALS['_filtres'][ $h ]( $v, ...$a ) : $v; }
function esc_attr( string $s ): string { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html( string $s ): string { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( string $s ): string { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( string $s, string $d = '' ): string { return esc_html( $s ); }
function __( string $s, string $d = '' ): string { return $s; }
function rest_url( string $p ): string { return 'https://permalliance.test/wp-json/' . $p; }
function get_privacy_policy_url(): string { return 'https://permalliance.test/confidentialite/'; }
function current_user_can( string $c ): bool { return false; }
function pa_svg( string $n ): string { return '<svg class="pa-' . $n . '"></svg>'; }
function pa_secret( string $n ): string { return 'PA_TURNSTILE_SITEKEY' === $n ? $GLOBALS['_secret'] : ''; }
function get_field( string $k, int $id ) { return $GLOBALS['_pages'][ $id ] ?? []; }
function get_term( int $id, string $tax ) { return [ 7 => new WP_Term( 'Mécanique' ), 8 => new WP_Term( 'Logistique' ) ][ $id ] ?? null; }
function wp_get_theme() { return new class { public function get( $k ) { return '1.0'; } }; }
function get_theme_file_uri( string $f ): string { return '/' . $f; }
function wp_enqueue_script( string $h, ...$a ) { $GLOBALS['_scripts'][] = $h; }
function wp_add_inline_script( ...$a ) {}
function wp_json_encode( $v, int $o = 0 ) { return json_encode( $v, $o ); }

foreach ( [ 'class-pa-consentements', 'class-pa-garde', 'class-pa-application', 'class-pa-demandes' ] as $c ) {
	require $PLUGIN . "/includes/{$c}.php";
}
require $THEME . '/inc/reglages-formulaires.php';
require $THEME . '/inc/formulaires.php';

// Pages factices : la section relue côté serveur.
$GLOBALS['_pages'] = [
	10 => [ [ 'acf_fc_layout' => 'formulaire_contact', 'sujets' => [ [ 'libelle' => 'Je cherche un emploi' ], [ 'libelle' => 'Je veux recruter' ] ] ] ],
	11 => [ [ 'acf_fc_layout' => 'formulaire_depot_cv', 'secteurs' => [ 7, 8 ] ] ],
	12 => [ [ 'acf_fc_layout' => 'formulaire_employeur' ] ],
];
$PAGES = [ 'contact' => 10, 'depot-cv' => 11, 'employeur' => 12 ];

$ok = $ko = 0;
function check( string $label, bool $cond, string $detail = '' ): void {
	global $ok, $ko;
	if ( $cond ) {
		$ok++;
		echo "  ✓ {$label}\n";
	} else {
		$ko++;
		echo "  ✗ {$label}" . ( $detail ? "\n      → {$detail}" : '' ) . "\n";
	}
}

function dom( string $html ): DOMXPath {
	$d = new DOMDocument();
	libxml_use_internal_errors( true );
	$d->loadHTML( '<?xml encoding="UTF-8"><body>' . $html . '</body>' );
	libxml_clear_errors();
	return new DOMXPath( $d );
}

function rendre( string $type ): string {
	global $PAGES;
	$masques = 'candidature' === $type ? [ 'poste_id' => 20 ] : [ 'page_id' => $PAGES[ $type ] ];
	return PA_Formulaires::rendu( $type, $masques );
}

// ------------------------------------------------------------------ 1. contrat
echo "\n1. Chaque formulaire rend exactement ce que sa route lit\n";
foreach ( [ '' => 'sans clé Turnstile (préproduction)', 'cle-de-site' => 'avec clé Turnstile' ] as $secret => $cas ) {
	$GLOBALS['_secret'] = $secret;
	foreach ( array_keys( PA_Formulaires::FORMULAIRES ) as $type ) {
		$x       = dom( rendre( $type ) );
		$contrat = PA_Formulaires::contrat( $type );
		$rendus  = [];
		foreach ( $x->query( '//form//*[@name]' ) as $n ) {
			$rendus[] = $n->getAttribute( 'name' );
		}
		if ( $x->query( '//*[@data-response-field-name]' )->length ) {
			$rendus[] = $x->query( '//*[@data-response-field-name]' )->item( 0 )->getAttribute( 'data-response-field-name' );
		}
		$attendus = array_keys( $contrat );
		if ( '' === $secret ) {
			$attendus = array_values( array_diff( $attendus, [ 'turnstile' ] ) );
		}
		sort( $rendus );
		sort( $attendus );
		$plus  = array_diff( $rendus, $attendus );
		$moins = array_diff( $attendus, $rendus );
		check( "{$type} ({$cas}) : champs rendus = champs lus", ! $plus && ! $moins, 'en trop : ' . implode( ', ', $plus ) . ' ; manquants : ' . implode( ', ', $moins ) );

		if ( '' === $secret ) {
			$ecarts = [];
			foreach ( $contrat as $nom => $def ) {
				$n = $x->query( "//form//*[@name='{$nom}']" )->item( 0 );
				if ( ! $n || in_array( $def['type'], [ 'masque', 'turnstile' ], true ) ) {
					continue;
				}
				if ( $n->hasAttribute( 'required' ) !== (bool) $def['requis'] ) {
					$ecarts[] = $nom;
				}
			}
			check( "{$type} : « required » suit l'obligation du contrat", ! $ecarts, implode( ', ', $ecarts ) );
			$etoiles = $x->query( "//*[contains(@class,'pa-champ__requis')]" )->length;
			$requis  = $x->query( "//form//*[contains(@class,'pa-champ__saisie') and @required]" )->length;
			check( "{$type} : une étoile par champ obligatoire ({$requis})", $etoiles === $requis, "{$etoiles} étoiles" );
		}
	}
}
$GLOBALS['_secret'] = '';

$sans = [];
foreach ( PA_Formulaires::FORMULAIRES as $type => $f ) {
	foreach ( array_merge( ...$f['rangees'] ) as $nom ) {
		if ( ! isset( PA_Formulaires::contrat( $type )[ $nom ] ) ) {
			$sans[] = "{$type}.{$nom}";
		}
	}
}
check( 'aucune rangée ne déclare un champ hors contrat', ! $sans, implode( ', ', $sans ) );

foreach ( array_keys( PA_Formulaires::FORMULAIRES ) as $type ) {
	$x = dom( rendre( $type ) );
	$f = $x->query( '//form' )->item( 0 );
	check( "{$type} : novalidate, multipart, route de l'extension", $f->hasAttribute( 'novalidate' ) && 'multipart/form-data' === $f->getAttribute( 'enctype' ) && str_ends_with( $f->getAttribute( 'action' ), 'permalliance/v1/' . $type ) );
	$ids = [];
	foreach ( $x->query( '//*[@id]' ) as $n ) {
		$ids[] = $n->getAttribute( 'id' );
	}
	check( "{$type} : identifiants uniques", count( $ids ) === count( array_unique( $ids ) ) );
	$orphelins = [];
	foreach ( $x->query( '//label[@for]' ) as $l ) {
		if ( ! in_array( $l->getAttribute( 'for' ), $ids, true ) ) {
			$orphelins[] = $l->getAttribute( 'for' );
		}
	}
	foreach ( $x->query( "//form//*[contains(@class,'pa-champ__saisie')]" ) as $s ) {
		if ( ! $x->query( "//label[@for='" . $s->getAttribute( 'id' ) . "']" )->length ) {
			$orphelins[] = $s->getAttribute( 'name' ) . ' sans libellé';
		}
	}
	check( "{$type} : chaque libellé vise un champ, chaque champ a son libellé", ! $orphelins, implode( ', ', $orphelins ) );
}

// ------------------------------------------------------------------ 2. réglages
echo "\n2. Aucun réglage ne voyage dans le navigateur\n";
foreach ( array_keys( PA_Formulaires::FORMULAIRES ) as $type ) {
	$x       = dom( rendre( $type ) );
	$masques = [];
	foreach ( $x->query( "//input[@type='hidden']" ) as $n ) {
		$masques[] = $n->getAttribute( 'name' );
	}
	$permis = array_keys( array_filter( PA_Formulaires::contrat( $type ), static fn( $d ) => 'masque' === $d['type'] ) );
	check( "{$type} : champs masqués = masques du contrat", ! array_diff( $masques, $permis ), implode( ', ', array_diff( $masques, $permis ) ) );
	$v = $x->query( "//input[@name='consentement_version']" )->item( 0 );
	if ( $v ) {
		check( "{$type} : version de consentement en vigueur", PA_Consentements::VERSION === $v->getAttribute( 'value' ) );
	}
}
foreach ( [ 'contact' => [ 'sujet', 'sujets' ], 'depot-cv' => [ 'secteur', 'secteurs' ] ] as $type => [ $champ, $cle ] ) {
	$x       = dom( rendre( $type ) );
	$options = [];
	foreach ( $x->query( "//select[@name='{$champ}']/option[@value!='']" ) as $o ) {
		$options[] = $o->getAttribute( 'value' );
	}
	$serveur = PA_Demandes::reglages( $type, $PAGES[ $type ] )[ $cle ] ?? [];
	check( "{$type} : les options de « {$champ} » sont celles que la route revalide", $options === $serveur && $serveur, implode( ' | ', $options ) );
}

// ------------------------------------------------------------------ 3. consentements
echo "\n3. Consentements : ceux de l'extension, mot pour mot\n";
foreach ( [ 'candidature' => PA_Consentements::cases(), 'depot-cv' => PA_Consentements::cases(), 'contact' => [ PA_Consentements::case_demande() ], 'employeur' => [] ] as $type => $cases ) {
	$x       = dom( rendre( $type ) );
	$rendues = $x->query( "//input[@type='checkbox']" );
	check( "{$type} : " . count( $cases ) . ' case(s)', $rendues->length === count( $cases ) );
	foreach ( array_values( $cases ) as $i => $c ) {
		$n = $rendues->item( $i );
		if ( ! $n ) {
			continue;
		}
		$id    = $n->getAttribute( 'id' );
		$lib   = trim( $x->query( "//label[@for='{$id}']" )->item( 0 )->textContent );
		$texte = trim( $x->query( "//*[@id='{$id}-texte']" )->item( 0 )->textContent );
		check( "{$type} · {$c['nom']} : libellé et texte intégral identiques", $lib === $c['libelle'] && $texte === $c['texte'] );
		check( "{$type} · {$c['nom']} : jamais pré-cochée", ! $n->hasAttribute( 'checked' ) );
	}
}
$corpus  = [ PA_Consentements::TRAITEMENT_TEXTE, PA_Consentements::BASSIN_TEXTE, PA_Consentements::DEMANDE_TEXTE, PA_Consentements::TRAITEMENT_LIBELLE, PA_Consentements::BASSIN_LIBELLE, PA_Consentements::DEMANDE_LIBELLE ];
$copies  = [];
$fichiers = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $THEME, FilesystemIterator::SKIP_DOTS ) );
foreach ( $fichiers as $f ) {
	if ( ! preg_match( '~\.(php|js|css|html|json)$~', $f->getFilename() ) || str_contains( $f->getPathname(), '/tests/' ) ) {
		continue;
	}
	$contenu = (string) file_get_contents( $f->getPathname() );
	foreach ( $corpus as $t ) {
		if ( str_contains( $contenu, mb_substr( trim( $t ), 0, 40 ) ) ) {
			$copies[] = basename( $f->getPathname() );
		}
	}
}
check( 'aucun texte de consentement recopié dans le thème', ! $copies, implode( ', ', array_unique( $copies ) ) );

// ------------------------------------------------------------------ 4. messages
echo "\n4. Le navigateur dit les mêmes phrases que le serveur\n";
$js = (string) file_get_contents( $THEME . '/assets/js/formulaires.js' );
preg_match_all( "~message\(\s*'([a-z_]+)'~", $js, $m );
$cles = array_unique( $m[1] );
foreach ( [ 'candidature', 'depot-cv', 'contact' ] as $type ) {
	foreach ( dom( rendre( $type ) )->query( '//*[@data-pa-message]' ) as $n ) {
		$cles[] = $n->getAttribute( 'data-pa-message' );
	}
}
$cles     = array_unique( $cles );
$inconnues = array_diff( $cles, array_keys( PA_Garde::MESSAGES ) );
check( 'chaque clé de message employée existe dans PA_Garde::MESSAGES (' . count( $cles ) . ')', ! $inconnues, implode( ', ', $inconnues ) );
foreach ( [ 'requis', 'courriel_arobase', 'courriel_domaine', 'telephone', 'telephone_trop', 'consentement', 'consentement_demande', 'cv_taille', 'cv_format', 'indisponible' ] as $cle ) {
	check( "le script emploie « {$cle} »", in_array( $cle, $cles, true ) );
}
$recopiees = [];
foreach ( PA_Garde::MESSAGES as $cle => $phrase ) {
	$debut = mb_substr( preg_replace( '~%s.*$~u', '', $phrase ), 0, 24 );
	if ( mb_strlen( $debut ) > 10 && str_contains( $js, $debut ) ) {
		$recopiees[] = $cle;
	}
}
check( 'aucune phrase de refus écrite dans le script', ! $recopiees, implode( ', ', $recopiees ) );
$x = dom( rendre( 'candidature' ) );
check( "l'aide du groupe CV-ou-LinkedIn est la phrase du serveur", trim( $x->query( '//*[@data-pa-groupe-message]' )->item( 0 )->textContent ) === PA_Garde::message( 'cv_ou_linkedin' ) );
$lies = $x->query( "//*[@aria-describedby and contains(@aria-describedby,'cv_linkedin')]" );
check( 'le profil LinkedIn et le CV renvoient tous deux à l\'aide du groupe', 2 === $lies->length );

// ------------------------------------------------------------------ 5. CV
echo "\n5. Limite et types du CV : ceux de l'extension\n";
$zone = $x->query( "//*[contains(@class,'pa-depot__aide')]" )->item( 0 )->textContent;
check( 'la zone annonce la limite de PA_Garde (' . ( PA_Garde::CV_MAX_OCTETS / 1048576 ) . ' Mo)', str_contains( $zone, ( PA_Garde::CV_MAX_OCTETS / 1048576 ) . ' Mo' ), $zone );
$accept = $x->query( "//input[@type='file']" )->item( 0 )->getAttribute( 'accept' );
check( 'accept couvre les trois types de PA_Garde::CV_MIME', ! array_diff( PA_Garde::CV_MIME, explode( ',', $accept ) ) );
check( 'le script lit la limite dans la configuration, pas en dur', str_contains( $js, 'cfg.cvMax' ) && ! preg_match( '~10\s*\*\s*1024|10485760~', $js ) );

// ------------------------------------------------------------------ 6. rendu
echo "\n6. Rendu\n";
$src = (string) file_get_contents( $THEME . '/inc/formulaires.php' );
preg_match_all( '~sprintf\(\s*\'[^\']*%[0-9$]*s[^\']*\',(.*?)\);~s', $src, $m );
$nus = 0;
foreach ( $m[1] as $args ) {
	foreach ( array_map( 'trim', explode( ',', $args ) ) as $a ) {
		// Variables composées plus haut de morceaux déjà échappés, ou ternaire entre deux littéraux.
		if ( preg_match( '~^\$(?!attrs|indice|groupe|etoile|mode|saisie|libelle|erreur|o\b|classe|h\b)~', $a ) && ! preg_match( "~^\\$\w+ \? '[^']*' : ''$~", $a ) ) {
			$nus++;
		}
	}
}
check( 'les valeurs passent par esc_*() avant sprintf()', 0 === $nus, "{$nus} argument(s) brut(s)" );
foreach ( array_keys( PA_Formulaires::FORMULAIRES ) as $type ) {
	$x = dom( rendre( $type ) );
	check( "{$type} : résumé en tête (role=alert), bandeau d'échec, confirmation hors du formulaire",
		'pa-resume' === $x->query( '//form/*[1]' )->item( 0 )?->getAttribute( 'class' )
		&& 'alert' === $x->query( '//*[@data-pa-resume]' )->item( 0 )->getAttribute( 'role' )
		&& 1 === $x->query( '//form//*[@data-pa-bandeau]' )->length
		&& 1 === $x->query( '//*[@data-pa-confirmation][not(ancestor::form)]' )->length );
	$b = $x->query( '//*[@data-pa-envoyer]' )->item( 0 );
	check( "{$type} : bouton d'envoi jamais désactivé", 'submit' === $b->getAttribute( 'type' ) && ! $b->hasAttribute( 'disabled' ) );
	check( "{$type} : lien vers la politique de confidentialité près du bouton", 1 === $x->query( "//*[contains(@class,'pa-formulaire__actions')]/a[contains(@href,'confidentialite')]" )->length );
}
$GLOBALS['_secret'] = 'cle';
$x = dom( rendre( 'depot-cv' ) );
check( 'Turnstile sombre sur le panneau vert, réponse envoyée sous « turnstile »', 'dark' === $x->query( '//*[@data-sitekey]' )->item( 0 )->getAttribute( 'data-theme' ) );

echo "\n" . ( $ko ? '✗' : '✓' ) . "  {$ok} réussis, {$ko} échoués\n";
exit( $ko ? 1 : 0 );
