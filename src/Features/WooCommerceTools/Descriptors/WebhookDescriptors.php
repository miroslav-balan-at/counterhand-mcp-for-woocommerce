<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Descriptors;

use Counterhand\Features\WooCommerceTools\Domain\DescriptorProvider;
use Counterhand\Features\WooCommerceTools\Domain\FieldProfile;
use Counterhand\Features\WooCommerceTools\Domain\Operation;
use Counterhand\Features\WooCommerceTools\Domain\OperationDescriptor;
use Counterhand\Features\WooCommerceTools\Domain\ResourceDescriptor;
use Counterhand\Features\WooCommerceTools\Domain\ToolName;
use Counterhand\Features\WooCommerceTools\Domain\WebhookDestinationRedaction;
use Counterhand\Features\WooCommerceTools\Domain\WebhookStatusPolicy;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestRoute;
use Counterhand\Shared\Tool\ToolGroup;

defined( 'ABSPATH' ) || exit;

/**
 * The store's webhooks: /wc/v3/webhooks.
 *
 * Only what reduces where the store's data goes. Creating a webhook, resuming one, or
 * changing its topic or address would give whoever steers the model a standing copy of
 * every order, which outlives the connection that made it, so those stay with a person.
 * WooCommerce never returns the signing secret, and no profile here sends one.
 */
final readonly class WebhookDescriptors implements DescriptorProvider {

	private const FIELDS = [ 'id', 'name', 'status', 'topic', 'delivery_url', 'date_created', 'date_modified' ];

	/** @return list<ResourceDescriptor> */
	public function resources(): array {
		return [
			new ResourceDescriptor(
				'webhooks',
				ToolGroup::Webhooks,
				RestRoute::wc( '/webhooks' ),
				RestRoute::wc( '/webhooks/{id}' ),
				'webhook',
				'webhooks',
				$this->operations(),
				redaction: new WebhookDestinationRedaction()
			),
		];
	}

	/** @return list<OperationDescriptor> */
	private function operations(): array {
		return [
			new OperationDescriptor(
				ToolName::from( 'get_webhooks' ),
				Operation::GetItems,
				new FieldProfile( [ 'page', 'per_page', 'search', 'status', 'order', 'orderby' ], self::FIELDS, false ),
				'Each webhook sends one kind of store event (its topic, such as order.created) to another service while its status is active. delivers_to names that service\'s domain only, with * for the part below it: the full address can be a credential.'
			),
			new OperationDescriptor(
				ToolName::from( 'get_webhook' ),
				Operation::GetItem,
				new FieldProfile( [], self::FIELDS, false )
			),
			new OperationDescriptor(
				ToolName::from( 'update_webhook' ),
				Operation::UpdateItem,
				new FieldProfile( [ 'name', 'status' ], self::FIELDS, false ),
				'Renames a webhook, or stops it with status "paused" or "disabled". Setting it back to "active" is refused: resuming, and changing what or where it sends, are done in WooCommerce > Settings > Advanced > Webhooks.',
				policy: new WebhookStatusPolicy()
			),
			new OperationDescriptor(
				ToolName::from( 'delete_webhook' ),
				Operation::DeleteItem,
				new FieldProfile( [], [ 'id', 'name', 'status', 'topic' ], false ),
				'Deletes a webhook for good: the service it fed stops receiving the store\'s events, and it cannot be restored from here. Pausing it with update_webhook is the reversible alternative.',
				// WooCommerce has no trash for webhooks and refuses a delete without force.
				forced_params: [ 'force' => true ],
				requires_confirmation: true
			),
		];
	}
}
