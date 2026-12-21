<?php declare( strict_types = 1 );

namespace Wikibase\Lexeme\Tests\Unit\Interactors\PatchLexeme;

use Generator;
use PHPUnit\Framework\TestCase;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Entity\NumericPropertyId;
use Wikibase\DataModel\Snak\PropertyNoValueSnak;
use Wikibase\DataModel\Snak\PropertySomeValueSnak;
use Wikibase\DataModel\Statement\Statement;
use Wikibase\DataModel\Statement\StatementList;
use Wikibase\DataModel\Term\Term;
use Wikibase\DataModel\Term\TermList;
use Wikibase\Lexeme\DataAccess\ChangeOp\Validation\LexemeTermValueValidator;
use Wikibase\Lexeme\Domain\Model\Form;
use Wikibase\Lexeme\Domain\Model\FormId;
use Wikibase\Lexeme\Domain\Model\Lexeme;
use Wikibase\Lexeme\Domain\Model\LexemeId;
use Wikibase\Lexeme\Domain\Model\Sense;
use Wikibase\Lexeme\Domain\Model\SenseId;
use Wikibase\Lexeme\Domain\Model\SenseSet;
use Wikibase\Lexeme\Infrastructure\ContentLanguagesLexemeTermLanguageCodeValidator;
use Wikibase\Lexeme\Interactors\PatchLexeme\PatchedLexemeValidator;
use Wikibase\Lexeme\Interactors\UseCaseError;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewLexeme;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewSense;
use Wikibase\Lexeme\Validation\ItemExistenceChecker;
use Wikibase\Lexeme\Validation\ItemIdValidator;
use Wikibase\Lexeme\Validation\LexemeTermsValidator;
use Wikibase\Lib\StaticContentLanguages;
use Wikibase\Repo\Domains\Statements\Application\Validation\StatementsValidator;
use Wikibase\Repo\Domains\Statements\Application\Validation\StatementValidator;
use Wikibase\Repo\Domains\Statements\Application\Validation\ValidationError;

/**
 * @covers \Wikibase\Lexeme\Interactors\PatchLexeme\PatchedLexemeValidator
 *
 * @license GPL-2.0-or-later
 */
class PatchedLexemeValidatorTest extends TestCase {

	private const VALID_LANGUAGE_CODES = [ 'en-gb', 'en' ];

	public function testGivenValidPatchResult_returnsPatchedLexeme(): void {
		$originalLexeme = self::newOriginalLexeme();

		$patchedSerialization = self::newSerialization();
		$patchedSerialization[ 'lemmas' ] = [
			'en' => 'colour',
			'en-gb' => 'colour',
		];
		$patchedSerialization[ 'lexical_category' ] = 'Q11';
		$patchedSerialization[ 'language' ] = 'Q21';

		$expectedPatchedLexeme = new Lexeme(
			new LexemeId( 'L1' ),
			new TermList( [
				new Term( 'en', 'colour' ),
				new Term( 'en-gb', 'colour' ),
			] ),
			new ItemId( 'Q11' ),
			new ItemId( 'Q21' ),
			nextFormId: 7,
			nextSenseId: 5,
		);

		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			$patchedSerialization, $originalLexeme, self::newSerialization()
		);

		$this->assertEquals( $expectedPatchedLexeme, $patchedLexeme );
	}

	/**
	 * @dataProvider provideMissingFields
	 */
	public function testGivenMissingField_throws(
		array $patchedSerialization,
		UseCaseError $expectedError
	): void {
		$originalLexeme = self::newOriginalLexeme();

		try {
			$this->newValidator()->validateAndDeserialize(
				$patchedSerialization,
				$originalLexeme,
				self::newSerialization()
			);
			$this->fail( 'Expected a missing field error' );
		} catch ( UseCaseError $e ) {
			$this->assertSame( $expectedError->errorCode, $e->errorCode );
			$this->assertSame( $expectedError->context, $e->context );
		}
	}

	public static function provideMissingFields(): Generator {
		$serialization = self::newSerialization();

		foreach ( [ 'lemmas', 'lexical_category', 'language' ] as $field ) {
			$patchedSerialization = $serialization;
			unset( $patchedSerialization[$field] );

			yield "missing '$field' field" => [
				$patchedSerialization,
				UseCaseError::newMissingFieldInPatchResult( '', $field ),
			];
		}
	}

	/**
	 * @dataProvider provideIllegalModificationsLexemeID
	 * @dataProvider provideIllegalModificationsSenseID
	 * @dataProvider provideIllegalModificationsFormID
	 */
	public function testGivenIllegalModification_throws(
		Lexeme $originalLexeme,
		array $patchedSerialization,
		UseCaseError $expectedError
	): void {
		try {
			$this->newValidator()->validateAndDeserialize(
				$patchedSerialization,
				$originalLexeme,
				self::newSerialization()
			);
			$this->fail( 'Expected a modified read-only value error' );
		} catch ( UseCaseError $e ) {
			$this->assertSame( $expectedError->errorCode, $e->errorCode );
			$this->assertSame( $expectedError->context, $e->context );
		}
	}

	public static function provideIllegalModificationsLexemeID(): Generator {
		$serialization = self::newSerialization();
		$serialization['id'] = 'L321';

		yield 'change lexeme ID' => [
			self::newOriginalLexeme(),
			$serialization,
			UseCaseError::newPatchResultModifiedReadOnlyValue( '/id' ),
		];
	}

	public function testGivenInvalidLemmas_throws(): void {
		$originalLexeme = new Lexeme(
			new LexemeId( 'L1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			new ItemId( 'Q1' ),
			new ItemId( 'Q2' ),
		);

		$patchedSerialization = [
			'id' => 'L1',
			'lemmas' => 'invalid',
			'lexical_category' => 'Q1',
			'language' => 'Q2',
			'statements' => [],
			'forms' => [],
			'senses' => [],
		];

		try {
			$this->newValidator()->validateAndDeserialize(
				$patchedSerialization,
				$originalLexeme,
				self::newSerialization()
			);
			$this->fail( 'Expected an invalid value error' );
		} catch ( UseCaseError $e ) {
			$this->assertSame( 'patch-result-invalid-value', $e->errorCode );
			$this->assertSame( [ 'value' => 'invalid', 'path' => '/lemmas' ], $e->context );
		}
	}

	public function testGivenInvalidLemmaKey_throws(): void {
		$originalLexeme = new Lexeme(
			new LexemeId( 'L1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			new ItemId( 'Q1' ),
			new ItemId( 'Q2' ),
		);

		$patchedSerialization = [
			'id' => 'L1',
			'lemmas' => [ 'not-a-valid-language-code' => 'color' ],
			'lexical_category' => 'Q1',
			'language' => 'Q2',
			'statements' => [],
			'forms' => [],
			'senses' => [],
		];

		try {
			$this->newValidator()->validateAndDeserialize(
				$patchedSerialization,
				$originalLexeme,
				self::newSerialization()
			);
			$this->fail( 'Expected an invalid key error' );
		} catch ( UseCaseError $e ) {
			$this->assertSame( 'patch-result-invalid-key', $e->errorCode );
			$this->assertSame( [ 'path' => '/lemmas', 'key' => 'not-a-valid-language-code' ], $e->context );
		}
	}

	public function testGivenLemmaValueTooLong_throws(): void {
		$originalLexeme = new Lexeme(
			new LexemeId( 'L1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			new ItemId( 'Q1' ),
			new ItemId( 'Q2' ),
		);

		$patchedSerialization = [
			'id' => 'L1',
			'lemmas' => [ "en" => str_repeat( 'x', 1001 ) ],
			'lexical_category' => 'Q1',
			'language' => 'Q2',
			'statements' => [],
			'forms' => [],
			'senses' => [],
		];

		try {
			$this->newValidator()->validateAndDeserialize(
				$patchedSerialization,
				$originalLexeme,
				self::newSerialization()
			);
			$this->fail( 'Expected a value too long error' );
		} catch ( UseCaseError $e ) {
			$this->assertSame( 'patch-result-value-too-long', $e->errorCode );
			$this->assertSame( [ 'path' => '/lemmas/en', 'limit' => 1000 ], $e->context );
		}
	}

	public static function provideIllegalModificationsSenseID(): Generator {
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateSense( new Sense(
			new SenseId( 'L1-S1' ),
			new TermList( [ new Term( 'en', 'a visual property' ) ] ),
		) );

		$originalSerialization = self::newSerialization();
		$originalSerialization['senses'] = [ [
			'id' => 'L1-S1',
			'glosses' => [ 'en' => 'a visual property' ],
		] ];

		$changedExistingSenseId = $originalSerialization;
		$changedExistingSenseId['senses'][0]['id'] = 'L1-S9999';

		yield 'change existing sense ID' => [
			$originalLexeme,
			$changedExistingSenseId,
			UseCaseError::newPatchResultModifiedReadOnlyValue( '/senses/0/id' ),
		];

		$duplicateExistingSenseId = $originalSerialization;
		$duplicateExistingSenseId['senses'][] = $originalSerialization['senses'][0];

		yield 'duplicate existing sense ID' => [
			$originalLexeme,
			$duplicateExistingSenseId,
			UseCaseError::newPatchResultModifiedReadOnlyValue( '/senses/1/id' ),
		];
	}

	public static function provideIllegalModificationsFormID(): Generator {
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateForm( new Form(
			new FormId( 'L1-F1' ),
			new TermList( [ new Term( 'en', 'a form' ) ] ),
			[]
		) );

		$originalSerialization = self::newSerialization();
		$originalSerialization['forms'] = [ [
			'id' => 'L1-F1',
			'representations' => [ 'en' => 'a form' ],
			'grammatical_features' => [],
		] ];

		$changedExistingFormId = $originalSerialization;
		$changedExistingFormId['forms'][0]['id'] = 'L1-F9999';

		yield 'change existing form ID' => [
			$originalLexeme,
			$changedExistingFormId,
			UseCaseError::newPatchResultModifiedReadOnlyValue( '/forms/0/id' ),
		];

		$duplicateExistingFormId = $originalSerialization;
		$duplicateExistingFormId['forms'][] = $originalSerialization['forms'][0];

		yield 'duplicate existing form ID' => [
			$originalLexeme,
			$duplicateExistingFormId,
			UseCaseError::newPatchResultModifiedReadOnlyValue( '/forms/1/id' ),
		];
	}

	/**
	 * @dataProvider provideInvalidItemId
	 */
	public function testGivenInvalidItemId_throwsUseCaseError(
		string $field,
		mixed $value
	): void {
		$originalSerialization = self::newSerialization();
		$patchedSerialization = array_merge( $originalSerialization, [ $field => $value ] );
		try {
			$this->newValidator()->validateAndDeserialize(
				$patchedSerialization,
				self::newOriginalLexeme(),
				$originalSerialization
			);
			$this->fail( 'Expected UseCaseError to be thrown' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals( UseCaseError::newPatchResultInvalidValue( $value, "/$field" ), $e );
		}
	}

	public static function provideInvalidItemId(): iterable {
		foreach ( [ 'lexical_category', 'language' ] as $field ) {
			yield "$field: int" => [ $field, 42 ];
			yield "$field: array" => [ $field, [ 'Q1' ] ];
			yield "$field: empty string" => [ $field, '' ];
			yield "$field: not an id" => [ $field, 'potato' ];
			yield "$field: property id" => [ $field, 'P123' ];
			yield "$field: lexeme id" => [ $field, 'L1' ];
		}
	}

	public function testGivenValidStatements_returnsLexemeWithPatchedStatements(): void {
		$keptStatement = new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ), guid: 'L1$kept' );
		$removedStatement = new Statement(
			new PropertyNoValueSnak( new NumericPropertyId( 'P2' ) ),
			guid: 'L1$removed'
		);
		$addedStatement = new Statement( new PropertySomeValueSnak( new NumericPropertyId( 'P3' ) ) );
		$originalLexeme = new Lexeme(
			new LexemeId( 'L1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			new ItemId( 'Q1' ),
			new ItemId( 'Q2' ),
			new StatementList( $keptStatement, $removedStatement ),
		);
		$originalSerialization = [ 'statements' => [
			'P1' => [ [ 'id' => 'L1$kept' ] ],
			'P2' => [ [ 'id' => 'L1$removed' ] ],
		] ];
		$patchedStatementsSerialization = [
			'P1' => [ [ 'id' => 'L1$kept' ] ],
			'P3' => [ [ 'property' => [ 'id' => 'P3' ] ] ],
		];

		$statementsValidator = $this->createMock( StatementsValidator::class );
		$statementsValidator->expects( $this->once() )
			->method( 'validateModifiedStatements' )
			->with(
				$originalSerialization['statements'],
				$originalLexeme->getStatements(),
				$patchedStatementsSerialization,
				'/statements'
			)
			->willReturn( null );
		$statementsValidator->method( 'getValidatedStatements' )
			->willReturn( new StatementList( $keptStatement, $addedStatement ) );

		$patchedLexeme = $this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
			[
				'lemmas' => [ 'en' => 'color' ],
				'lexical_category' => 'Q1',
				'language' => 'Q2',
				'statements' => $patchedStatementsSerialization,
			],
			$originalLexeme,
			$originalSerialization
		);

		$this->assertEquals( new StatementList( $keptStatement, $addedStatement ), $patchedLexeme->getStatements() );
		$this->assertEquals( new StatementList( $keptStatement, $removedStatement ), $originalLexeme->getStatements() );
	}

	public function testGivenStatementsNotAnArray_throws(): void {
		try {
			$this->newValidator()->validateAndDeserialize(
				[
					'lemmas' => [ 'en' => 'color' ],
					'lexical_category' => 'Q1',
					'language' => 'Q2',
					'statements' => 'potato',
				],
				new Lexeme( new LexemeId( 'L1' ), null, new ItemId( 'Q1' ), new ItemId( 'Q2' ) ),
				self::newSerialization()
			);
			$this->fail( 'Expected an invalid value error' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals( UseCaseError::newPatchResultInvalidValue( 'potato', '/statements' ), $e );
		}
	}

	/**
	 * @dataProvider provideStatementsValidationErrors
	 */
	public function testGivenStatementsValidationError_throws(
		ValidationError $validationError,
		UseCaseError $expectedError
	): void {
		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'validateModifiedStatements' )->willReturn( $validationError );

		try {
			$this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
				[
					'lemmas' => [ 'en' => 'color' ],
					'lexical_category' => 'Q1',
					'language' => 'Q2',
					'statements' => [ 'P1' => [ [ 'some' => 'statement' ] ] ],
				],
				new Lexeme( new LexemeId( 'L1' ), null, new ItemId( 'Q1' ), new ItemId( 'Q2' ) ),
				self::newSerialization()
			);
			$this->fail( 'Expected a UseCaseError' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals( $expectedError, $e );
		}
	}

	public static function provideStatementsValidationErrors(): Generator {
		foreach ( [
			StatementsValidator::CODE_STATEMENTS_NOT_ASSOCIATIVE,
			StatementsValidator::CODE_STATEMENT_GROUP_NOT_SEQUENTIAL,
			StatementsValidator::CODE_STATEMENT_NOT_ARRAY,
		] as $code ) {
			yield $code => [
				new ValidationError( $code, [
					StatementsValidator::CONTEXT_PATH => '/statements/P1',
					StatementsValidator::CONTEXT_VALUE => 'potato',
				] ),
				UseCaseError::newPatchResultInvalidValue( 'potato', '/statements/P1' ),
			];
		}

		yield 'property id mismatch' => [
			new ValidationError( StatementsValidator::CODE_PROPERTY_ID_MISMATCH, [
				StatementsValidator::CONTEXT_PATH => '/statements/P1/0/property/id',
				StatementsValidator::CONTEXT_PROPERTY_ID_KEY => 'P1',
				StatementsValidator::CONTEXT_PROPERTY_ID_VALUE => 'P2',
			] ),
			UseCaseError::newPatchedStatementGroupPropertyIdMismatch( '/statements/P1/0/property/id', 'P1', 'P2' ),
		];

		foreach ( [ StatementValidator::CODE_INVALID_FIELD, StatementValidator::CODE_INVALID_FIELD_TYPE ] as $code ) {
			yield $code => [
				new ValidationError( $code, [
					StatementValidator::CONTEXT_PATH => '/statements/P1/0/rank',
					StatementValidator::CONTEXT_VALUE => 'potato',
				] ),
				UseCaseError::newPatchResultInvalidValue( 'potato', '/statements/P1/0/rank' ),
			];
		}

		yield 'missing field' => [
			new ValidationError( StatementValidator::CODE_MISSING_FIELD, [
				StatementValidator::CONTEXT_PATH => '/statements/P1/0',
				StatementValidator::CONTEXT_FIELD => 'property',
			] ),
			UseCaseError::newMissingFieldInPatchResult( '/statements/P1/0', 'property' ),
		];

		yield 'property not found' => [
			new ValidationError( StatementValidator::CODE_PROPERTY_NOT_FOUND, [
				StatementValidator::CONTEXT_PATH => '/statements/P999/0/property/id',
				StatementValidator::CONTEXT_VALUE => 'P999',
			] ),
			UseCaseError::newPatchResultReferencedResourceNotFound( '/statements/P999/0/property/id', 'P999' ),
		];

		yield 'modified read-only statement field' => [
			new ValidationError( 'statements-validator-code-modified-read-only-value', [
				StatementsValidator::CONTEXT_PATH => '/statements/P1/0/id',
			] ),
			UseCaseError::newPatchResultModifiedReadOnlyValue( '/statements/P1/0/id' ),
		];
	}

	/**
	 * @dataProvider provideModifiedStatementIds
	 */
	public function testGivenModifiedStatementIdOrProperty_throws(
		array $patchedStatementsSerialization,
		StatementList $validatedStatements,
		string $expectedPath
	): void {
		$originalStatement = new Statement(
			new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ),
			guid: 'L1$original'
		);
		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'getValidatedStatements' )->willReturn( $validatedStatements );

		try {
			$this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
				[
					'lemmas' => [ 'en' => 'color' ],
					'lexical_category' => 'Q1',
					'language' => 'Q2',
					'statements' => $patchedStatementsSerialization,
				],
				new Lexeme(
					new LexemeId( 'L1' ),
					new TermList( [ new Term( 'en', 'color' ) ] ),
					new ItemId( 'Q1' ),
					new ItemId( 'Q2' ),
					new StatementList( $originalStatement ),
				),
				[ 'statements' => [ 'P1' => [ [ 'id' => 'L1$original' ] ] ] ]
			);
			$this->fail( 'Expected a modified read-only value error' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals( UseCaseError::newPatchResultModifiedReadOnlyValue( $expectedPath ), $e );
		}
	}

	public static function provideModifiedStatementIds(): Generator {
		$p1 = new NumericPropertyId( 'P1' );

		yield 'new statement with an id' => [
			[ 'P1' => [ [ 'id' => 'L1$original' ], [ 'id' => 'L1$made-up' ] ] ],
			new StatementList(
				new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1$original' ),
				new Statement( new PropertySomeValueSnak( $p1 ), guid: 'L1$made-up' ),
			),
			'/statements/P1/1/id',
		];

		yield 'duplicate statement id' => [
			[ 'P1' => [ [ 'id' => 'L1$original' ], [ 'id' => 'L1$original' ] ] ],
			new StatementList(
				new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1$original' ),
				new Statement( new PropertySomeValueSnak( $p1 ), guid: 'L1$original' ),
			),
			'/statements/P1/0/id',
		];

		yield 'statement property changed' => [
			[ 'P2' => [ [ 'id' => 'L1$original' ] ] ],
			new StatementList(
				new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P2' ) ), guid: 'L1$original' ),
			),
			'/statements/P2/0/property/id',
		];
	}

	public function testGivenPatchedSenses_appliesGlossAndStatementChangesToExistingSenses(): void {
		$keptStatement = new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ), guid: 'L1-S1$kept' );
		$addedStatement = new Statement( new PropertySomeValueSnak( new NumericPropertyId( 'P2' ) ) );
		$untouchedSense = new Sense( new SenseId( 'L1-S2' ), new TermList( [ new Term( 'en', 'shade' ) ] ) );
		$originalLexeme = new Lexeme(
			new LexemeId( 'L1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			new ItemId( 'Q1' ),
			new ItemId( 'Q2' ),
			nextSenseId: 3,
			senses: new SenseSet( [
				new Sense(
					new SenseId( 'L1-S1' ),
					new TermList( [ new Term( 'en', 'hue' ) ] ),
					new StatementList( $keptStatement )
				),
				$untouchedSense,
			] ),
		);
		$originalSenseStatements = [ 'P1' => [ [ 'id' => 'L1-S1$kept' ] ] ];
		$patchedSenseStatements = [
			'P1' => [ [ 'id' => 'L1-S1$kept' ] ],
			'P2' => [ [ 'property' => [ 'id' => 'P2' ] ] ],
		];

		$statementsValidator = $this->createMock( StatementsValidator::class );
		$statementsValidator->expects( $this->exactly( 3 ) )
			->method( 'validateModifiedStatements' )
			->willReturnCallback( function ( ...$args ) use ( $originalSenseStatements, $patchedSenseStatements ) {
				if ( $args[3] === '/senses/0/statements' ) {
					$this->assertSame( $originalSenseStatements, $args[0] );
					$this->assertEquals( new StatementList( new Statement(
						new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ),
						guid: 'L1-S1$kept'
					) ), $args[1] );
					$this->assertSame( $patchedSenseStatements, $args[2] );
				}
				return null;
			} );
		$statementsValidator->method( 'getValidatedStatements' )->willReturnOnConsecutiveCalls(
			new StatementList(),
			new StatementList( $keptStatement, $addedStatement ),
			new StatementList()
		);

		$patchedLexeme = $this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
			[
				'lemmas' => [ 'en' => 'color' ],
				'lexical_category' => 'Q1',
				'language' => 'Q2',
				'senses' => [
					[
						'id' => 'L1-S1',
						'glosses' => [ 'en' => 'tint', 'en-gb' => 'tint' ],
						'statements' => $patchedSenseStatements,
					],
					[ 'id' => 'L1-S2', 'glosses' => [ 'en' => 'shade' ], 'statements' => [] ],
				],
			],
			$originalLexeme,
			[
				'statements' => [],
				'senses' => [
					[ 'id' => 'L1-S1', 'glosses' => [ 'en' => 'hue' ], 'statements' => $originalSenseStatements ],
					[ 'id' => 'L1-S2', 'glosses' => [ 'en' => 'shade' ], 'statements' => [] ],
				],
			]
		);

		$this->assertEquals(
			[
				new Sense(
					new SenseId( 'L1-S1' ),
					new TermList( [ new Term( 'en', 'tint' ), new Term( 'en-gb', 'tint' ) ] ),
					new StatementList( $keptStatement, $addedStatement )
				),
				$untouchedSense,
			],
			$patchedLexeme->getSenses()->toArray()
		);
		$this->assertEquals(
			new TermList( [ new Term( 'en', 'hue' ) ] ),
			$originalLexeme->getSense( new SenseId( 'L1-S1' ) )->getGlosses()
		);
	}

	public function testGivenPatchedSenses_keepsValidatedLemmasAndLexemeStatements(): void {
		$lexemeStatement = new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ), guid: 'L1$s' );
		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'getValidatedStatements' )->willReturnOnConsecutiveCalls(
			new StatementList( $lexemeStatement ),
			new StatementList()
		);

		$patchedLexeme = $this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
			[
				'lemmas' => [ 'en' => 'colour' ],
				'lexical_category' => 'Q1',
				'language' => 'Q2',
				'statements' => [ 'P1' => [ [ 'id' => 'L1$s' ] ] ],
				'senses' => [ [ 'id' => 'L1-S1', 'glosses' => [ 'en' => 'hue' ] ] ],
			],
			new Lexeme(
				new LexemeId( 'L1' ),
				new TermList( [ new Term( 'en', 'color' ) ] ),
				new ItemId( 'Q1' ),
				new ItemId( 'Q2' ),
				new StatementList( $lexemeStatement ),
				nextSenseId: 2,
				senses: new SenseSet( [
					new Sense( new SenseId( 'L1-S1' ), new TermList( [ new Term( 'en', 'tint' ) ] ) ),
				] ),
			),
			[ 'statements' => [ 'P1' => [ [ 'id' => 'L1$s' ] ] ], 'senses' => [] ]
		);

		$this->assertEquals( new TermList( [ new Term( 'en', 'colour' ) ] ), $patchedLexeme->getLemmas() );
		$this->assertEquals( new StatementList( $lexemeStatement ), $patchedLexeme->getStatements() );
	}

	public function testGivenNewSenses_addsSensesWithNextSenseIds(): void {
		$existingSense = new Sense(
			new SenseId( 'L1-S1' ),
			new TermList( [ new Term( 'en', 'a visual property' ) ] )
		);

		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateSense( $existingSense );

		$existingSenseSerialization = [
			'id' => 'L1-S1',
			'glosses' => [ 'en' => 'a visual property' ],
			'statements' => [],
		];
		$originalSerialization = [ ...self::newSerialization(), 'senses' => [ $existingSenseSerialization ] ];

		$newSense1 = [ 'glosses' => [ 'en' => 'hue' ] ];
		$newSense2 = [ 'glosses' => [ 'en' => 'some 3rd sense' ] ];
		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			[
				...$originalSerialization,
				'senses' => [ $existingSenseSerialization, $newSense1, $newSense2 ],
			],
			$originalLexeme,
			$originalSerialization,
		);

		$expectedSenseIds = [
			new SenseId( 'L1-S1' ),
			new SenseId( 'L1-S5' ),
			new SenseId( 'L1-S6' ),
		];
		$this->assertEquals(
			$expectedSenseIds,
			array_map(
				static fn ( Sense $s ) => $s->getId()->getSerialization(),
				$patchedLexeme->getSenses()->toArray(),
			),
		);
		$this->assertEquals( $existingSense, $patchedLexeme->getSense( $expectedSenseIds[0] ) );

		$addedSense1 = $patchedLexeme->getSense( $expectedSenseIds[1] );
		$this->assertSame( $newSense1['glosses'], $addedSense1->getGlosses()->toTextArray() );
		$addedSense2 = $patchedLexeme->getSense( $expectedSenseIds[2] );
		$this->assertSame( $newSense2['glosses'], $addedSense2->getGlosses()->toTextArray() );

		$this->assertSame( 7, $patchedLexeme->getNextSenseId() );
	}

	public function testGivenReplacesSense_usesNewSenseId(): void {
		$existingSense = new Sense(
			new SenseId( 'L1-S1' ),
			new TermList( [ new Term( 'en', 'a visual property' ) ] )
		);

		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateSense( $existingSense );

		$originalSerialization = [
			...self::newSerialization(),
			'senses' => [ [
				'id' => 'L1-S1',
				'glosses' => [ 'en' => 'a visual property' ],
				'statements' => [],
			] ],
		];

		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			[ ...$originalSerialization, 'senses' => [ [ 'glosses' => [ 'en' => 'hue' ] ] ] ],
			$originalLexeme,
			$originalSerialization,
		);

		$senses = $patchedLexeme->getSenses()->toArray();
		$this->assertCount( 1, $senses );
		$this->assertSame( 'L1-S5', $senses[0]->getId()->getSerialization() );
		$this->assertEquals( 6, $patchedLexeme->getNextSenseId() );
	}

	public function testGivenAddedSense_ignoresSenseStatementId(): void {
		$senseStatement = new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ) );
		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'getValidatedStatements' )->willReturnOnConsecutiveCalls(
			new StatementList(),
			new StatementList( $senseStatement )
		);

		$patchedLexeme = $this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
			[
				'lemmas' => [ 'en' => 'colour' ],
				'lexical_category' => 'Q1',
				'language' => 'Q2',
				'senses' => [
					[
						'glosses' => [ 'en' => 'hue' ],
						'statements' => [ 'P1' => [ 'id' => 'L1-S1$s' ] ],
					],
				],
			],
			new Lexeme(
				new LexemeId( 'L1' ),
				new TermList( [ new Term( 'en', 'color' ) ] ),
				new ItemId( 'Q1' ),
				new ItemId( 'Q2' )
			),
			[
				'id' => 'L1',
				'lemmas' => [ 'en' => 'colour' ],
				'lexical_category' => 'Q1',
				'language' => 'Q2',
				'statements' => [],
			],

		);

		$this->assertEquals( new TermList( [ new Term( 'en', 'colour' ) ] ), $patchedLexeme->getLemmas() );
		$this->assertEquals(
			new StatementList( $senseStatement ),
			$patchedLexeme->getSense( new SenseId( 'L1-S1' ) )->getStatements()
		);
	}

	public function testGivenSenseRemovedFromPatchResult_removesSense(): void {
		$keptSense = NewSense::havingId( 'S1' )
			->withGloss( 'en', 'hue' )
			->andLexeme( 'L1' )
			->build();
		$originalLexeme = NewLexeme::create()
			->withId( 'L1' )
			->withSense( $keptSense )
			->withSense( NewSense::havingId( 'S2' )->withGloss( 'en', 'shade' ) )
			->build();
		$originalLexemeSerialization = [
			'lemmas' => [ 'en' => 'color' ],
			'lexical_category' => 'Q1',
			'language' => 'Q2',
			'statements' => [],
			'senses' => [
				[ 'id' => 'L1-S1', 'glosses' => [ 'en' => 'hue' ], 'statements' => [] ],
				[ 'id' => 'L1-S2', 'glosses' => [ 'en' => 'shade' ], 'statements' => [] ],
			],
		];

		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			[
				...$originalLexemeSerialization,
				'senses' => [ [ 'id' => 'L1-S1', 'glosses' => [ 'en' => 'hue' ] ] ],
			],
			$originalLexeme,
			$originalLexemeSerialization,
		);

		$this->assertEquals( [ $keptSense ], $patchedLexeme->getSenses()->toArray() );
		$this->assertSame( 3, $patchedLexeme->getNextSenseId() );
	}

	public function testRemovingAllSenses(): void {
		$originalLexeme = NewLexeme::create()
			->withId( 'L1' )
			->withSense( NewSense::havingId( 'S1' ) )
			->build();
		$originalLexemeSerialization = [
			'lemmas' => [ 'en' => 'color' ],
			'lexical_category' => 'Q1',
			'language' => 'Q2',
			'statements' => [],
			'senses' => [ [ 'id' => 'L1-S1', 'glosses' => [ 'en' => 'hue' ], 'statements' => [] ] ],
		];

		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			[ ...$originalLexemeSerialization, 'senses' => [] ],
			$originalLexeme,
			$originalLexemeSerialization,
		);

		$this->assertTrue( $patchedLexeme->getSenses()->isEmpty() );
		$this->assertSame( 2, $patchedLexeme->getNextSenseId() );
	}

	/**
	 * @dataProvider provideInvalidSenses
	 */
	public function testGivenInvalidSenses_throws( mixed $patchedSenses, UseCaseError $expectedError ): void {
		try {
			$this->newValidator()->validateAndDeserialize(
				[ ...self::newSerialization(), 'senses' => $patchedSenses ],
				self::newOriginalLexeme(),
				self::newSerialization()
			);
			$this->fail( 'Expected a UseCaseError' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals( $expectedError, $e );
		}
	}

	public static function provideInvalidSenses(): Generator {
		yield 'senses not an array' => [
			'potato',
			UseCaseError::newPatchResultInvalidValue( 'potato', '/senses' ),
		];
		yield 'senses not a list' => [
			[ 'foo' => [ 'glosses' => [ 'en' => 'hue' ] ] ],
			UseCaseError::newPatchResultInvalidValue( [ 'foo' => [ 'glosses' => [ 'en' => 'hue' ] ] ], '/senses' ),
		];
		yield 'sense not an array' => [
			[ 'potato' ],
			UseCaseError::newPatchResultInvalidValue( 'potato', '/senses/0' ),
		];
		yield 'missing glosses' => [
			[ [ 'statements' => [] ] ],
			UseCaseError::newMissingFieldInPatchResult( '/senses/0', 'glosses' ),
		];
		yield 'glosses not an object' => [
			[ [ 'glosses' => [ 'hue' ] ] ],
			UseCaseError::newPatchResultInvalidValue( [ 'hue' ], '/senses/0/glosses' ),
		];
		yield 'invalid gloss language' => [
			[ [ 'glosses' => [ 'en' => 'hue' ] ], [ 'glosses' => [ 'xyz' => 'hue' ] ] ],
			UseCaseError::newPatchResultInvalidKey( '/senses/1/glosses', 'xyz' ),
		];
		yield 'empty gloss' => [
			[ [ 'glosses' => [ 'en' => '' ] ] ],
			UseCaseError::newPatchResultInvalidValue( '', '/senses/0/glosses/en' ),
		];
		yield 'gloss too long' => [
			[ [ 'glosses' => [ 'en' => str_repeat( 'x', 1001 ) ] ] ],
			UseCaseError::newPatchResultValueTooLong( '/senses/0/glosses/en', 1000 ),
		];
		yield 'sense statements not an array' => [
			[ [ 'glosses' => [ 'en' => 'hue' ], 'statements' => 'potato' ] ],
			UseCaseError::newPatchResultInvalidValue( 'potato', '/senses/0/statements' ),
		];
	}

	public function testGivenSenseStatementsValidationError_throwsWithSensePath(): void {
		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'getValidatedStatements' )->willReturn( new StatementList() );
		$statementsValidator->method( 'validateNewStatements' )->willReturnCallback(
			static fn ( $serialization, $path ) =>
				$path === '/senses/0/statements' ?
					new ValidationError( StatementValidator::CODE_PROPERTY_NOT_FOUND, [
						StatementValidator::CONTEXT_PATH => "$path/P9999/0/property/id",
						StatementValidator::CONTEXT_VALUE => 'P9999',
					] ) :
					null
		);

		try {
			$this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
				[
					...self::newSerialization(),
					'senses' => [ [ 'glosses' => [ 'en' => 'hue' ], 'statements' => [ 'P9999' => [ [] ] ] ] ],
				],
				self::newOriginalLexeme(),
				self::newSerialization()
			);
			$this->fail( 'Expected a UseCaseError' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals(
				UseCaseError::newPatchResultReferencedResourceNotFound(
					'/senses/0/statements/P9999/0/property/id',
					'P9999'
				),
				$e
			);
		}
	}

	/**
	 * @dataProvider provideModifiedSenseStatementIds
	 */
	public function testGivenModifiedSenseStatementIdOrProperty_throws(
		array $patchedSenses,
		StatementList $validatedSenseStatements,
		string $expectedPath
	): void {
		$p1 = new NumericPropertyId( 'P1' );
		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'getValidatedStatements' )->willReturnOnConsecutiveCalls(
			new StatementList( new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1$lexeme-statement' ) ),
			$validatedSenseStatements
		);

		try {
			$this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
				[
					...self::newSerialization(),
					'statements' => [ 'P1' => [ [ 'id' => 'L1$lexeme-statement' ] ] ],
					'senses' => $patchedSenses,
				],
				new Lexeme(
					new LexemeId( 'L1' ),
					new TermList( [ new Term( 'en', 'color' ) ] ),
					new ItemId( 'Q1' ),
					new ItemId( 'Q2' ),
					new StatementList( new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1$lexeme-statement' ) ),
					nextSenseId: 2,
					senses: new SenseSet( [
						new Sense(
							new SenseId( 'L1-S1' ),
							new TermList( [ new Term( 'en', 'hue' ) ] ),
							new StatementList( new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1-S1$original' ) )
						),
					] ),
				),
				[
					'statements' => [ 'P1' => [ [ 'id' => 'L1$lexeme-statement' ] ] ],
					'senses' => [ [ 'id' => 'L1-S1', 'statements' => [ 'P1' => [ [ 'id' => 'L1-S1$original' ] ] ] ] ],
				]
			);
			$this->fail( 'Expected a modified read-only value error' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals( UseCaseError::newPatchResultModifiedReadOnlyValue( $expectedPath ), $e );
		}
	}

	public static function provideModifiedSenseStatementIds(): Generator {
		$p1 = new NumericPropertyId( 'P1' );
		$original = new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1-S1$original' );

		yield 'new sense statement with an id' => [
			[ [
				'id' => 'L1-S1',
				'glosses' => [ 'en' => 'hue' ],
				'statements' => [ 'P1' => [ [ 'id' => 'L1-S1$original' ], [ 'id' => 'L1-S1$made-up' ] ] ],
			] ],
			new StatementList( $original, new Statement( new PropertySomeValueSnak( $p1 ), guid: 'L1-S1$made-up' ) ),
			'/senses/0/statements/P1/1/id',
		];

		yield 'lexeme statement id moved into a sense' => [
			[ [
				'id' => 'L1-S1',
				'glosses' => [ 'en' => 'hue' ],
				'statements' => [ 'P1' => [ [ 'id' => 'L1-S1$original' ], [ 'id' => 'L1$lexeme-statement' ] ] ],
			] ],
			new StatementList(
				$original,
				new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1$lexeme-statement' )
			),
			'/senses/0/statements/P1/1/id',
		];

		yield 'duplicate sense statement id' => [
			[ [
				'id' => 'L1-S1',
				'glosses' => [ 'en' => 'hue' ],
				'statements' => [ 'P1' => [ [ 'id' => 'L1-S1$original' ], [ 'id' => 'L1-S1$original' ] ] ],
			] ],
			new StatementList( $original, $original ),
			'/senses/0/statements/P1/0/id',
		];

		yield 'sense statement property changed' => [
			[ [
				'id' => 'L1-S1',
				'glosses' => [ 'en' => 'hue' ],
				'statements' => [ 'P2' => [ [ 'id' => 'L1-S1$original' ] ] ],
			] ],
			new StatementList(
				new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P2' ) ), guid: 'L1-S1$original' )
			),
			'/senses/0/statements/P2/0/property/id',
		];
	}

	public function testGivenPatchedForms_appliesRepresentationGrammaticalStatementChangesToExistingForms(): void {
		$keptStatement = new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ), guid: 'L1-F1$kept' );
		$addedStatement = new Statement( new PropertySomeValueSnak( new NumericPropertyId( 'P2' ) ) );
		$untouchedForm = new Form(
			new FormId( 'L1-F2' ),
			new TermList( [ new Term( 'en', 'colors' ) ] ),
			[]
		);
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateForm( new Form(
			new FormId( 'L1-F1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			[ new ItemId( 'Q1' ) ],
			new StatementList( $keptStatement )
		) );
		$originalLexeme->addOrUpdateForm( $untouchedForm );

		$originalFormStatements = [ 'P1' => [ [ 'id' => 'L1-F1$kept' ] ] ];
		$patchedFormStatements = [
		'P1' => [ [ 'id' => 'L1-F1$kept' ] ],
		'P2' => [ [ 'property' => [ 'id' => 'P2' ] ] ],
		];

		$statementsValidator = $this->createMock( StatementsValidator::class );
		$statementsValidator->expects( $this->exactly( 3 ) )
		->method( 'validateModifiedStatements' )
		->willReturnCallback( function ( ...$args ) use ( $originalFormStatements, $patchedFormStatements ) {
			if ( $args[3] === '/forms/0/statements' ) {
				$this->assertSame( $originalFormStatements, $args[0] );
				$this->assertEquals( new StatementList( new Statement(
					new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ),
					guid: 'L1-F1$kept'
				) ), $args[1] );
				$this->assertSame( $patchedFormStatements, $args[2] );
			}
			return null;
		} );
		$statementsValidator->method( 'getValidatedStatements' )->willReturnOnConsecutiveCalls(
			new StatementList(),
			new StatementList( $keptStatement, $addedStatement ),
			new StatementList()
		);

		$patchedLexeme = $this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
			[
			...self::newSerialization(),
			'forms' => [
				[
					'id' => 'L1-F1',
					'representations' => [ 'en' => 'colour', 'en-gb' => 'colour' ],
					'grammatical_features' => [ 'Q2' ],
					'statements' => $patchedFormStatements,
				],
				[
					'id' => 'L1-F2',
					'representations' => [ 'en' => 'colors' ],
					'grammatical_features' => [],
					'statements' => [],
				],
			],
			],
			$originalLexeme,
			[
			...self::newSerialization(),
			'forms' => [
				[
					'id' => 'L1-F1',
					'representations' => [ 'en' => 'color' ],
					'grammatical_features' => [ 'Q1' ],
					'statements' => $originalFormStatements,
				],
				[
					'id' => 'L1-F2',
					'representations' => [ 'en' => 'colors' ],
					'grammatical_features' => [],
					'statements' => [],
				],
			],
			]
		);

		$this->assertEquals(
			[
			new Form(
				new FormId( 'L1-F1' ),
				new TermList( [ new Term( 'en', 'colour' ), new Term( 'en-gb', 'colour' ) ] ),
				[ new ItemId( 'Q2' ) ],
				new StatementList( $keptStatement, $addedStatement )
			),
			$untouchedForm,
			],
			$patchedLexeme->getForms()->toArray()
		);
		$this->assertEquals(
			new TermList( [ new Term( 'en', 'color' ) ] ),
			$originalLexeme->getForm( new FormId( 'L1-F1' ) )->getRepresentations()
		);
		$this->assertEquals(
			[ new ItemId( 'Q1' ) ],
			$originalLexeme->getForm( new FormId( 'L1-F1' ) )->getGrammaticalFeatures()
		);
	}

	public function testGivenPatchedForms_keepsValidatedLemmasAndLexemeStatements(): void {
		$lexemeStatement = new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ), guid: 'L1$s' );
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->getStatements()->addStatement( $lexemeStatement );

		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'getValidatedStatements' )->willReturnOnConsecutiveCalls(
			new StatementList( $lexemeStatement ),
			new StatementList()
		);

		$originalSerialization = [
			...self::newSerialization(),
			'statements' => [ 'P1' => [ [ 'id' => 'L1$s' ] ] ],
		];

		$patchedLexeme = $this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
			[
				...$originalSerialization,
				'lemmas' => [ 'en' => 'colour' ],
				'forms' => [ [ 'representations' => [ 'en' => 'colour' ] ] ],
			],
			$originalLexeme,
			$originalSerialization
		);

		$this->assertEquals( new TermList( [ new Term( 'en', 'colour' ) ] ), $patchedLexeme->getLemmas() );
		$this->assertEquals( new StatementList( $lexemeStatement ), $patchedLexeme->getStatements() );
	}

	public function testGivenFormRemovedFromPatchResult_removesForm(): void {
		$keptForm = new Form(
			new FormId( 'L1-F1' ),
			new TermList( [ new Term( 'en', 'colour' ) ] ),
			[ new ItemId( 'Q1' ) ]
		);
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateForm( $keptForm );
		$originalLexeme->addOrUpdateForm( new Form(
			new FormId( 'L1-F2' ),
			new TermList( [ new Term( 'en', 'colours' ) ] ),
			[]
		) );

		$originalSerialization = [
			...self::newSerialization(),
			'forms' => [
				[
					'id' => 'L1-F1',
					'representations' => [ 'en' => 'colour' ],
					'grammatical_features' => [ 'Q1' ],
					'statements' => [],
				],
				[
					'id' => 'L1-F2',
					'representations' => [ 'en' => 'colours' ],
					'grammatical_features' => [],
					'statements' => [],
				],
			],
		];

		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			[
				...$originalSerialization,
				'forms' => [ $originalSerialization[ 'forms' ][ 0 ] ],
			],
			$originalLexeme,
			$originalSerialization
		);

		$this->assertEquals( [ $keptForm ], $patchedLexeme->getForms()->toArray() );
		$this->assertSame( 7, $patchedLexeme->getNextFormId() );
	}

	public function testRemovingAllForms(): void {
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateForm( new Form(
			new FormId( 'L1-F1' ),
			new TermList( [ new Term( 'en', 'colour' ) ] ),
			[]
		) );

		$originalSerialization = [
			...self::newSerialization(),
			'forms' => [
				[
					'id' => 'L1-F1',
					'representations' => [ 'en' => 'colour' ],
					'grammatical_features' => [],
					'statements' => [],
				],
			],
		];

		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			[ ...$originalSerialization, 'forms' => [] ],
			$originalLexeme,
			$originalSerialization
		);

		$this->assertTrue( $patchedLexeme->getForms()->isEmpty() );
		$this->assertSame( 7, $patchedLexeme->getNextFormId() );
	}

	public function testGivenNewForms_addsFormsWithNextFormIds(): void {
		$existingForm = new Form(
			new FormId( 'L1-F1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			[],
		);
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateForm( $existingForm );

		$existingFormSerialization = [
			'id' => 'L1-F1',
			'representations' => [ 'en' => 'color' ],
			'grammatical_features' => [],
			'statements' => [],
		];
		$originalSerialization = [ ...self::newSerialization(), 'forms' => [ $existingFormSerialization ] ];

		$newForm1 = [
			'representations' => [ 'en' => 'colour', 'en-gb' => 'colour' ],
			'grammatical_features' => [ 'Q1' ],
		];
		$newForm2 = [ 'representations' => [ 'en' => 'colours' ] ];
		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			[
				...$originalSerialization,
				'forms' => [ $newForm1, $existingFormSerialization, $newForm2 ],
			],
			$originalLexeme,
			$originalSerialization,
		);

		$expectedFormIds = [
			new FormId( 'L1-F1' ),
			new FormId( 'L1-F7' ),
			new FormId( 'L1-F8' ),
		];
		$this->assertEquals(
			$expectedFormIds,
			array_map(
				static fn ( Form $f ) => $f->getId()->getSerialization(),
				$patchedLexeme->getForms()->toArray(),
			),
		);
		$this->assertEquals( $existingForm, $patchedLexeme->getForm( $expectedFormIds[0] ) );

		$addedForm1 = $patchedLexeme->getForm( $expectedFormIds[1] );
		$this->assertSame( $newForm1['representations'], $addedForm1->getRepresentations()->toTextArray() );
		$this->assertEquals( $newForm1['grammatical_features'], $addedForm1->getGrammaticalFeatures() );

		$addedForm2 = $patchedLexeme->getForm( $expectedFormIds[2] );
		$this->assertSame( $newForm2['representations'], $addedForm2->getRepresentations()->toTextArray() );
		$this->assertSame( [], $addedForm2->getGrammaticalFeatures() );

		$this->assertSame( 9, $patchedLexeme->getNextFormId() );
	}

	public function testGivenNewFormReplacingRemovedForm_doesNotReuseRemovedFormId(): void {
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->addOrUpdateForm( new Form(
			new FormId( 'L1-F6' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			[],
		) );
		$originalSerialization = [
			...self::newSerialization(),
			'forms' => [ [
				'id' => 'L1-F6',
				'representations' => [ 'en' => 'color' ],
				'grammatical_features' => [],
				'statements' => [],
			] ],
		];

		$patchedLexeme = $this->newValidator()->validateAndDeserialize(
			[ ...$originalSerialization, 'forms' => [ [ 'representations' => [ 'en' => 'colour' ] ] ] ],
			$originalLexeme,
			$originalSerialization,
		);

		$forms = $patchedLexeme->getForms()->toArray();
		$this->assertCount( 1, $forms );
		$this->assertSame( 'L1-F7', $forms[0]->getId()->getSerialization() );
		$this->assertSame( 8, $patchedLexeme->getNextFormId() );
	}

	public function testGivenNewFormWithStatements_addsFormWithValidatedStatements(): void {
		$newFormStatement = new Statement( new PropertySomeValueSnak( new NumericPropertyId( 'P2' ) ) );
		$patchedFormStatements = [ 'P2' => [ [ 'property' => [ 'id' => 'P2' ] ] ] ];

		$statementsValidator = $this->createMock( StatementsValidator::class );
		$statementsValidator->expects( $this->once() )
			->method( 'validateModifiedStatements' )
			->with( $this->anything(), $this->anything(), $this->anything(), '/statements' )
			->willReturn( null );
		$statementsValidator->expects( $this->once() )
			->method( 'validateNewStatements' )
			->with( $patchedFormStatements, '/forms/0/statements' )
			->willReturn( null );
		$statementsValidator->method( 'getValidatedStatements' )->willReturnOnConsecutiveCalls(
			new StatementList(),
			new StatementList( $newFormStatement ),
		);

		$patchedLexeme = $this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
			[ ...self::newSerialization(), 'forms' => [ [
				'representations' => [ 'en' => 'colour' ],
				'statements' => $patchedFormStatements,
			] ] ],
			self::newOriginalLexeme(),
			self::newSerialization(),
		);

		$forms = $patchedLexeme->getForms()->toArray();
		$this->assertCount( 1, $forms );
		$this->assertEquals( new StatementList( $newFormStatement ), $forms[0]->getStatements() );
	}

	/**
	 * @dataProvider provideInvalidForms
	 */
	public function testGivenInvalidForms_throws( mixed $patchedForms, UseCaseError $expectedError ): void {
		try {
			$this->newValidator()->validateAndDeserialize(
				[ ...self::newSerialization(), 'forms' => $patchedForms ],
				self::newOriginalLexeme(),
				self::newSerialization()
			);
			$this->fail( 'Expected a UseCaseError' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals( $expectedError, $e );
		}
	}

	public static function provideInvalidForms(): Generator {
		yield 'forms not an array' => [
			'potato',
			UseCaseError::newPatchResultInvalidValue( 'potato', '/forms' ),
		];
		yield 'form not an array' => [
			[ 'potato' ],
			UseCaseError::newPatchResultInvalidValue( 'potato', '/forms/0' ),
		];
		yield 'forms not a list' => [
			[ 'foo' => [ 'representations' => [ 'en' => 'colours' ] ] ],
			UseCaseError::newPatchResultInvalidValue( [
				'foo' => [ 'representations' => [ 'en' => 'colours' ] ],
			], '/forms' ),
		];
		yield 'missing representations' => [
			[ [ 'grammatical_features' => [] ] ],
			UseCaseError::newMissingFieldInPatchResult( '/forms/0', 'representations' ),
		];
		yield 'representations not an object' => [
			[ [ 'representations' => [ 'color' ] ] ],
			UseCaseError::newPatchResultInvalidValue( [ 'color' ], '/forms/0/representations' ),
		];
		yield 'invalid representation language' => [
			[ [ 'representations' => [ 'xyz' => 'color' ] ] ],
			UseCaseError::newPatchResultInvalidKey( '/forms/0/representations', 'xyz' ),
		];
		yield 'empty representation' => [
			[ [ 'representations' => [ 'en' => '' ] ] ],
			UseCaseError::newPatchResultInvalidValue( '', '/forms/0/representations/en' ),
		];
		yield 'representation too long' => [
			[ [ 'representations' => [ 'en' => str_repeat( 'x', 1001 ) ] ] ],
			UseCaseError::newPatchResultValueTooLong( '/forms/0/representations/en', 1000 ),
		];
		yield 'grammatical features not a list' => [
			[ [ 'representations' => [ 'en' => 'color' ], 'grammatical_features' => [ 'feature' => 'Q1' ] ] ],
			UseCaseError::newPatchResultInvalidValue( [ 'feature' => 'Q1' ], '/forms/0/grammatical_features' ),
		];
		yield 'invalid grammatical feature' => [
			[ [ 'representations' => [ 'en' => 'color' ], 'grammatical_features' => [ 'not-an-item-id' ] ] ],
			UseCaseError::newPatchResultInvalidValue( 'not-an-item-id', '/forms/0/grammatical_features/0' ),
		];
		yield 'form statements not an array' => [
			[ [ 'representations' => [ 'en' => 'color' ], 'statements' => 'potato' ] ],
			UseCaseError::newPatchResultInvalidValue( 'potato', '/forms/0/statements' ),
		];
	}

	public function testGivenFormStatementsValidationError_throwsWithFormPath(): void {
		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'getValidatedStatements' )->willReturn( new StatementList() );
		$statementsValidator->method( 'validateNewStatements' )->willReturnCallback(
			static fn ( $patchedSerialization, $path ) =>
				$path === '/forms/0/statements' ?
					new ValidationError( StatementValidator::CODE_PROPERTY_NOT_FOUND, [
						StatementValidator::CONTEXT_PATH => "$path/P999/0/property/id",
						StatementValidator::CONTEXT_VALUE => 'P999',
					] ) :
					null
		);

		try {
			$this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
				[
					...self::newSerialization(),
					'forms' => [ [
						'representations' => [ 'en' => 'color' ],
						'statements' => [ 'P999' => [ [] ] ],
					] ],
				],
				self::newOriginalLexeme(),
				self::newSerialization()
			);
			$this->fail( 'Expected a UseCaseError' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals(
				UseCaseError::newPatchResultReferencedResourceNotFound(
					'/forms/0/statements/P999/0/property/id',
					'P999'
				),
				$e
			);
		}
	}

	/**
	 * @dataProvider provideModifiedFormStatementIds
	 */
	public function testGivenModifiedFormStatementIdOrProperty_throws(
		array $patchedForms,
		StatementList $validatedFormStatements,
		string $expectedPath
	): void {
		$p1 = new NumericPropertyId( 'P1' );
		$statementsValidator = $this->createStub( StatementsValidator::class );
		$statementsValidator->method( 'getValidatedStatements' )->willReturnOnConsecutiveCalls(
			new StatementList( new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1$lexeme-statement' ) ),
			$validatedFormStatements
		);
		$originalLexeme = self::newOriginalLexeme();
		$originalLexeme->getStatements()->addStatement(
			new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1$lexeme-statement' )
		);
		$originalLexeme->addOrUpdateForm( new Form(
			new FormId( 'L1-F1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			[],
			new StatementList(
				new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1-F1$original' )
			)
		) );

		try {
			$this->newValidator( statementsValidator: $statementsValidator )->validateAndDeserialize(
				[
					...self::newSerialization(),
					'statements' => [ 'P1' => [ [ 'id' => 'L1$lexeme-statement' ] ] ],
					'forms' => $patchedForms,
				],
				$originalLexeme,
				[
					'statements' => [ 'P1' => [ [ 'id' => 'L1$lexeme-statement' ] ] ],
					'forms' => [ [ 'id' => 'L1-F1', 'statements' => [ 'P1' => [ [ 'id' => 'L1-F1$original' ] ] ] ] ],
				]
			);
			$this->fail( 'Expected a modified read-only value error' );
		} catch ( UseCaseError $e ) {
			$this->assertEquals( UseCaseError::newPatchResultModifiedReadOnlyValue( $expectedPath ), $e );
		}
	}

	public static function provideModifiedFormStatementIds(): Generator {
		$p1 = new NumericPropertyId( 'P1' );
		$original = new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1-F1$original' );

		yield 'new form statement with an id' => [
			[ [
				'id' => 'L1-F1',
				'representations' => [ 'en' => 'color' ],
				'statements' => [ 'P1' => [ [ 'id' => 'L1-F1$original' ], [ 'id' => 'L1-F1$made-up' ] ] ],
			] ],
			new StatementList( $original, new Statement( new PropertySomeValueSnak( $p1 ), guid: 'L1-F1$made-up' ) ),
			'/forms/0/statements/P1/1/id',
		];

		yield 'lexeme statement id moved into a form' => [
			[ [
				'id' => 'L1-F1',
				'representations' => [ 'en' => 'color' ],
				'statements' => [ 'P1' => [ [ 'id' => 'L1-F1$original' ], [ 'id' => 'L1$lexeme-statement' ] ] ],
			] ],
			new StatementList(
				$original,
				new Statement( new PropertyNoValueSnak( $p1 ), guid: 'L1$lexeme-statement' )
			),
			'/forms/0/statements/P1/1/id',
		];

		yield 'duplicate form statement id' => [
			[ [
				'id' => 'L1-F1',
				'representations' => [ 'en' => 'color' ],
				'statements' => [ 'P1' => [ [ 'id' => 'L1-F1$original' ], [ 'id' => 'L1-F1$original' ] ] ],
			] ],
			new StatementList( $original, $original ),
			'/forms/0/statements/P1/0/id',
		];

		yield 'form statement property changed' => [
			[ [
				'id' => 'L1-F1',
				'representations' => [ 'en' => 'color' ],
				'statements' => [ 'P2' => [ [ 'id' => 'L1-F1$original' ] ] ],
			] ],
			new StatementList(
				new Statement( new PropertyNoValueSnak( new NumericPropertyId( 'P2' ) ), guid: 'L1-F1$original' )
			),
			'/forms/0/statements/P2/0/property/id',
		];
	}

	private function newValidator(
		?ItemIdValidator $itemIdValidator = null,
		?StatementsValidator $statementsValidator = null
	): PatchedLexemeValidator {
		if ( $itemIdValidator === null ) {
			$itemExistenceChecker = $this->createStub( ItemExistenceChecker::class );
			$itemExistenceChecker->method( 'exists' )->willReturn( true );
			$itemIdValidator = new ItemIdValidator( $itemExistenceChecker );
		}
		if ( $statementsValidator === null ) {
			$statementsValidator = $this->createStub( StatementsValidator::class );
			$statementsValidator->method( 'getValidatedStatements' )->willReturn( new StatementList() );
		}
		return new PatchedLexemeValidator(
			new LexemeTermsValidator(
				new ContentLanguagesLexemeTermLanguageCodeValidator(
					new StaticContentLanguages( self::VALID_LANGUAGE_CODES )
				), LexemeTermValueValidator::MAX_LENGTH
			),
			$itemIdValidator,
			$statementsValidator
		);
	}

	private static function newOriginalLexeme(): Lexeme {
		return new Lexeme(
			new LexemeId( 'L1' ),
			new TermList( [ new Term( 'en', 'color' ) ] ),
			new ItemId( 'Q1' ),
			new ItemId( 'Q2' ),
			nextFormId: 7,
			nextSenseId: 5,
		);
	}

	private static function newSerialization(): array {
		return [
			'id' => 'L1',
			'lemmas' => [ 'en' => 'color' ],
			'lexical_category' => 'Q1',
			'language' => 'Q2',
			'statements' => [],
		];
	}

}
