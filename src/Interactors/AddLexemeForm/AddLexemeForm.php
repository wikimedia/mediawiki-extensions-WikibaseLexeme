<?php declare( strict_types = 1 );

namespace Wikibase\Lexeme\Interactors\AddLexemeForm;

use Wikibase\Lexeme\Domain\Model\AddFormEditSummary;
use Wikibase\Lexeme\Domain\Model\EditMetadata;
use Wikibase\Lexeme\Domain\Model\User;
use Wikibase\Lexeme\Domain\Services\LexemeUpdater;
use Wikibase\Lexeme\Domain\Services\LexemeWriteModelRetriever;
use Wikibase\Lexeme\Interactors\AssertUserIsAuthorized;
use Wikibase\Lexeme\Interactors\GetLatestLexemeRevisionMetadata;
use Wikibase\Lexeme\Interactors\GetLexeme\LexemeRedirect;
use Wikibase\Lexeme\Interactors\UpdateExceptionHandler;
use Wikibase\Lexeme\Interactors\UseCaseError;

/**
 * @license GPL-2.0-or-later
 */
class AddLexemeForm {

	use UpdateExceptionHandler;

	public function __construct(
		private LexemeWriteModelRetriever $lexemeRetriever,
		private LexemeUpdater $lexemeUpdater,
		private AddLexemeFormValidator $validator,
		private GetLatestLexemeRevisionMetadata $getLatestRevisionMetadata,
		private AssertUserIsAuthorized $assertUserIsAuthorized,
	) {
	}

	/**
	 * @throws LexemeRedirect
	 * @throws UseCaseError
	 */
	public function execute( AddLexemeFormRequest $request ): AddLexemeFormResponse {
		$this->validator->validateAndDeserialize( $request );
		$lexemeId = $this->validator->getValidatedLexemeId();
		$form = $this->validator->getValidatedForm();

		$this->getLatestRevisionMetadata->assertLexemeExists( $lexemeId );
		$this->assertUserIsAuthorized->checkEditPermissions(
			$request->username === null ? User::newAnonymous() : User::withUsername( $request->username ),
			$lexemeId
		);

		$lexeme = $this->lexemeRetriever->getLexemeWriteModel( $lexemeId );
		$lexeme->addOrUpdateForm( $form );

		$lexemeRevision = $this->executeWithExceptionHandling(
			fn () => $this->lexemeUpdater->update(
				$lexeme, // @phan-suppress-current-line PhanTypeMismatchArgumentNullable
				new EditMetadata(
					$request->editTags,
					$request->isBot,
					new AddFormEditSummary( $request->comment, $form ),
				),
			)
		);

		return new AddLexemeFormResponse(
			$lexemeRevision->lexeme->forms->getById( $form->getId() ),
			$lexemeRevision->revisionId,
			$lexemeRevision->lastModified,
		);
	}

}
