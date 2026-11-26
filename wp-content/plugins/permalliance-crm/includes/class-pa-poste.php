<?php
/**
 * Type de contenu « poste » et ses taxonomies.
 *
 * Les postes vivent sous /postes-disponibles/ : la fiche renforce sa page
 * parente au lieu de la concurrencer, et l'URL remplace l'identifiant opaque
 * de 22 caractères que produisait Wix.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Poste {

	public const CPT      = 'poste';
	public const TAX_CAT  = 'poste_categorie';
	public const TAX_VILLE= 'poste_ville';
	public const TAX_MODE = 'poste_mode';

	public const SLUG_BASE = 'postes-disponibles';

	/** Métadonnées. Le préfixe « _ » les garde hors de l'éditeur. */
	public const M_CRM_SLUG = '_pa_crm_slug';
	public const M_SALAIRE  = '_pa_salaire';
	public const M_EXP_MIN  = '_pa_exp_min';
	public const M_POSTES   = '_pa_postes';
	public const M_VALID    = '_pa_valid_through';
	public const M_POSTED   = '_pa_date_posted';
	public const M_COMBLE   = '_pa_comble';       // 1 = poste comblé
	public const M_COMBLE_LE= '_pa_comble_le';    // horodatage du retrait
	public const M_SYNC_LE  = '_pa_sync_le';

	public static function boot(): void {
		add_action( 'init', [ self::class, 'register' ] );
		add_filter( 'post_type_link', [ self::class, 'permalink' ], 10, 2 );
	}

	public static function register(): void {
		register_post_type(
			self::CPT,
			[
				'labels'              => [
					'name'          => 'Postes',
					'singular_name' => 'Poste',
					'menu_name'     => 'Postes',
					'all_items'     => 'Tous les postes',
					'search_items'  => 'Rechercher un poste',
					'not_found'     => 'Aucun poste',
				],
				'public'              => true,
				'has_archive'         => self::SLUG_BASE,
				'rewrite'             => [ 'slug' => self::SLUG_BASE, 'with_front' => false ],
				'menu_icon'           => 'dashicons-portfolio',
				'menu_position'       => 21,
				'supports'            => [ 'title', 'editor', 'excerpt', 'custom-fields' ],
				'show_in_rest'        => true,
				'exclude_from_search' => false,
				// Les postes viennent du CRM : on ne les crée pas à la main.
				'capabilities'        => [ 'create_posts' => 'do_not_allow' ],
				'map_meta_cap'        => true,
			]
		);

		self::register_tax( self::TAX_CAT, 'Catégories', 'categorie', true );
		self::register_tax( self::TAX_VILLE, 'Villes', 'ville', true );
		self::register_tax( self::TAX_MODE, 'Modes de travail', 'mode', false );

		foreach ( self::meta_schema() as $key => $type ) {
			register_post_meta(
				self::CPT,
				$key,
				[
					'type'          => $type,
					'single'        => true,
					'show_in_rest'  => self::M_SALAIRE !== $key,
					'auth_callback' => static fn() => current_user_can( 'edit_posts' ),
				]
			);
		}
	}

	/** @return array<string, string> */
	private static function meta_schema(): array {
		return [
			self::M_CRM_SLUG  => 'string',
			self::M_EXP_MIN   => 'integer',
			self::M_POSTES    => 'integer',
			self::M_VALID     => 'integer',
			self::M_POSTED    => 'integer',
			self::M_COMBLE    => 'boolean',
			self::M_COMBLE_LE => 'integer',
			self::M_SYNC_LE   => 'integer',
		];
	}

	private static function register_tax( string $tax, string $label, string $slug, bool $hierarchical ): void {
		register_taxonomy(
			$tax,
			self::CPT,
			[
				'labels'            => [ 'name' => $label, 'singular_name' => rtrim( $label, 's' ) ],
				'public'            => true,
				'hierarchical'      => $hierarchical,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => [ 'slug' => self::SLUG_BASE . '/' . $slug, 'with_front' => false ],
			]
		);
	}

	/**
	 * /postes-disponibles/{titre}-{ville}/
	 * Le slug est posé à la création par PA_Sync ; ce filtre ne fait que
	 * garantir la base d'URL même si la réécriture est régénérée.
	 */
	public static function permalink( string $link, WP_Post $post ): string {
		return $link;
	}

	/** Construit un slug lisible et stable à partir du titre et de la ville. */
	public static function build_slug( string $titre, string $ville ): string {
		$base = sanitize_title( $titre );
		if ( '' !== $ville ) {
			$base .= '-' . sanitize_title( $ville );
		}
		return $base;
	}

	/** Retrouve un poste par son identifiant CRM. Jamais par le titre. */
	public static function find_by_crm_slug( string $crm_slug ): ?WP_Post {
		if ( '' === $crm_slug ) {
			return null;
		}

		$found = get_posts(
			[
				'post_type'        => self::CPT,
				'post_status'      => [ 'publish', 'draft', 'pending', 'private' ],
				'numberposts'      => 1,
				'meta_key'         => self::M_CRM_SLUG,
				'meta_value'       => $crm_slug,
				'suppress_filters' => false,
				'no_found_rows'    => true,
			]
		);

		return $found ? $found[0] : null;
	}

	public static function is_comble( int $post_id ): bool {
		return (bool) get_post_meta( $post_id, self::M_COMBLE, true );
	}

	/** @return array{min:int,max:int,devise:string,unite:string}|null */
	public static function salaire( int $post_id ): ?array {
		$raw = get_post_meta( $post_id, self::M_SALAIRE, true );
		return is_array( $raw ) && isset( $raw['min'] ) ? $raw : null;
	}

	/** Fourchette lisible : « 50 000 $ à 70 000 $ par année ». */
	public static function salaire_lisible( int $post_id ): string {
		$s = self::salaire( $post_id );
		if ( ! $s ) {
			return '';
		}

		// Format québécois quelle que soit la langue du site : espaces insécables
		// entre les milliers et devant le symbole (« 50 000 $ »).
		$fmt   = static fn( int $n ) => number_format( $n, 0, ',', "\u{00A0}" ) . "\u{00A0}$";
		$unite = match ( $s['unite'] ) {
			'HOUR'  => "de l'heure",
			'DAY'   => 'par jour',
			'WEEK'  => 'par semaine',
			'MONTH' => 'par mois',
			default => 'par année',
		};

		return $s['min'] === $s['max']
			? sprintf( '%s %s', $fmt( $s['min'] ), $unite )
			: sprintf( '%s à %s %s', $fmt( $s['min'] ), $fmt( $s['max'] ), $unite );
	}
}
