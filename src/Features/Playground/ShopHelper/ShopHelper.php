<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

use Counterhand\Features\Playground\AgentLoop;
use Counterhand\Features\Playground\AgentLoopResult;
use Counterhand\Features\Playground\ChatSettings;
use Counterhand\Features\Playground\Provider\ProviderConfig;
use Counterhand\Features\Playground\Provider\ProviderInterface;
use Counterhand\Features\Playground\Provider\ProviderRegistry;
use Counterhand\Shared\PersonalData;

defined( 'ABSPATH' ) || exit;

/** One shopper's message in, one answer out. Every limit is checked here, whoever asks. */
final readonly class ShopHelper {

	public const MAX_MESSAGE_LENGTH = 500;
	public const MAX_TURNS          = 10;

	/** Search, look closer, answer. */
	public const MAX_MODEL_CALLS = 3;

	/** In one message: enough to compare, too few to run up a bill or the database. */
	public const MAX_LOOKUPS = 5;

	private const MAX_INSULTS       = 2;
	private const MAX_ANSWER_TOKENS = 1500;

	public function __construct(
		private AgentLoop $loop,
		private ChatSettings $chat,
		private ProviderRegistry $providers,
		private ShopHelperSettings $settings,
		private SpendGuard $guard,
		private ConversationStore $conversations,
		private AnswerRenderer $renderer,
	) {}

	public function is_ready(): bool {
		return null !== $this->provider();
	}

	/** @param string $visitor Whatever tells one visitor from another; only its hash is kept. */
	public function answer( string $message, string $conversation_id, string $visitor ): ShopAnswer {
		$message = trim( $message );

		if ( '' === $message || ! mb_check_encoding( $message, 'UTF-8' ) || mb_strlen( $message ) > self::MAX_MESSAGE_LENGTH ) {
			return new ShopAnswer(
				AnswerKind::Fixed,
				sprintf(
					/* translators: %d: maximum number of characters. */
					__( 'Please write a question of up to %d characters.', 'counterhand-mcp-for-woocommerce' ),
					self::MAX_MESSAGE_LENGTH
				),
				conversation_id: $conversation_id
			);
		}

		$safety = SafetyReply::for_message( $message );

		// Advice that may matter to someone's health is given whatever the day's limit says. It costs nothing.
		if ( null !== $safety && SafetyReply::Insult !== $safety ) {
			return new ShopAnswer( AnswerKind::Fixed, $safety->text( $this->settings->emergency_number() ), conversation_id: $conversation_id );
		}

		$provider = $this->provider();
		if ( null === $provider ) {
			return self::unavailable();
		}

		if ( ! $this->guard->admits_message( $visitor ) ) {
			return self::resting();
		}

		$conversation = $this->conversations->take( $conversation_id ) ?? $this->conversations->begin();

		if ( SafetyReply::Insult === $safety ) {
			return $this->after_insult( $conversation->insulted() );
		}

		if ( $conversation->turns >= self::MAX_TURNS ) {
			return new ShopAnswer( AnswerKind::Ended, __( 'This conversation is at its end. Please start a new one.', 'counterhand-mcp-for-woocommerce' ) );
		}

		$asked = PersonalData::masked( $message );

		try {
			$result = self::as_visitor(
				fn (): AgentLoopResult => $this->loop->run( new BudgetedProvider( $provider, $this->guard ), $this->config(), [], $conversation->asks( $asked ), ShopHelperAgent::visitor() )
			);
		} catch ( BudgetSpent ) {
			$this->conversations->keep( $conversation );

			return self::resting();
		} catch ( \Throwable $throwable ) {
			$this->conversations->keep( $conversation );

			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Shop helper failed: ' . $throwable->getMessage(), [ 'source' => 'counterhand-mcp' ] );
			}

			// The provider's own words can name the account, so a shopper never sees them.
			return self::unavailable();
		}

		$answer = $this->renderer->render( $result );
		$this->conversations->keep( $conversation->continued( $asked, $answer->summary() ) );

		return $answer->in_conversation( $conversation->id );
	}

	private function after_insult( Conversation $conversation ): ShopAnswer {
		if ( $conversation->insults >= self::MAX_INSULTS ) {
			return new ShopAnswer( AnswerKind::Ended, __( 'This conversation has ended.', 'counterhand-mcp-for-woocommerce' ) );
		}

		$this->conversations->keep( $conversation );

		return new ShopAnswer( AnswerKind::Fixed, SafetyReply::Insult->text( '' ), conversation_id: $conversation->id );
	}

	/**
	 * An administrator trying it, or browsing the shop, reaches what a stranger would.
	 *
	 * @param callable(): AgentLoopResult $run
	 */
	private static function as_visitor( callable $run ): AgentLoopResult {
		$person = get_current_user_id();
		wp_set_current_user( 0 );

		try {
			return $run();
		} finally {
			wp_set_current_user( $person );
		}
	}

	private function provider(): ?ProviderInterface {
		$provider = $this->providers->get( $this->chat->provider_id() );

		return null !== $provider && $provider->is_ready( $this->config() ) ? $provider : null;
	}

	private function config(): ProviderConfig {
		return new ProviderConfig(
			api_key: $this->chat->api_key(),
			model: '' !== $this->settings->model() ? $this->settings->model() : $this->chat->model(),
			base_url: $this->chat->base_url(),
			system_prompt: ShopHelperPrompt::system(),
			max_tokens: self::MAX_ANSWER_TOKENS,
			caps_answer: true,
		);
	}

	private static function resting(): ShopAnswer {
		return new ShopAnswer( AnswerKind::Resting, __( 'The shop helper is resting. Please use the shop\'s search or the contact link.', 'counterhand-mcp-for-woocommerce' ) );
	}

	private static function unavailable(): ShopAnswer {
		return new ShopAnswer( AnswerKind::Unavailable, __( 'The shop helper cannot answer right now. Please use the shop\'s search or the contact link.', 'counterhand-mcp-for-woocommerce' ) );
	}
}
