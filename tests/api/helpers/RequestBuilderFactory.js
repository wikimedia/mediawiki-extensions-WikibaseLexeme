'use strict';

const { RequestBuilder } = require( '../../../../Wikibase/repo/rest-api/tests/mocha/helpers/RequestBuilder' );

module.exports = {
	newGetLexemeRequestBuilder( lexemeId ) {
		return new RequestBuilder()
			.withRoute( 'GET', '/wikibaselexeme/v0/entities/lexemes/{lexeme_id}' )
			.withPathParam( 'lexeme_id', lexemeId );
	},

	newCreateLexemeRequestBuilder( lexeme ) {
		return new RequestBuilder()
			.withRoute( 'POST', '/wikibaselexeme/v0/entities/lexemes' )
			.withJsonBodyParam( 'lexeme', lexeme );
	},

	newAddLexemeStatementRequestBuilder( lexemeId, statement ) {
		return new RequestBuilder()
			.withRoute( 'POST', '/wikibaselexeme/v0/entities/lexemes/{lexeme_id}/statements' )
			.withPathParam( 'lexeme_id', lexemeId )
			.withJsonBodyParam( 'statement', statement );
	},

	newAddLexemeFormRequestBuilder( lexemeId, form ) {
		return new RequestBuilder()
			.withRoute( 'POST', '/wikibaselexeme/v0/entities/lexemes/{lexeme_id}/forms' )
			.withPathParam( 'lexeme_id', lexemeId )
			.withJsonBodyParam( 'form', form );
	},

	newAddLexemeSenseRequestBuilder( lexemeId, sense ) {
		return new RequestBuilder()
			.withRoute( 'POST', '/wikibaselexeme/v0/entities/lexemes/{lexeme_id}/senses' )
			.withPathParam( 'lexeme_id', lexemeId )
			.withJsonBodyParam( 'sense', sense );
	},

	newPatchLexemeRequestBuilder( lexemeId, patch ) {
		return new RequestBuilder()
			.withRoute( 'PATCH', '/wikibaselexeme/v0/entities/lexemes/{lexeme_id}' )
			.withPathParam( 'lexeme_id', lexemeId )
			.withJsonBodyParam( 'patch', patch );
	}
};
