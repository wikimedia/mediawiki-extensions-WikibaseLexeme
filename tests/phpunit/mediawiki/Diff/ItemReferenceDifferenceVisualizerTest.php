<?php

namespace Wikibase\Lexeme\Tests\MediaWiki\Diff;

use Diff\DiffOp\Diff\Diff;
use Diff\DiffOp\DiffOpAdd;
use Diff\DiffOp\DiffOpChange;
use Diff\DiffOp\DiffOpRemove;
use PHPUnit\Framework\TestCase;
use Wikibase\DataModel\Entity\EntityId;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Services\EntityId\EntityIdFormatter;
use Wikibase\Lexeme\Presentation\Diff\ItemReferenceDifferenceVisualizer;

/**
 * @covers \Wikibase\Lexeme\Presentation\Diff\ItemReferenceDifferenceVisualizer
 *
 * @license GPL-2.0-or-later
 */
class ItemReferenceDifferenceVisualizerTest extends TestCase {

	public function testGivenItemReferenceChanged_oldAndNewItemsAreDisplayed() {
		$visualizer = new ItemReferenceDifferenceVisualizer( $this->getIdFormatter() );

		$diffHtml = $visualizer->visualize(
			'header text',
			new Diff(
				[ 'id' => new DiffOpChange( new ItemId( 'Q2' ), new ItemId( 'Q3' ) ) ],
				true
			)
		);

		$this->assertMatchesRegularExpression(
			'/<td class="diff-deletedline">.*<del [^>]+>.*formatted Q2.*<\/del>.*<\/td>/',
			$diffHtml
		);
		$this->assertMatchesRegularExpression(
			'/<td class="diff-addedline">.*<ins [^>]+>.*formatted Q3.*<\/ins>.*<\/td>/',
			$diffHtml
		);
	}

	public function testGivenItemReferenceAdded_newItemIsDisplayedAsAdded() {
		$visualizer = new ItemReferenceDifferenceVisualizer( $this->getIdFormatter() );

		$diffHtml = $visualizer->visualize(
			'header text',
			new Diff(
				[ 'id' => new DiffOpAdd( new ItemId( 'Q2' ) ) ],
				true
			)
		);

		$this->assertMatchesRegularExpression(
			'/<td class="diff-addedline">.*<ins [^>]+>.*formatted Q2.*<\/ins>.*<\/td>/',
			$diffHtml
		);
	}

	public function testGivenItemReferenceRemoved_oldItemIsDisplayedAsDeleted() {
		$visualizer = new ItemReferenceDifferenceVisualizer( $this->getIdFormatter() );

		$diffHtml = $visualizer->visualize(
			'header text',
			new Diff(
				[ 'id' => new DiffOpRemove( new ItemId( 'Q2' ) ) ],
				true
			)
		);

		$this->assertMatchesRegularExpression(
			'/<td class="diff-deletedline">.*<del [^>]+>.*formatted Q2.*<\/del>.*<\/td>/',
			$diffHtml
		);
	}

	public function testGivenItemReferenceAdded_onlyHeaderOfAddedColumnsIsDisplayed() {
		$visualizer = new ItemReferenceDifferenceVisualizer( $this->getIdFormatter() );

		$diffHtml = $visualizer->visualize(
			'header text',
			new Diff(
				[ 'id' => new DiffOpAdd( new ItemId( 'Q2' ) ) ],
				true
			)
		);

		$this->assertMatchesRegularExpression(
			'/<tr><td[^<>]*><\/td><td[^>]*>header text<\/td><\/tr>/', $diffHtml
		);
	}

	public function testGivenItemReferenceChanged_headerOfBothColumnsIsDisplayed() {
		$visualizer = new ItemReferenceDifferenceVisualizer( $this->getIdFormatter() );

		$diffHtml = $visualizer->visualize(
			'header text',
			new Diff(
				[ 'id' => new DiffOpChange( new ItemId( 'Q2' ), new ItemId( 'Q3' ) ) ],
				true
			)
		);

		$this->assertMatchesRegularExpression(
			'/<tr><td[^<>]*>header text<\/td><td[^>]*>header text<\/td><\/tr>/', $diffHtml
		);
	}

	public function testGivenItemReferenceRemoved_onlyHeaderOfDeletedColumnsIsDisplayed() {
		$visualizer = new ItemReferenceDifferenceVisualizer( $this->getIdFormatter() );

		$diffHtml = $visualizer->visualize(
			'header text',
			new Diff(
				[ 'id' => new DiffOpRemove( new ItemId( 'Q2' ) ) ],
				true
			)
		);

		$this->assertMatchesRegularExpression(
			'/<tr><td[^<>]*>header text<\/td><td[^>]*><\/td><\/tr>/', $diffHtml
		);
	}

	private function getIdFormatter() {
		$formatter = $this->createMock( EntityIdFormatter::class );
		$formatter->method( 'formatEntityId' )
			->willReturnCallback( static fn ( EntityId $id ) => "formatted $id" );
		return $formatter;
	}

}
