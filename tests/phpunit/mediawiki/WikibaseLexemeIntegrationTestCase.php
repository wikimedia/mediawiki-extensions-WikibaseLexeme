<?php

namespace Wikibase\Lexeme\Tests\MediaWiki;

use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\ParserOutputLinkTypes;
use Wikibase\DataModel\Entity\EntityDocument;
use Wikibase\Repo\WikibaseRepo;

/**
 * @license GPL-2.0-or-later
 */
abstract class WikibaseLexemeIntegrationTestCase extends \MediaWikiLangTestCase {

	protected function getEntityStore() {
		return WikibaseRepo::getEntityStore();
	}

	protected function saveEntity( EntityDocument $entity ) {
		$this->getEntityStore()->saveEntity(
			$entity,
			static::class,
			$this->getTestUser()->getUser()
		);
	}

	protected function assertLinksContain( ParserOutput $parserOutput, int $ns, string $dbkey, $message = '' ) {
		$this->assertTrue( array_any(
			$parserOutput->getLinkList( ParserOutputLinkTypes::LOCAL, $ns ),
			static fn ( $item ) => $item['link']->getDBkey() === $dbkey
		), $message );
	}
}
