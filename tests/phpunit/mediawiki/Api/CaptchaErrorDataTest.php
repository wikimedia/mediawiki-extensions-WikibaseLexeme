<?php

declare( strict_types = 1 );

namespace Wikibase\Lexeme\Tests\MediaWiki\Api;

use MediaWiki\Api\ApiUsageException;
use MediaWiki\Api\IApiMessage;
use MediaWiki\Status\Status;
use Wikibase\Lexeme\Tests\MediaWiki\WikibaseLexemeApiTestCase;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewForm;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewLexeme;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewSense;

/**
 * When an edit filter (like ConfirmEdit's CAPTCHA) stops a save, the API error
 * must carry the data of the filter, so that the client can show the CAPTCHA.
 *
 * @covers \Wikibase\Lexeme\MediaWiki\Api\AddForm
 * @covers \Wikibase\Lexeme\MediaWiki\Api\EditFormElements
 * @covers \Wikibase\Lexeme\MediaWiki\Api\RemoveForm
 * @covers \Wikibase\Lexeme\MediaWiki\Api\AddSense
 * @covers \Wikibase\Lexeme\MediaWiki\Api\EditSenseElements
 * @covers \Wikibase\Lexeme\MediaWiki\Api\RemoveSense
 *
 * @license GPL-2.0-or-later
 *
 * @group Database
 * @group medium
 */
class CaptchaErrorDataTest extends WikibaseLexemeApiTestCase {

	private const CAPTCHA_DATA = [
		'captcha' => [
			'type' => 'hcaptcha',
			'mime' => 'image/png',
			'key' => 'site-key',
		],
	];

	public static function provideModules(): iterable {
		$representations = json_encode( [
			'representations' => [ 'en' => [ 'language' => 'en', 'value' => 'goats' ] ],
			'grammaticalFeatures' => [],
		] );
		$glosses = json_encode( [
			'glosses' => [ 'en' => [ 'language' => 'en', 'value' => 'animal' ] ],
		] );

		yield 'wbladdform' => [ [
			'action' => 'wbladdform',
			'lexemeId' => 'L1',
			'data' => $representations,
		] ];
		yield 'wbleditformelements' => [ [
			'action' => 'wbleditformelements',
			'formId' => 'L1-F1',
			'data' => $representations,
		] ];
		yield 'wblremoveform' => [ [
			'action' => 'wblremoveform',
			'id' => 'L1-F1',
		] ];
		yield 'wbladdsense' => [ [
			'action' => 'wbladdsense',
			'lexemeId' => 'L1',
			'data' => $glosses,
		] ];
		yield 'wbleditsenseelements' => [ [
			'action' => 'wbleditsenseelements',
			'senseId' => 'L1-S1',
			'data' => $glosses,
		] ];
		yield 'wblremovesense' => [ [
			'action' => 'wblremovesense',
			'id' => 'L1-S1',
		] ];
	}

	/**
	 * @dataProvider provideModules
	 */
	public function testFilteredSave_errorHasFilterData( array $params ) {
		$this->saveEntity(
			NewLexeme::havingId( 'L1' )
				->withForm( NewForm::havingId( 'F1' )->andRepresentation( 'en', 'goat' ) )
				->withSense( NewSense::havingId( 'S1' )->withGloss( 'en', 'goat' ) )
				->build()
		);

		$this->setTemporaryHook(
			'EditFilterMergedContent',
			static function ( $context, $content, Status $status ) {
				$status->fatal( 'captcha-edit-fail' );
				$status->statusData = self::CAPTCHA_DATA;
				return false;
			}
		);

		try {
			$this->doApiRequestWithToken( $params );
			$this->fail( 'No API error was raised' );
		} catch ( ApiUsageException $e ) {
			$this->assertStatusError( 'captcha-edit-fail', $e->getStatusValue() );

			$apiData = [];
			foreach ( $e->getStatusValue()->getMessages() as $message ) {
				if ( $message instanceof IApiMessage ) {
					$apiData += $message->getApiData();
				}
			}
			$this->assertSame( self::CAPTCHA_DATA['captcha'], $apiData['captcha'] ?? null );
		}
	}

}
