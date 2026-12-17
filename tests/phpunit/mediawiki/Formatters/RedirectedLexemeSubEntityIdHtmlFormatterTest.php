<?php

namespace Wikibase\Lexeme\Tests\MediaWiki\Formatters;

use InvalidArgumentException;
use MediaWiki\Title\Title;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Wikibase\Lexeme\Domain\Model\FormId;
use Wikibase\Lexeme\Domain\Model\LexemeId;
use Wikibase\Lexeme\Domain\Model\LexemeSubEntityId;
use Wikibase\Lexeme\Domain\Model\SenseId;
use Wikibase\Lexeme\Presentation\Formatters\RedirectedLexemeSubEntityIdHtmlFormatter;
use Wikibase\Lib\Store\EntityTitleLookup;

/**
 * @covers \Wikibase\Lexeme\Presentation\Formatters\RedirectedLexemeSubEntityIdHtmlFormatter
 *
 * @license GPL-2.0-or-later
 */
class RedirectedLexemeSubEntityIdHtmlFormatterTest extends TestCase {

	/**
	 * @var EntityTitleLookup|MockObject
	 */
	private $entityTitleLookup;

	protected function setUp(): void {
		parent::setUp();

		$this->entityTitleLookup = $this->createMock( EntityTitleLookup::class );
	}

	public function testAssertsCorrectInputType() {
		$formatter = $this->newFormatter();
		$this->expectException( InvalidArgumentException::class );
		$formatter->formatEntityId( new LexemeId( 'L1337' ) );
	}

	/**
	 * @dataProvider provideSubEntityInput
	 */
	public function testCanFormatsSubEntityIdsWithLocalLinkUrl(
		$expectedAnchorText,
		$expectedUrlSuffix,
		LexemeSubEntityId $subEntityId
	) {
		$title = $this->createMock( Title::class );
		$title->method( 'isLocal' )->willReturn( true );
		$title->expects( $this->once() )
			->method( 'getLinkURL' )
			->willReturn( '/Lexeme:' . $expectedUrlSuffix );

		$this->entityTitleLookup
			->expects( $this->once() )
			->method( 'getTitleForId' )
			->with( $subEntityId )
			->willReturn( $title );

		$formatter = $this->newFormatter();
		$formattedId = $formatter->formatEntityId( $subEntityId );

		$this->assertSame(
			"<a href=\"/Lexeme:$expectedUrlSuffix\">$expectedAnchorText</a>",
			$formattedId
		);
	}

	/**
	 * @dataProvider provideSubEntityInput
	 */
	public function testCanFormatsSubEntityIdsWithFullLinkUrl(
		$expectedAnchorText,
		$expectedUrlSuffix,
		LexemeSubEntityId $subEntityId
	) {
		$title = $this->createMock( Title::class );
		$title->method( 'isLocal' )->willReturn( false );
		$title->expects( $this->once() )
			->method( 'getFullURL' )
			->willReturn( 'http://url.for/Lexeme:' . $expectedUrlSuffix );

		$this->entityTitleLookup
			->expects( $this->once() )
			->method( 'getTitleForId' )
			->with( $subEntityId )
			->willReturn( $title );

		$formatter = $this->newFormatter();
		$formattedId = $formatter->formatEntityId( $subEntityId );

		$this->assertSame(
			"<a href=\"http://url.for/Lexeme:$expectedUrlSuffix\">$expectedAnchorText</a>",
			$formattedId
		);
	}

	public static function provideSubEntityInput() {
		yield [ 'L9-F2', 'L9#L9-F2', new FormId( 'L9-F2' ) ];
		yield [ 'L9-S7', 'L9#L9-S7', new SenseId( 'L9-S7' ) ];
	}

	private function newFormatter() {
		return new RedirectedLexemeSubEntityIdHtmlFormatter( $this->entityTitleLookup );
	}

}
