<?php

declare( strict_types=1 );

namespace Counterhand\Features\WooCommerceTools\Application;

use Counterhand\Features\WooCommerceTools\Descriptors\WpmlDescriptors;
use Counterhand\Features\WooCommerceTools\Domain\DescriptorProvider;
use Counterhand\Features\WooCommerceTools\Domain\MetaKeyPolicy;
use Counterhand\Features\WooCommerceTools\Domain\MetaOperation;
use Counterhand\Features\WooCommerceTools\Domain\OperationDescriptor;
use Counterhand\Features\WooCommerceTools\Domain\ResourceDescriptor;
use Counterhand\Features\WooCommerceTools\Domain\TranslatableMetaRules;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestGatewayInterface;
use Counterhand\Features\WooCommerceTools\Infrastructure\BatchWrites;
use Counterhand\Features\WooCommerceTools\Infrastructure\RouteCatalog;
use Counterhand\Features\WooCommerceTools\Infrastructure\RoutePermissionProbe;
use Counterhand\Features\WooCommerceTools\Infrastructure\SchemaProvider;
use Counterhand\Features\WooCommerceTools\Infrastructure\WooCommerceMultilingualCurrency;
use Counterhand\Features\WooCommerceTools\Infrastructure\WpmlStrings;
use Counterhand\Shared\Tool\ToolInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the tool objects a descriptor set describes.
 *
 * Pure construction: no WooCommerce call happens here, which is what lets the
 * whole surface be registered at plugins_loaded. Forcing rest_get_server() that
 * early would fire rest_api_init before init, and WooCommerce registers its
 * controllers for post types that do not exist yet at that point — the catalog
 * would come back half empty and stay that way for the request.
 */
final readonly class ToolFactory {

	public function __construct(
		private RestGatewayInterface $gateway,
		private RouteCatalog $catalog,
		private RoutePermissionProbe $probe,
		private SchemaProvider $schemas,
		private MetaKeyPolicy $meta_policy,
		private BatchWrites $batch_writes = new BatchWrites(),
	) {}

	/** @return list<ToolInterface> */
	public function tools( DescriptorProvider $descriptors ): array {
		$tools = [];

		foreach ( $descriptors->resources() as $resource ) {
			foreach ( $resource->operations as $operation ) {
				$tool    = $this->tool( $resource, $operation );
				$tools[] = $tool;

				if ( null !== $operation->batch ) {
					$tools[] = new BatchTool( $operation->batch, $tool, $resource->plural, $this->batch_writes );
				}
			}

			$tools = [ ...$tools, ...$this->meta_tools( $resource ) ];
		}

		return $tools;
	}

	/**
	 * What WPML and Multilingual offer with no REST field to declare.
	 *
	 * @return list<ToolInterface>
	 */
	public function multilingual_tools(): array {
		$group = WpmlDescriptors::group();

		return [
			...TranslatableStringTool::both( new WpmlStrings(), $group ),
			...ProductTranslationMetaTool::both( new TranslatableMetaRules( $this->meta_policy ), $group, $this->gateway, $this->probe ),
			...ProductCurrencyPricesTool::both( new WooCommerceMultilingualCurrency(), $this->gateway, $this->probe ),
		];
	}

	/**
	 * The custom-field tools for a resource that declares it has any.
	 *
	 * Built here rather than declared as operations because they are not route
	 * operations: wc/v3 has no meta endpoint, so these read and write a field of
	 * the item route and need a policy no OperationDescriptor could carry.
	 *
	 * @return list<ToolInterface>
	 */
	// phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.resourceFound -- "resource" is what wc/v3 calls the thing a controller exposes; renaming it here would leave the code speaking a different language from the API it wraps.
	private function meta_tools( ResourceDescriptor $resource ): array {
		if ( null === $resource->meta || null === $resource->item ) {
			return [];
		}

		$tools = [];

		foreach ( MetaOperation::cases() as $operation ) {
			$scope = $operation->intent()->scope_of( $resource->group );

			// A group with no write axis cannot offer meta writes either. Reads
			// still stand, so this skips rather than throws.
			if ( null === $scope ) {
				continue;
			}

			$tools[] = new MetaTool(
				$resource,
				$operation,
				$resource->meta,
				$scope,
				$this->meta_policy,
				$this->gateway,
				$this->probe
			);
		}

		return $tools;
	}

	/**
	 * @throws \LogicException When the descriptor asks for something the group cannot grant.
	 */
	// phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.resourceFound -- "resource" is what wc/v3 calls the thing a controller exposes; renaming it here would leave the code speaking a different language from the API it wraps.
	private function tool( ResourceDescriptor $resource, OperationDescriptor $operation ): ToolInterface {
		$intent = $operation->operation->intent();
		$scope  = $intent->scope_of( $resource->group );

		// A write on a group WooCommerce only exposes read-only. There is no
		// scope to gate it with, so there is no safe way to offer it — and no
		// point discovering that at dispatch time on someone's store.
		if ( null === $scope ) {
			throw new \LogicException(
				sprintf(
					'Tool "%s" is a %s but group "%s" has no %s scope.',
					esc_html( $operation->name->value ),
					esc_html( $operation->operation->value ),
					esc_html( $resource->group->key() ),
					esc_html( $intent->value )
				)
			);
		}

		return new GeneratedTool(
			$resource,
			$operation,
			$scope,
			$this->gateway,
			$this->catalog,
			$this->probe,
			$this->schemas,
			$this->meta_policy
		);
	}
}
