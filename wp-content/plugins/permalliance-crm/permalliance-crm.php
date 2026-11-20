<?php
/**
 * Plugin Name:       Permalliance — Passerelle Recruit CRM
 * Description:       Synchronise les postes de Recruit CRM vers le site, émet le balisage JobPosting, et transmet les candidatures au CRM sans rien conserver localement.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Permalliance
 * Text Domain:       permalliance
 *
 * ---------------------------------------------------------------------------
 * PRINCIPE DIRECTEUR — à lire avant de modifier quoi que ce soit
 * ---------------------------------------------------------------------------
 * Ce site ne détient rien. Aucun CV, aucun dossier candidat, aucune copie des
 * renseignements personnels ne persiste ici. La candidature est un passe-plat
 * vers Recruit CRM ; le fichier transite par un répertoire temporaire et est
 * détruit. C'est cette décision qui rend la conformité Loi 25 tenable et qui
 * justifie une sécurité proportionnée ailleurs.
 *
 * Corollaire : n'ajoutez jamais de stockage de candidature « pour déboguer ».
 *
 * ---------------------------------------------------------------------------
 * CONFIGURATION REQUISE (wp-config.php, JAMAIS en base de données)
 * ---------------------------------------------------------------------------
 *   define( 'PA_CRM_TOKEN', '...' );        // jeton API dédié au site
 *   define( 'PA_TURNSTILE_SECRET', '...' ); // clé secrète Cloudflare Turnstile
 *   define( 'PA_TURNSTILE_SITEKEY', '...' );
 *   define( 'PA_SLACK_WEBHOOK', '...' );    // webhook #nouvelles-candidatures
 *
 * Sur Kinsta, ces valeurs peuvent aussi venir de variables d'environnement.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

define( 'PA_VERSION', '1.1.0' );
define( 'PA_PATH', plugin_dir_path( __FILE__ ) );
define( 'PA_URL', plugin_dir_url( __FILE__ ) );

/**
 * Lit un secret depuis une constante puis, à défaut, l'environnement.
 * Ne lit JAMAIS la base de données : un secret en base finit dans une
 * sauvegarde, et une sauvegarde finit par circuler.
 */
function pa_secret( string $name ): string {
	if ( defined( $name ) ) {
		$value = constant( $name );
		if ( is_string( $value ) && '' !== $value ) {
			return $value;
		}
	}
	$env = getenv( $name );
	return is_string( $env ) ? $env : '';
}

require_once PA_PATH . 'includes/class-pa-log.php';
require_once PA_PATH . 'includes/class-pa-crm-client.php';
require_once PA_PATH . 'includes/class-pa-poste.php';
require_once PA_PATH . 'includes/class-pa-mapper.php';
require_once PA_PATH . 'includes/class-pa-sync.php';
require_once PA_PATH . 'includes/class-pa-schema.php';
require_once PA_PATH . 'includes/class-pa-consentements.php';
require_once PA_PATH . 'includes/class-pa-garde.php';
require_once PA_PATH . 'includes/class-pa-application.php';
require_once PA_PATH . 'includes/class-pa-demandes.php';
require_once PA_PATH . 'includes/class-pa-admin.php';

add_action( 'plugins_loaded', static function (): void {
	PA_Poste::boot();
	PA_Sync::boot();
	PA_Schema::boot();
	PA_Application::boot();
	PA_Demandes::boot();
	PA_Admin::boot();
} );

register_activation_hook( __FILE__, static function (): void {
	PA_Poste::register(); // pour que les règles de réécriture existent avant le flush
	flush_rewrite_rules();
	PA_Log::install_table();
	PA_Sync::schedule();
} );

register_deactivation_hook( __FILE__, static function (): void {
	PA_Sync::unschedule();
	flush_rewrite_rules();
} );
