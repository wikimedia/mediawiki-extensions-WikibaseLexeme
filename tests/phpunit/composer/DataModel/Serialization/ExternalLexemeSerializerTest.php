<?php

namespace Wikibase\Lexeme\Tests\DataModel\Serialization;

use MediaWikiIntegrationTestCase;
use Serializers\Exceptions\SerializationException;
use Serializers\Serializer;
use Wikibase\DataModel\Entity\Item;
use Wikibase\DataModel\Entity\NumericPropertyId;
use Wikibase\DataModel\Snak\PropertyNoValueSnak;
use Wikibase\DataModel\Statement\StatementList;
use Wikibase\DataModel\Term\TermList;
use Wikibase\Lexeme\Domain\Model\Lexeme;
use Wikibase\Lexeme\Serialization\ExternalLexemeSerializer;
use Wikibase\Lexeme\Serialization\StorageLexemeSerializer;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewForm;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewLexeme;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewSense;

/**
 * @covers \Wikibase\Lexeme\Serialization\ExternalLexemeSerializer
 *
 * @license GPL-2.0-or-later
 * @author Amir Sarabadani <ladsgroup@gmail.com>
 */
class ExternalLexemeSerializerTest extends MediaWikiIntegrationTestCase {

	private function newSerializer() {
		$statementListSerializer = $this->createMock( Serializer::class );
		$statementListSerializer->method( 'serialize' )
			->willReturnCallback( static function ( StatementList $statementList ) {
				return implode( '|', $statementList->getPropertyIds() );
			} );

		$termListSerializer = $this->createMock( Serializer::class );
		$termListSerializer->method( 'serialize' )
			->willReturnCallback( static function ( TermList $termList ) {
				return $termList->toTextArray();
			} );

		return new ExternalLexemeSerializer(
			new StorageLexemeSerializer( $termListSerializer, $statementListSerializer )
		);
	}

	public function testIsSerializerFor() {
		$serializer = $this->newSerializer();

		$this->assertTrue( $serializer->isSerializerFor( new Lexeme() ) );
	}

	public static function provideInvalidObjects() {
		return [
			[ null ],
			[ '' ],
			[ [] ],
			[ new Item() ],
		];
	}

	/**
	 * @dataProvider provideInvalidObjects
	 */
	public function testSerializeException( $object ) {
		$serializer = $this->newSerializer();

		$this->expectException( SerializationException::class );
		$serializer->serialize( $object );
	}

	/**
	 * @dataProvider provideInvalidObjects
	 */
	public function testIsNotSerializerFor( $object ) {
		$serializer = $this->newSerializer();

		$this->assertFalse( $serializer->isSerializerFor( $object ) );
	}

	public function testEmptyLexeme_SerializationHasType() {
		$lexeme = NewLexeme::create()->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( 'lexeme', $serialization['type'] );
	}

	public function testLexemeWithLexicalCategory_SerializesLexicalCategory() {
		$lexeme = NewLexeme::create()
			->withLexicalCategory( 'Q1' )
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( 'Q1', $serialization['lexicalCategory'] );
	}

	public function testLexemeWithLanguage_SerializesLanguage() {
		$lexeme = NewLexeme::create()
			->withLanguage( 'Q2' )
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( 'Q2', $serialization['language'] );
	}

	public function testLexemeWithId_SerializesId() {
		$lexeme = NewLexeme::create()
			->withId( 'L1' )
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( 'L1', $serialization['id'] );
	}

	public function testLexemeWithStatements_SerializesStatements() {
		$lexeme = NewLexeme::create()
			->withStatement( new PropertyNoValueSnak( new NumericPropertyId( 'P1' ) ) )
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( 'P1', $serialization['claims'] );
	}

	public function testLexemeWithLemmas_SerializesLemmas() {
		$lexeme = NewLexeme::create()
			->withLemma( 'ja', 'Tokyo' )
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( [ 'ja' => 'Tokyo' ], $serialization['lemmas'] );
	}

	public function testLexemeWithoutForms_LexemeSerializationEmptyArrayAsForms() {
		$lexeme = NewLexeme::create()->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( [], $serialization['forms'] );
	}

	public function testLexemeHasFormWithId_LexemeSerializationHasFormWithThatId() {
		$lexeme = NewLexeme::havingForm(
			NewForm::havingId( 'F1' )
		)->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( 'L1-F1', $serialization['forms'][0]['id'] );
	}

	public function testFormWithRepresentation_SerializesFromRepresentation() {
		$lexeme = NewLexeme::havingForm(
			NewForm::havingRepresentation( 'en', 'some representation' )
		)->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame(
			[ 'en' => 'some representation' ],
			$serialization['forms'][0]['representations']
		);
	}

	public function testSerializesStatementsOnForms() {
		$lexeme = NewLexeme::havingForm(
			NewForm::havingStatement( new PropertyNoValueSnak( new NumericPropertyId( 'P2' ) ) )
		)->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( 'P2', $serialization['forms'][0]['claims'] );
	}

	public function testSerializeGrammaticalFeaturesOnForms() {
		$lexeme = NewLexeme::havingForm(
			NewForm::havingGrammaticalFeature( 'Q1' )
		)->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( [ 'Q1' ], $serialization['forms'][0]['grammaticalFeatures'] );
	}

	public function testSerializeSensesIds() {
		$lexeme = NewLexeme::create()
			->withSense( NewSense::havingId( 'S1' ) )
			->withSense( NewSense::havingId( 'S2' ) )
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertCount( 2, $serialization['senses'] );
		$this->assertSame( 'L1-S1', $serialization['senses'][0]['id'] );
		$this->assertSame( 'L1-S2', $serialization['senses'][1]['id'] );
	}

	public function testSerializeGlossesOnSenses() {
		$lexeme = NewLexeme::create()
			->withSense(
				NewSense::havingId( 'S1' )
					->withGloss( 'en', 'en gloss' )
					->withGloss( 'fr', 'fr gloss' )
			)
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame(
			[ 'en' => 'en gloss', 'fr' => 'fr gloss' ],
			$serialization['senses'][0]['glosses']
		);
	}

	public function testSerializesStatementsOnSenses() {
		$lexeme = NewLexeme::create()
			->withSense(
				NewSense::havingStatement( new NumericPropertyId( 'P2' ) )
			)
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertSame( 'P2', $serialization['senses'][0]['claims'] );
	}

	public function testDoesNotSerializeNextFormId() {
		$lexeme = NewLexeme::create()->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertArrayNotHasKey( 'nextFormId', $serialization );
	}

	public function testSensesKeyExists() {
		$lexeme = NewLexeme::create()
			->withLexicalCategory( 'Q1' )
			->build();

		$serialization = $this->newSerializer()->serialize( $lexeme );

		$this->assertArrayHasKey( 'senses', $serialization );
	}

}
