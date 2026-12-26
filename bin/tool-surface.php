<?php
/**
 * Print the shipped tool surface as JSON: one row per group, with the label and
 * description the plugin itself uses, and each tool's name, access and the
 * description an app is sent. Integrations follow under their own key, so the
 * group counts and totals stay the plugin's own areas.
 *
 * The marketing site restated these by hand and had no way to notice when a
 * group was added. This makes the plugin the source and the site a reader.
 *
 * Names come from ShippedSurfaceTest::SHIPPED rather than from the registry,
 * because that constant is the deliberately-maintained contract. Descriptions
 * come from the real tool objects, built the way the test builds them: tool
 * construction calls nothing in WordPress, so three stand-ins are enough.
 *
 *   php bin/tool-surface.php > tool-surface.json
 */

declare( strict_types=1 );

namespace Counterhand\Bin;

use Counterhand\Features\Abilities\KnownPluginCopy;
use Counterhand\Features\CostOfGoods\CostOfGoodsFeature;
use Counterhand\Features\CostOfGoods\CostOfGoodsTool;
use Counterhand\Features\CostOfGoods\CostOperation;
use Counterhand\Features\CostOfGoods\WooCommerceCostLedger;
use Counterhand\Features\Flamingo\FlamingoCopy;
use Counterhand\Features\Flamingo\FlamingoInbox;
use Counterhand\Features\Flamingo\InboundMessageOperation;
use Counterhand\Features\Flamingo\InboundMessageTool;
use Counterhand\Features\McpServer\ChangePlan;
use Counterhand\Features\McpServer\DispatchOutcome;
use Counterhand\Features\McpServer\ReversibleToolInterface;
use Counterhand\Features\McpServer\ToolDispatcherInterface;
use Counterhand\Features\Tokens\Authentication\AuthenticatedAgent;
use Counterhand\Features\Tokens\Domain\IntegrationGroup;
use Counterhand\Features\Undo\ChangeTool;
use Counterhand\Features\Undo\WpdbChangeJournal;
use Counterhand\Features\UrlCoupons\CouponUrlTool;
use Counterhand\Features\UrlCoupons\UrlCouponsFeature;
use Counterhand\Features\WooCommerceTools\Application\DescribeFieldsTool;
use Counterhand\Features\WooCommerceTools\Application\StoreOverviewTool;
use Counterhand\Features\WooCommerceTools\Application\ToolFactory;
use Counterhand\Features\WooCommerceTools\Descriptors\StaticDescriptorCatalog;
use Counterhand\Features\WooCommerceTools\Domain\MetaKeyPolicy;
use Counterhand\Features\WooCommerceTools\Infrastructure\RestGateway;
use Counterhand\Features\WooCommerceTools\Infrastructure\RouteCatalog;
use Counterhand\Features\WooCommerceTools\Infrastructure\RoutePermissionProbe;
use Counterhand\Features\WooCommerceTools\Infrastructure\SchemaProvider;
use Counterhand\Shared\Tool\ToolGroup;
use Counterhand\Shared\Tool\ToolInterface;

const SURFACE_TEST   = __DIR__ . '/../tests/Unit/Features/WooCommerceTools/Descriptors/ShippedSurfaceTest.php';
const INVENTORY_SPEC = __DIR__ . '/../tests/e2e/specs/plugin-inventory.spec.ts';

require __DIR__ . '/wordpress-stand-ins.php';
require __DIR__ . '/../src/Autoloader.php';
\Counterhand\Autoloader::register();

/**
 * Tool name to [group key, access] in the order the contract lists them.
 *
 * @return array<string, array{group: string, access: string}>
 */
function shipped(): array {
	$source = (string) file_get_contents( SURFACE_TEST );

	if ( 1 !== preg_match( '/private const SHIPPED = \[(.*?)\n\t\];/s', $source, $block ) ) {
		fail( 'could not find the SHIPPED constant' );
	}

	preg_match_all( '/\'([a-z0-9_]+)\'\s*=>\s*\[\s*\'([a-z0-9_:-]+)\',\s*\'[a-z0-9_:-]+:(read|write)\'/', $block[1], $matches, PREG_SET_ORDER );

	$shipped = [];

	foreach ( $matches as $match ) {
		$shipped[ $match[1] ] = [
			'group'  => $match[2],
			'access' => $match[3],
		];
	}

	return $shipped;
}

/**
 * Every tool object by name, built as ShippedSurfaceTest builds them.
 *
 * @return array<string, ToolInterface>
 */
function tools(): array {
	$catalog = new RouteCatalog();
	$gateway = new RestGateway();
	$schemas = new SchemaProvider( $catalog );
	$factory = new ToolFactory( $gateway, $catalog, new RoutePermissionProbe( $catalog ), $schemas, new MetaKeyPolicy( 'wp_' ) );

	$built = [
		...$factory->tools( new StaticDescriptorCatalog() ),
		...$factory->multilingual_tools(),
		...CouponUrlTool::both( $gateway, UrlCouponsFeature::group() ),
		...array_map(
			static fn ( CostOperation $operation ): CostOfGoodsTool => new CostOfGoodsTool( $operation, new WooCommerceCostLedger(), CostOfGoodsFeature::group() ),
			CostOperation::cases()
		),
		...array_map(
			static fn ( InboundMessageOperation $operation ): InboundMessageTool => new InboundMessageTool( $operation, new FlamingoInbox(), IntegrationGroup::of( 'flamingo', copy: new FlamingoCopy() ) ),
			InboundMessageOperation::cases()
		),
		...ChangeTool::both( new WpdbChangeJournal(), unused_dispatcher() ),
		new StoreOverviewTool(),
		new DescribeFieldsTool( new StaticDescriptorCatalog(), $schemas ),
	];

	$tools = [];

	foreach ( $built as $tool ) {
		$tools[ $tool->name() ] = $tool;
	}

	return $tools;
}

/** A description never reaches the dispatcher, so every call here is a bug. */
function unused_dispatcher(): ToolDispatcherInterface {
	return new class() implements ToolDispatcherInterface {
		public function visible_for( AuthenticatedAgent $agent ): array {
			throw new \LogicException( __FUNCTION__ );
		}

		public function published_schema( ToolInterface $tool ): array {
			throw new \LogicException( __FUNCTION__ );
		}

		public function tool_counts_by_group(): array {
			throw new \LogicException( __FUNCTION__ );
		}

		public function reversible_for( AuthenticatedAgent $agent, string $tool_name ): ?ReversibleToolInterface {
			throw new \LogicException( __FUNCTION__ );
		}

		public function restore( AuthenticatedAgent $agent, string $tool_name, ChangePlan $plan, array $before ): void {
			throw new \LogicException( __FUNCTION__ );
		}

		public function needs_confirmation( ToolInterface $tool, array $arguments ): bool {
			throw new \LogicException( __FUNCTION__ );
		}

		public function dispatch( string $tool_name, array $arguments, AuthenticatedAgent $agent ): DispatchOutcome {
			throw new \LogicException( __FUNCTION__ );
		}
	};
}

/**
 * The bridged plugins' tool names as plugin-inventory.spec.ts pins them, prefixed
 * the way the bridge names them.
 *
 * @return array<string, list<string>>
 */
function bridged(): array {
	$source = (string) file_get_contents( INVENTORY_SPEC );

	if ( 1 !== preg_match( '/const EXPECTED = \{(.*?)\n\};/s', $source, $block ) ) {
		fail( 'could not find EXPECTED in plugin-inventory.spec.ts' );
	}

	preg_match_all( '/\'?([a-z-]+)\'?:\s*\[(.*?)\]/s', $block[1], $plugins, PREG_SET_ORDER );

	$bridged = [];

	foreach ( $plugins as $plugin ) {
		preg_match_all( '/\'([a-z0-9_]+)\'/', $plugin[2], $names );
		$prefix = str_replace( '-', '_', $plugin[1] ) . '_';

		$bridged[ $plugin[1] ] = array_map( static fn ( string $name ): string => $prefix . $name, $names[1] );
	}

	return $bridged;
}

function fail( string $message ): never {
	fwrite( STDERR, "tool-surface: $message\n" );
	exit( 1 );
}

$shipped = shipped();
$tools   = tools();

$missing = array_diff( array_keys( $shipped ), array_keys( $tools ) );

if ( [] !== $missing ) {
	fail( 'no tool object for ' . implode( ', ', $missing ) );
}

$by_group = [];

foreach ( $shipped as $name => $row ) {
	$description = trim( $tools[ $name ]->description() );

	if ( '' === $description ) {
		fail( "no description for $name" );
	}

	$by_group[ $row['group'] ][] = [
		'name'        => $name,
		'access'      => $row['access'],
		'description' => $description,
	];
}

$groups       = [];
$integrations = [];

foreach ( $by_group as $key => $group_tools ) {
	$group = $tools[ $group_tools[0]['name'] ]->group();
	$row   = [
		'slug'        => $key,
		'label'       => $group->label(),
		'description' => $group->description(),
		'tools'       => count( $group_tools ),
		'tool_names'  => $group_tools,
	];

	$shipped_group = ToolGroup::tryFrom( $key );

	if ( null === $shipped_group ) {
		$integrations[] = [ ...$row, 'slug' => substr( $key, strlen( 'integration:' ) ), 'source' => 'counterhand' ];
		continue;
	}

	$groups[] = [
		...$row,
		'readable_by_default' => $shipped_group->enabled_by_default(),
		'in_chat_by_default'  => $shipped_group->in_chat_by_default(),
	];
}

foreach ( bridged() as $slug => $names ) {
	$copy = new KnownPluginCopy( $slug );

	$integrations[] = [
		'slug'        => $slug,
		'label'       => $copy->name(),
		'description' => $copy->description(),
		'tools'       => count( $names ),
		'tool_names'  => array_map( static fn ( string $name ): array => [ 'name' => $name ], $names ),
		'source'      => 'abilities',
	];
}

usort( $groups, static fn ( array $left, array $right ): int => $right['tools'] <=> $left['tools'] );
usort( $integrations, static fn ( array $left, array $right ): int => strcasecmp( $left['label'], $right['label'] ) );

echo (string) json_encode(
	[
		'groups'       => $groups,
		'totals'       => [
			'groups' => count( $groups ),
			'tools'  => array_sum( array_column( $groups, 'tools' ) ),
		],
		'integrations' => $integrations,
	],
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
), "\n";
