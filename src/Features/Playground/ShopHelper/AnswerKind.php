<?php

declare( strict_types=1 );

namespace Counterhand\Features\Playground\ShopHelper;

defined( 'ABSPATH' ) || exit;

enum AnswerKind: string {

	case Answered    = 'answered';
	case Fixed       = 'fixed';
	case Busy        = 'busy';
	case Resting     = 'resting';
	case Ended       = 'ended';
	case Unavailable = 'unavailable';
}
