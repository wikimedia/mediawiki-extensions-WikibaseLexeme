<?php

namespace Wikibase\Lexeme\Tests\Unit\Validation;

use Generator;
use MediaWikiUnitTestCase;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\Lexeme\Validation\ItemExistenceChecker;
use Wikibase\Lexeme\Validation\ItemIdValidator;
use Wikibase\Lexeme\Validation\ValidationError;

/**
 * @covers \Wikibase\Lexeme\Validation\ItemIdValidator
 *
 * @license GPL-2.0-or-later
 */
class ItemIdValidatorTest extends MediaWikiUnitTestCase {

	private const string PATH = '/some/itemId';

	public function testGivenValidId_returnsItemId(): void {
		$validator = $this->newValidator();
		$validator->validate( 'Q42', self::PATH );
		$this->assertEquals(
			new ItemId( 'Q42' ),
			$validator->getValidatedId()
		);
	}

	/**
	 * @dataProvider provideInvalidItemIds
	 */
	public function testGivenInvalidId_returnsInvalidValueError( mixed $itemId ): void {
		$this->assertEquals( new ValidationError(
			ItemIdValidator::CODE_INVALID_VALUE,
			[ ItemIdValidator::CONTEXT_PATH => self::PATH ]
		), ( $this->newValidator() )->validate( $itemId, self::PATH ) );
	}

	public static function provideInvalidItemIds(): Generator {
		yield 'not an ID' => [ 'potato' ];
		yield 'non-Item ID' => [ 'P31' ];
		yield 'int' => [ 42 ];
		yield 'null' => [ null ];
		yield 'not a string' => [ [ 'potato' ] ];
	}

	public function testGivenItemDoesNotExist_returnsReferencedResourceError(): void {
		$existenceChecker = $this->createStub( ItemExistenceChecker::class );
		$existenceChecker->method( 'exists' )->willReturn( false );

		$this->assertEquals( new ValidationError(
			ItemIdValidator::CODE_REFERENCED_RESOURCE_NOT_FOUND,
			[ ItemIdValidator::CONTEXT_PATH => self::PATH ]
		), ( $this->newValidator( $existenceChecker ) )->validate( 'Q999', self::PATH ) );
	}

	private function newValidator( ?ItemExistenceChecker $itemExistenceChecker = null ): ItemIdValidator {
		if ( $itemExistenceChecker === null ) {
			$itemExistenceChecker = $this->createStub( ItemExistenceChecker::class );
			$itemExistenceChecker->method( 'exists' )->willReturn( true );
		}

		return new ItemIdValidator( $itemExistenceChecker );
	}
}
