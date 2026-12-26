<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Infrastructure;

defined( 'ABSPATH' ) || exit;

/**
 * Changes how another plugin answers, for one REST request only.
 *
 * Each guard lasts for a request carrying its marker, which a descriptor forces, so
 * that plugin's own REST API and every other caller keep their behaviour. A client
 * sending a marker itself can only get a stricter answer.
 */
final class RestRequestGuards {

	/** ACF returns password fields in plaintext to anyone who can read the post. */
	public const WITHHOLD_PASSWORDS = 'counterhand_withhold_passwords';

	/**
	 * An administrator holds unfiltered_html, so CF7 and ACF store what they are sent
	 * as written, and a token's script would reach every visitor. A person typing in
	 * wp-admin has that right; a model acting on a token should not inherit it.
	 */
	public const NO_UNFILTERED_HTML = 'counterhand_no_unfiltered_html';

	/**
	 * CF7's Brevo module resets a form's settings on every save that does not come
	 * from its own admin form, because it reads them from $_POST.
	 */
	public const KEEP_FORM_INTEGRATIONS = 'counterhand_keep_form_integrations';

	/**
	 * Germanized resets some fields on any write that omits them, whoever sent it. The
	 * forced value names them, and they are sent as stored.
	 */
	public const KEEP_UNSENT = 'counterhand_keep_unsent';

	/**
	 * WooCommerce Multilingual names a term's translations through get_term_by(), which
	 * WPML maps to the current language, so each other language read as the term itself
	 * or its translation (Multilingual 5.9.3, WPML 6.0.1). The ids are rebuilt from the
	 * links WPML stores.
	 */
	public const TERM_TRANSLATION_IDS = 'counterhand_term_translation_ids';

	private const NESTED_PASSWORD_VALUE = 'acf/rest/format_value_for_rest/type=password';

	private const VALUE_WRITE = 'acf/pre_update_value';

	private const FORM_INTEGRATION_PROPERTIES = [ 'sendinblue' ];

	/** @var array<string, mixed> */
	private array $form_integrations = [];

	/** @var list<string> */
	private array $term_filters = [];

	public function register(): void {
		add_filter( 'rest_request_before_callbacks', [ $this, 'before' ], 10, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'after' ] );
	}

	/**
	 * @param  mixed            $response
	 * @param  array<mixed>     $handler
	 * @param  \WP_REST_Request $request
	 * @return mixed
	 */
	public function before( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		// First: reading runs this same pair of hooks, and after() would remove what is added below.
		$this->send_as_stored( $request );

		if ( null !== $request->get_param( self::WITHHOLD_PASSWORDS ) ) {
			add_filter( 'acf/rest/get_fields', [ $this, 'without_passwords' ] );
			add_filter( self::NESTED_PASSWORD_VALUE, '__return_null' );
			add_filter( self::VALUE_WRITE, [ $this, 'keep_stored_password' ], 10, 4 );
		}

		if ( null !== $request->get_param( self::NO_UNFILTERED_HTML ) ) {
			add_filter( 'map_meta_cap', [ $this, 'deny_unfiltered_html' ], 10, 2 );
		}

		if ( null !== $request->get_param( self::KEEP_FORM_INTEGRATIONS ) ) {
			add_action( 'wpcf7_save_contact_form', [ $this, 'remember_form_integrations' ], 9 );
			add_action( 'wpcf7_save_contact_form', [ $this, 'restore_form_integrations' ], 11 );
		}

		if ( null !== $request->get_param( self::TERM_TRANSLATION_IDS ) ) {
			$this->term_filters = $this->term_response_filters();

			foreach ( $this->term_filters as $filter ) {
				add_filter( $filter, [ $this, 'term_translation_ids' ], 11, 2 );
			}
		}

		return $response;
	}

	/**
	 * @param  mixed $response
	 * @return mixed
	 */
	public function after( mixed $response ): mixed {
		remove_filter( 'acf/rest/get_fields', [ $this, 'without_passwords' ] );
		remove_filter( self::NESTED_PASSWORD_VALUE, '__return_null' );
		remove_filter( self::VALUE_WRITE, [ $this, 'keep_stored_password' ] );
		remove_filter( 'map_meta_cap', [ $this, 'deny_unfiltered_html' ] );
		remove_action( 'wpcf7_save_contact_form', [ $this, 'remember_form_integrations' ], 9 );
		remove_action( 'wpcf7_save_contact_form', [ $this, 'restore_form_integrations' ], 11 );

		foreach ( $this->term_filters as $filter ) {
			remove_filter( $filter, [ $this, 'term_translation_ids' ], 11 );
		}
		$this->term_filters = [];

		return $response;
	}

	/**
	 * @param  mixed $response WooCommerce's response for one term.
	 * @param  mixed $term     The WP_Term it was built from.
	 * @return mixed
	 */
	public function term_translation_ids( mixed $response, mixed $term ): mixed {
		if ( ! $response instanceof \WP_REST_Response || ! is_object( $term ) || ! isset( $term->term_taxonomy_id, $term->taxonomy ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! is_array( $data ) || empty( $data['translations'] ) ) {
			return $response;
		}

		$type = 'tax_' . $term->taxonomy;
		$rows = apply_filters( 'wpml_get_element_translations', null, apply_filters( 'wpml_element_trid', null, $term->term_taxonomy_id, $type ), $type );

		if ( ! is_array( $rows ) ) {
			return $response;
		}

		// element_id is the term_taxonomy_id, which a store can number apart from the term id.
		$data['translations'] = array_map( static fn ( object $row ): int => (int) $row->term_id, array_filter( $rows, static fn ( mixed $row ): bool => is_object( $row ) && isset( $row->term_id ) ) );
		$response->set_data( $data );

		return $response;
	}

	/** @return list<string> */
	private function term_response_filters(): array {
		$taxonomies = [ 'product_cat', 'product_tag', ...( function_exists( 'wc_get_attribute_taxonomy_names' ) ? wc_get_attribute_taxonomy_names() : [] ) ];

		return array_map( static fn ( string $taxonomy ): string => 'woocommerce_rest_prepare_' . $taxonomy, $taxonomies );
	}

	/**
	 * @param  mixed $fields ACF's field list.
	 * @return mixed
	 */
	public function without_passwords( mixed $fields ): mixed {
		return is_array( $fields )
			? array_values( array_filter( $fields, static fn ( mixed $field ): bool => ! is_array( $field ) || 'password' !== ( $field['type'] ?? null ) ) )
			: $fields;
	}

	/**
	 * Top-level passwords never get this far, but a group writes its sub-fields one by
	 * one through acf_update_value, and only this sees them. Non-null skips the write.
	 *
	 * @param  mixed $check   Null to write.
	 * @param  mixed $value   Unused.
	 * @param  mixed $post_id Unused.
	 * @param  mixed $field   ACF's field.
	 * @return mixed
	 */
	public function keep_stored_password( mixed $check, mixed $value, mixed $post_id, mixed $field ): mixed {
		return is_array( $field ) && 'password' === ( $field['type'] ?? null ) ? true : $check;
	}

	/**
	 * @param  array<int, string> $capabilities
	 * @return array<int, string>
	 */
	public function deny_unfiltered_html( array $capabilities, string $capability ): array {
		return 'unfiltered_html' === $capability ? [ 'do_not_allow' ] : $capabilities;
	}

	/** Germanized's own answer, so no meta key or term field is copied here. */
	private function send_as_stored( \WP_REST_Request $request ): void {
		$names = $request->get_param( self::KEEP_UNSENT );

		if ( ! is_array( $names ) || ! function_exists( 'WC_germanized' ) ) {
			return;
		}

		$reading = new \WP_REST_Request( 'GET', $request->get_route() );
		$reading->set_param( 'context', 'edit' );

		$stored = rest_do_request( $reading )->get_data();

		foreach ( array_filter( $names, 'is_string' ) as $name ) {
			if ( is_array( $stored ) && array_key_exists( $name, $stored ) && ! $request->has_param( $name ) ) {
				$request->set_param( $name, $stored[ $name ] );
			}
		}
	}

	public function remember_form_integrations( \WPCF7_ContactForm $form ): void {
		$this->form_integrations = [];

		foreach ( self::FORM_INTEGRATION_PROPERTIES as $property ) {
			$this->form_integrations[ $property ] = $form->prop( $property );
		}
	}

	public function restore_form_integrations( \WPCF7_ContactForm $form ): void {
		$form->set_properties( array_filter( $this->form_integrations, static fn ( mixed $value ): bool => null !== $value ) );
	}
}
