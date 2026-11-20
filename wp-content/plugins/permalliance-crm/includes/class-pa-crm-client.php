<?php
/**
 * Client HTTP Recruit CRM.
 *
 * Un seul endroit connaît l'URL de base, le jeton et la forme des endpoints.
 * Le jeton ne quitte jamais le serveur : aucune valeur de cette classe ne doit
 * être exposée à une route REST publique ni imprimée dans une page.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_CRM_Client {

	private const BASE = 'https://api.recruitcrm.io/v1/';

	/** Recruit CRM ne publie pas de limite chiffrée : on s'auto-limite. */
	private const MIN_INTERVAL_US = 350_000; // ~3 req/s
	private const TIMEOUT         = 25;
	private const MAX_RETRIES     = 3;

	private static ?float $last_call = null;

	private string $token;

	public function __construct( ?string $token = null ) {
		$this->token = $token ?? pa_secret( 'PA_CRM_TOKEN' );
	}

	public function is_configured(): bool {
		return '' !== $this->token;
	}

	// -----------------------------------------------------------------
	// Lecture
	// -----------------------------------------------------------------

	/**
	 * Une page de postes. Recruit CRM pagine par `page`.
	 *
	 * @return array{data: array<int, array<string, mixed>>, has_more: bool}
	 */
	public function get_jobs_page( int $page = 1 ): array {
		$body = $this->request( 'GET', 'jobs', [ 'page' => $page ] );

		// L'API renvoie soit {data: [...], current_page, last_page}, soit une
		// liste nue selon les versions. On absorbe les deux.
		$rows = $body['data'] ?? ( is_array( $body ) && isset( $body[0] ) ? $body : [] );

		$current = (int) ( $body['current_page'] ?? $page );
		$last    = (int) ( $body['last_page'] ?? $current );

		return [
			'data'     => is_array( $rows ) ? $rows : [],
			'has_more' => $current < $last,
		];
	}

	/** Toutes les pages de postes, avec un garde-fou dur. */
	public function get_all_jobs( int $max_pages = 40 ): array {
		$all  = [];
		$page = 1;
		do {
			$chunk = $this->get_jobs_page( $page );
			$all   = array_merge( $all, $chunk['data'] );
			$page++;
		} while ( $chunk['has_more'] && $page <= $max_pages );

		return $all;
	}

	public function get_job( string $slug ): array {
		return $this->request( 'GET', 'jobs/' . rawurlencode( $slug ) );
	}

	// -----------------------------------------------------------------
	// Écriture — candidatures
	// -----------------------------------------------------------------

	/** @param array<string, mixed> $fields */
	public function create_candidate( array $fields ): array {
		return $this->request( 'POST', 'candidates', [], $fields );
	}

	/**
	 * Téléverse le CV. Le fichier vient d'un répertoire temporaire et doit
	 * être supprimé par l'appelant, succès ou échec.
	 */
	public function upload_resume( string $candidate_slug, string $tmp_path, string $filename ): array {
		if ( ! is_readable( $tmp_path ) ) {
			throw new RuntimeException( 'Fichier temporaire illisible.' );
		}

		$boundary = wp_generate_password( 24, false );
		$payload  = $this->multipart_body( $boundary, 'resume', $tmp_path, $filename );

		return $this->request(
			'POST',
			'candidates/' . rawurlencode( $candidate_slug ) . '/resume',
			[],
			null,
			[
				'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
			],
			$payload
		);
	}

	public function assign_candidate_to_job( string $candidate_slug, string $job_slug ): array {
		return $this->request(
			'POST',
			'candidates/' . rawurlencode( $candidate_slug ) . '/assign/' . rawurlencode( $job_slug )
		);
	}

	/** @param array<string, mixed> $note */
	public function create_note( array $note ): array {
		return $this->request( 'POST', 'notes', [], $note );
	}

	/**
	 * Crée une tâche. Noms de champs repris de la description de l'outil
	 * Recruit CRM de Claude (title, description, reminder, start_date,
	 * owner_id, task_type_id, collaborators) — NON vérifiés contre
	 * docs.recruitcrm.io, comme les autres écritures (README, point 1).
	 *
	 * @param array<string, mixed> $tache
	 */
	public function create_task( array $tache ): array {
		return $this->request( 'POST', 'tasks', [], array_filter( $tache, static fn( $v ) => null !== $v ) );
	}

	// -----------------------------------------------------------------
	// Transport
	// -----------------------------------------------------------------

	/**
	 * @param array<string, scalar>      $query
	 * @param array<string, mixed>|null  $json
	 * @param array<string, string>      $headers
	 *
	 * @throws RuntimeException sur échec définitif.
	 */
	private function request(
		string $method,
		string $path,
		array $query = [],
		?array $json = null,
		array $headers = [],
		?string $raw_body = null
	): array {
		if ( ! $this->is_configured() ) {
			throw new RuntimeException( 'PA_CRM_TOKEN absent : la passerelle est désactivée.' );
		}

		$url = self::BASE . ltrim( $path, '/' );
		if ( $query ) {
			$url = add_query_arg( $query, $url );
		}

		$args = [
			'method'  => $method,
			'timeout' => self::TIMEOUT,
			'headers' => array_merge(
				[
					'Authorization' => 'Bearer ' . $this->token,
					'Accept'        => 'application/json',
				],
				$headers
			),
		];

		if ( null !== $raw_body ) {
			$args['body'] = $raw_body;
		} elseif ( null !== $json ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $json );
		}

		$attempt = 0;
		$last    = '';

		while ( $attempt < self::MAX_RETRIES ) {
			$attempt++;
			$this->throttle();

			$response = wp_remote_request( $url, $args );

			if ( is_wp_error( $response ) ) {
				$last = $response->get_error_message();
				$this->backoff( $attempt );
				continue;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = (string) wp_remote_retrieve_body( $response );

			if ( 429 === $code || $code >= 500 ) {
				$last = "HTTP {$code}";
				$this->backoff( $attempt, (int) wp_remote_retrieve_header( $response, 'retry-after' ) );
				continue;
			}

			if ( $code < 200 || $code >= 300 ) {
				// 4xx : inutile de réessayer, la requête est fautive.
				throw new RuntimeException(
					sprintf( 'Recruit CRM a répondu %d sur %s %s : %s', $code, $method, $path, substr( $body, 0, 400 ) )
				);
			}

			$decoded = json_decode( $body, true );
			return is_array( $decoded ) ? $decoded : [];
		}

		throw new RuntimeException(
			sprintf( 'Recruit CRM injoignable après %d tentatives sur %s %s (%s).', self::MAX_RETRIES, $method, $path, $last )
		);
	}

	private function throttle(): void {
		if ( null !== self::$last_call ) {
			$elapsed = ( microtime( true ) - self::$last_call ) * 1_000_000;
			if ( $elapsed < self::MIN_INTERVAL_US ) {
				usleep( (int) ( self::MIN_INTERVAL_US - $elapsed ) );
			}
		}
		self::$last_call = microtime( true );
	}

	private function backoff( int $attempt, int $retry_after = 0 ): void {
		$seconds = $retry_after > 0 ? min( $retry_after, 10 ) : min( 2 ** $attempt, 8 );
		sleep( $seconds );
	}

	private function multipart_body( string $boundary, string $field, string $path, string $filename ): string {
		$eol  = "\r\n";
		$body = '--' . $boundary . $eol;
		$body .= sprintf(
			'Content-Disposition: form-data; name="%s"; filename="%s"',
			$field,
			// Le nom de fichier vient du navigateur : on le nettoie avant de
			// le recoller dans un en-tête.
			str_replace( [ '"', "\r", "\n" ], '', $filename )
		) . $eol;
		$body .= 'Content-Type: ' . ( mime_content_type( $path ) ?: 'application/octet-stream' ) . $eol . $eol;
		$body .= (string) file_get_contents( $path ) . $eol;
		$body .= '--' . $boundary . '--' . $eol;

		return $body;
	}
}
