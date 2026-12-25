<?php

declare( strict_types=1 );

namespace Counterhand\Features\Abilities;

use Counterhand\Features\Tokens\Domain\GenericIntegrationCopy;
use Counterhand\Features\Tokens\Domain\IntegrationCopyInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Consent wording for plugins whose abilities reach further than their name says,
 * from reading what each one does. Anything else gets the generic wording.
 */
final readonly class KnownPluginCopy implements IntegrationCopyInterface {

	private const NAMES = [
		'backwpup'  => 'BackWPup',
		'rank-math' => 'Rank Math',
		'wpforms'   => 'WPForms',
		'yoast-seo' => 'Yoast SEO',
	];

	public function __construct(
		private string $slug,
		private ?string $installed_name = null,
	) {}

	/** @return list<string> */
	public static function known_names(): array {
		return array_values( self::NAMES );
	}

	public function name(): string {
		return $this->generic()->name();
	}

	public function description(): string {
		return match ( $this->slug ) {
			'yoast-seo' => __( 'SEO data on any post, page, product or category its owner can edit, including drafts, and on recent versions site-wide search settings and the author details published about users. The plugin\'s own role rules still apply.', 'counterhand-mcp-for-woocommerce' ),
			'rank-math' => __( 'SEO data on any post, page or product its owner can edit, including drafts, and Rank Math\'s site-wide settings. The plugin\'s own role rules still apply.', 'counterhand-mcp-for-woocommerce' ),
			'wpforms'   => __( 'Your forms. With WPForms Pro this includes submissions, which are personal data. Form editing also needs WPForms\' own write access, under WPForms » Tools » AI MCP, which is on unless someone switched it off.', 'counterhand-mcp-for-woocommerce' ),
			'backwpup'  => __( 'Your backup jobs and recent backups, and starting or cancelling a backup. BackWPup marks none of these as read-only, so each needs changing allowed and asks first. Backup logs are not offered: they name the database server, folder paths and where backups are stored.', 'counterhand-mcp-for-woocommerce' ),
			default     => $this->generic()->description(),
		};
	}

	public function read_description(): string {
		return match ( $this->slug ) {
			'yoast-seo' => __( 'See titles, permalinks, status and SEO fields of any post, page, product or category the approving user can edit, including drafts, the SEO settings of archives and special pages, and the SEO fields of author archives with the author\'s display name. On recent versions also which Yoast features are on, who the site says it represents, and the pronouns and social profiles of any user the approving user can edit.', 'counterhand-mcp-for-woocommerce' ),
			'rank-math' => __( 'See SEO data, redirections and 404 logs, and the same details of any post, page or product the approving user can edit, including drafts.', 'counterhand-mcp-for-woocommerce' ),
			'wpforms'   => __( 'See your forms. With WPForms Pro, also see submissions, including names, email addresses and everything people wrote.', 'counterhand-mcp-for-woocommerce' ),
			'backwpup'  => __( 'Nothing on its own: BackWPup marks none of its abilities as read-only, so even listing backups needs changing allowed.', 'counterhand-mcp-for-woocommerce' ),
			default     => $this->generic()->read_description(),
		};
	}

	public function write_description(): string {
		return match ( $this->slug ) {
			'yoast-seo' => __( 'Change SEO titles, noindex and canonical URLs of posts, categories and archives, and on recent versions switch off sitemaps, schema and social tags, rewrite who the site says it is, or publish a user\'s pronouns and social profiles in their author schema. A noindex removes a page from search results. Every change needs explicit confirmation.', 'counterhand-mcp-for-woocommerce' ),
			'rank-math' => __( 'Change site-wide SEO settings, including noindex for the whole site and which modules are on, and apply automatic fixes to core settings. Every change needs explicit confirmation.', 'counterhand-mcp-for-woocommerce' ),
			'wpforms'   => __( 'Create forms and change their fields, title, description and submit button. Visitors see a change on every page that shows the form. Notifications and confirmations stay out of reach. Every change needs explicit confirmation.', 'counterhand-mcp-for-woocommerce' ),
			'backwpup'  => __( 'List backup jobs and recent backups, start a backup now or cancel a running one. A full backup can load the server for several minutes. Every call needs explicit confirmation.', 'counterhand-mcp-for-woocommerce' ),
			default     => $this->generic()->write_description(),
		};
	}

	private function generic(): GenericIntegrationCopy {
		return new GenericIntegrationCopy( $this->slug, self::NAMES[ $this->slug ] ?? $this->installed_name );
	}
}
