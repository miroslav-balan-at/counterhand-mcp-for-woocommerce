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

	/** Someone in danger may write more than a question takes. */
	private const MAX_CHECKED_LENGTH = 5000;

	/** Search, look closer, answer. */
	public const MAX_MODEL_CALLS = 3;

	/** In one message: enough to compare, too few to run up a bill or the database. */
	public const MAX_LOOKUPS = 5;

	private const MAX_INSULTS       = 2;
	private const MAX_ANSWER_TOKENS = 1500;
	private const TIMEOUT_SECONDS   = 20;

	public function __construct(
		private AgentLoop $loop,
		private ChatSettings $chat,
		private ProviderRegistry $providers,
		private ShopHelperSettings $settings,
		private SpendGuard $guard,
		private ConversationStore $conversations,
		private AnswerRenderer $renderer,
		private WrongAnswers $wrong_answers,
	) {}

	public function is_ready(): bool {
		return null !== $this->provider();
	}

	/** As answer(), for someone in the shop: the owner's switch counts for a chat that is already open too. */
	public function answer_shopper( string $message, string $conversation_id, string $visitor ): ShopAnswer {
		// Someone in danger is not told that the helper is off.
		if ( ! $this->settings->options()->is_open_to_shoppers() && null === self::urgent( $message ) ) {
			return self::unavailable( $conversation_id );
		}

		return $this->answer( $message, $conversation_id, $visitor );
	}

	/** Counts the last answer of a conversation as wrong, once. */
	public function report_wrong( string $conversation_id ): bool {
		$conversation = $this->settings->options()->is_open_to_shoppers() ? $this->conversations->take( $conversation_id ) : null;

		if ( null === $conversation ) {
			return false;
		}

		$this->conversations->keep( $conversation->reported() );
		$this->wrong_answers->count( $conversation->last_shown );

		return [] !== $conversation->last_shown;
	}

	/** @param string $visitor Whatever tells one visitor from another; only its hash is kept. */
	public function answer( string $message, string $conversation_id, string $visitor ): ShopAnswer {
		$message = trim( $message );

		$urgent = self::urgent( $message );

		// Advice that may matter to someone's health is given whatever the day's limit says. It costs nothing.
		if ( null !== $urgent ) {
			return new ShopAnswer( AnswerKind::Fixed, $urgent->text( $this->settings->options() ), conversation_id: $conversation_id );
		}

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

		$provider = $this->provider();
		if ( null === $provider ) {
			return self::unavailable( $conversation_id );
		}

		if ( $this->guard->is_day_spent() ) {
			return self::resting( $conversation_id );
		}

		$place = $this->guard->start_answer( $visitor );
		if ( null === $place ) {
			return new ShopAnswer( AnswerKind::Busy, __( 'Many people are asking right now. Please try again in a moment.', 'counterhand-mcp-for-woocommerce' ), conversation_id: $conversation_id );
		}

		try {
			return $this->look_up( $provider, $message, $conversation_id, $visitor );
		} finally {
			$this->guard->finish_answer( $place );
		}
	}

	private function look_up( ProviderInterface $provider, string $message, string $conversation_id, string $visitor ): ShopAnswer {
		if ( ! $this->guard->admits_message( $visitor ) ) {
			return self::resting( $conversation_id );
		}

		$conversation = $this->conversations->take( $conversation_id ) ?? $this->conversations->begin();

		if ( SafetyReply::Insult === SafetyReply::for_message( $message ) ) {
			return $this->after_insult( $conversation->insulted() );
		}

		if ( $conversation->turns >= self::MAX_TURNS ) {
			return new ShopAnswer( AnswerKind::Ended, __( 'This conversation is at its end. Please start a new one.', 'counterhand-mcp-for-woocommerce' ) );
		}

		$asked = PersonalData::masked( $message );

		try {
			$result = self::as_visitor(
				fn (): AgentLoopResult => $this->loop->run( new BudgetedProvider( $provider, $this->guard, $visitor ), $this->config(), [], $conversation->asks( $asked ), ShopHelperAgent::visitor() )
			);
		} catch ( BudgetSpent ) {
			$this->conversations->keep( $conversation );

			return self::resting( $conversation->id );
		} catch ( \Throwable $throwable ) {
			$this->conversations->keep( $conversation );

			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Shop helper failed: ' . $throwable->getMessage(), [ 'source' => 'counterhand-mcp' ] );
			}

			// The provider's own words can name the account, so a shopper never sees them.
			return self::unavailable( $conversation->id );
		}

		$answer = $this->renderer->render( $result );
		$this->conversations->keep( $conversation->continued( $asked, $answer ) );

		return $answer->in_conversation( $conversation->id );
	}

	private function after_insult( Conversation $conversation ): ShopAnswer {
		if ( $conversation->insults >= self::MAX_INSULTS ) {
			return new ShopAnswer( AnswerKind::Ended, __( 'This conversation has ended.', 'counterhand-mcp-for-woocommerce' ) );
		}

		$this->conversations->keep( $conversation );

		return new ShopAnswer( AnswerKind::Fixed, SafetyReply::Insult->text( $this->settings->options() ), conversation_id: $conversation->id );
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
			model: '' !== $this->settings->options()->model ? $this->settings->options()->model : $this->chat->model(),
			base_url: $this->chat->base_url(),
			system_prompt: ShopHelperPrompt::system(),
			max_tokens: self::MAX_ANSWER_TOKENS,
			caps_answer: true,
			timeout: self::TIMEOUT_SECONDS,
		);
	}

	private static function urgent( string $message ): ?SafetyReply {
		$safety = SafetyReply::for_message( mb_substr( $message, 0, self::MAX_CHECKED_LENGTH ) );

		return SafetyReply::Insult === $safety ? null : $safety;
	}

	private static function resting( string $conversation_id ): ShopAnswer {
		return new ShopAnswer( AnswerKind::Resting, __( 'The shop helper is resting. Please use the shop\'s search or the contact link.', 'counterhand-mcp-for-woocommerce' ), conversation_id: $conversation_id );
	}

	private static function unavailable( string $conversation_id ): ShopAnswer {
		return new ShopAnswer( AnswerKind::Unavailable, __( 'The shop helper cannot answer right now. Please use the shop\'s search or the contact link.', 'counterhand-mcp-for-woocommerce' ), conversation_id: $conversation_id );
	}
}
