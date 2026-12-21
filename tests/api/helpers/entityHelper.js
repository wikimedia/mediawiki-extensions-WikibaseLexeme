'use strict';

const { action, utils } = require( 'api-testing' );
const {
	getItemId,
	createUniqueStringProperty
} = require( '../../../../Wikibase/repo/domains/crud/tests/mocha/helpers/entityHelper' );
const {
	newCreateItemRequestBuilder
} = require( '../../../../Wikibase/repo/domains/crud/tests/mocha/helpers/RequestBuilderFactory' );

let otherTestItemId;
let testLexemeId;
let otherStringPropertyId;

/**
 * Like Wikibase's getItemId(), but returns a different item. Use this when a test needs two distinct items.
 *
 * @return {Promise<string>} - the id of the item
 */
async function getOtherItemId() {
	otherTestItemId = otherTestItemId || ( await newCreateItemRequestBuilder( {} ).makeRequest() ).body.id;

	return otherTestItemId;
}

/**
 * Creates a reusable lexeme on the first call and returns it on subsequent calls.
 * Use this only when the existing lexeme data does not matter.
 *
 * @return {Promise<string>} - the id of the lexeme
 */
async function getLexemeId() {
	testLexemeId = testLexemeId || ( await createLexeme(
		{
			lemmas: { en: { language: 'en', value: `test-lemma-${ utils.uniq() }` } },
			lexicalCategory: await getItemId(),
			language: await getItemId()
		}
	) );

	return testLexemeId;
}

async function createLexeme( lexeme ) {
	const anon = await action.getAnon();
	const { entity: { id } } = await anon.action( 'wbeditentity', {
		new: 'lexeme',
		data: JSON.stringify( lexeme ),
		token: await anon.token()
	}, 'POST' );

	return id;
}

async function createRedirectForLexeme( sourceId, targetId ) {
	const anon = await action.getAnon();
	await anon.action( 'wblmergelexemes', {
		source: sourceId,
		target: targetId,
		token: await anon.token()
	}, 'POST' );

	return sourceId;
}

/**
 * Should be used to check what metadata an edit recorded, such as its comment, tags, user or bot flag.
 *
 * @param {string} lexemeId
 * @return {Promise<Object>}
 */
async function getLatestEditMetadata( lexemeId ) {
	const editMetadata = ( await action.getAnon().action( 'query', {
		list: 'recentchanges',
		rctitle: `Lexeme:${ lexemeId }`,
		rctype: 'edit|new',
		rclimit: 1,
		rcprop: 'tags|flags|comment|ids|timestamp|user'
	} ) ).query.recentchanges[ 0 ];

	return {
		...editMetadata,
		timestamp: new Date( editMetadata.timestamp ).toUTCString()
	};
}

/**
 *  Should be used when comparing against a response's ETag or Last-Modified header.
 *
 * Unlike getLatestEditMetadata(), this reads the revision itself rather than recentchanges. Page (un)protections show
 * up in recentchanges with the timestamp of the corresponding log entry, which can be a second later than that of the
 * associated revision.
 *
 * @param {string} lexemeId
 * @return {Promise<{revid: number, timestamp: string}>}
 */
async function getLatestRevisionMetadata( lexemeId ) {
	const { revid, timestamp } = Object.values( ( await action.getAnon().action( 'query', {
		prop: 'revisions',
		titles: `Lexeme:${ lexemeId }`,
		rvlimit: 1,
		rvprop: 'ids|timestamp'
	} ) ).query.pages )[ 0 ].revisions[ 0 ];

	return { revid, timestamp: new Date( timestamp ).toUTCString() };
}

/**
 * Like Wikibase's getStringPropertyId(), but returns a different property. Use this when a test needs two distinct properties.
 *
 * @return {Promise<string>} - the id of the property
 */
async function getOtherStringPropertyId() {
	otherStringPropertyId = otherStringPropertyId || ( await createUniqueStringProperty() ).body.id;

	return otherStringPropertyId;
}

async function changeLexemeProtectionStatus( lexemeId, allowedUserGroup ) {
	const admin = await action.root();
	await admin.action( 'protect', {
		title: `Lexeme:${ lexemeId }`,
		token: await admin.token(),
		protections: `edit=${ allowedUserGroup }`,
		expiry: 'infinite'
	}, 'POST' );
}

module.exports = {
	getOtherItemId,
	getLexemeId,
	createLexeme,
	createRedirectForLexeme,
	getLatestEditMetadata,
	getLatestRevisionMetadata,
	getOtherStringPropertyId,
	changeLexemeProtectionStatus
};
