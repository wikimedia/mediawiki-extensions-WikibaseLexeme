'use strict';

const { assert } = require( 'api-testing' );
const { expect } = require( './helpers/chaiHelper' );
const { RequestBuilder } = require( '../../../Wikibase/repo/rest-api/tests/mocha/helpers/RequestBuilder' );

const committedFragment = require( '../../src/MediaWiki/RestApi/specs/openapi.fragment.dereferenced.json' );

const LEXEME_PATH = '/wikibaselexeme/v0/entities/lexemes/{lexeme_id}';

describe( 'GET /wikibase/v1/openapi.json', () => {

	it( 'documents the lexeme route', async () => {
		const response = await new RequestBuilder()
			.withRoute( 'GET', '/wikibase/v1/openapi.json' )
			.makeRequest();

		expect( response ).to.have.status( 200 );
		assert.deepStrictEqual( response.body.paths[ LEXEME_PATH ], committedFragment.paths[ LEXEME_PATH ] );
		assert.ok( response.body.tags.some( ( tag ) => tag.name === 'lexemes' ) );
		// the Wikibase-owned document is still there underneath
		assert.ok( '/wikibase/v1/openapi.json' in response.body.paths );
	} );

} );
