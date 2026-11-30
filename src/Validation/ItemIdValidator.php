<?php declare( strict_types = 1 );

namespace Wikibase\Lexeme\Validation;

use InvalidArgumentException;
use LogicException;
use Wikibase\DataModel\Entity\ItemId;

/**
 * @license GPL-2.0-or-later
 */
class ItemIdValidator {

	public const string CODE_INVALID_VALUE = 'item-id-validator-code-invalid-value';
	public const string CODE_REFERENCED_RESOURCE_NOT_FOUND = 'item-id-validator-referenced-resource-not-found';

	public const string CONTEXT_PATH = 'item-id-validator-context-path';

	private ?ItemId $itemId = null;

	public function __construct( private readonly ItemExistenceChecker $itemExistenceChecker ) {
	}

	public function validate( mixed $value, string $path ): ?ValidationError {
		$this->itemId = null;
		try {
			$this->itemId = new ItemId( $value );
		} catch ( InvalidArgumentException ) {
			return new ValidationError( self::CODE_INVALID_VALUE, [ self::CONTEXT_PATH => $path ] );
		}
		if ( !$this->itemExistenceChecker->exists( $this->itemId ) ) {
			$this->itemId = null;
			return new ValidationError( self::CODE_REFERENCED_RESOURCE_NOT_FOUND, [ self::CONTEXT_PATH => $path ] );
		}

		return null;
	}

	public function getValidatedId(): ItemId {
		if ( $this->itemId === null ) {
			throw new LogicException( 'invalid ID or getValidatedId() called before validate()' );
		}
		return $this->itemId;
	}
}
