<?php

declare( strict_types = 1 );

namespace Wikibase\Lexeme\Interactors\GetLexeme;

use Wikibase\Lexeme\Domain\Services\LexemeRetriever;
use Wikibase\Lexeme\Interactors\GetLatestLexemeRevisionMetadata;
use Wikibase\Lexeme\Interactors\UseCaseError;

/**
 * @license GPL-2.0-or-later
 */
class GetLexeme {

	public function __construct(
		private LexemeRetriever $lexemeRetriever,
		private GetLatestLexemeRevisionMetadata $getLatestRevisionMetadata,
		private GetLexemeValidator $validator,
	) {
	}

	/**
	 * @throws LexemeRedirect
	 * @throws UseCaseError
	 */
	public function execute( GetLexemeRequest $request ): GetLexemeResponse {
		$this->validator->validate( $request );
		$lexemeId = $this->validator->getValidatedLexemeId();

		[ $revisionId, $lastModified ] = $this->getLatestRevisionMetadata->execute( $lexemeId );

		$lexeme = $this->lexemeRetriever->getLexeme( $lexemeId );

		// @phan-suppress-next-line PhanTypeMismatchArgumentNullable Lexeme exists
		return new GetLexemeResponse( $lexeme, $revisionId, $lastModified );
	}

}
