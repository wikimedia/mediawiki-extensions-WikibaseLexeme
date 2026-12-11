<?php

namespace Wikibase\Lexeme\Domain\Merge\Exceptions;

use MediaWiki\Message\Message;
use RuntimeException;
use StatusValue;
use Throwable;

/**
 * @license GPL-2.0-or-later
 */
abstract class MergingException extends RuntimeException {

	/**
	 * @param string $message
	 * @param int $code
	 * @param ?Throwable $previous
	 * @param StatusValue|null $status
	 */
	public function __construct(
		string $message = '',
		int $code = 0,
		?Throwable $previous = null,
		public readonly ?StatusValue $status = null,
	) {
		parent::__construct( $message, $code, $previous );
	}

	abstract public function getErrorMessage(): Message;

	/**
	 * FIXME: presentation concept in Domain layer
	 */
	abstract public function getApiErrorCode(): string;

}
