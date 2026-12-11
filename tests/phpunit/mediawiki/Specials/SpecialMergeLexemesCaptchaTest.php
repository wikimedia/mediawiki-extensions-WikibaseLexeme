<?php

declare( strict_types = 1 );

namespace Wikibase\Lexeme\Tests\MediaWiki\Specials;

use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\ConfirmEdit\Store\CaptchaHashStore;
use MediaWiki\Extension\ConfirmEdit\Store\CaptchaStore;
use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Request\FauxResponse;
use MediaWiki\Tests\Specials\SpecialPageTestBase;
use MediaWiki\Tests\User\TempUser\TempUserTestTrait;
use MockHttpTrait;
use Wikibase\DataModel\Entity\Item;
use Wikibase\DataModel\Tests\NewItem;
use Wikibase\Lexeme\Domain\Model\Lexeme;
use Wikibase\Lexeme\MediaWiki\Specials\SpecialMergeLexemes;
use Wikibase\Lexeme\Tests\MediaWiki\CaptchaTestHelperProxyTrait;
use Wikibase\Lexeme\Tests\Unit\DataModel\NewLexeme;
use Wikibase\Lexeme\WikibaseLexemeServices;
use Wikibase\Repo\Localizer\ExceptionLocalizer;
use Wikibase\Repo\WikibaseRepo;

/**
 * @covers \Wikibase\Lexeme\MediaWiki\Specials\SpecialMergeLexemes
 *
 * @group Database
 *
 * @license GPL-2.0-or-later
 */
class SpecialMergeLexemesCaptchaTest extends SpecialPageTestBase {
	use CaptchaTestHelperProxyTrait;
	use TempUserTestTrait;
	use MockHttpTrait;

	private const TAGS = [ 'mw-replace' ];

	private const PRIVACY_POLICY_NOTICE =
		'<div class="h-captcha-privacy-policy">(hcaptcha-privacy-policy)</div>';

	private Lexeme $lexemeFrom;
	private Lexeme $lexemeTo;

	private Item $language;

	private Item $lexCat;

	protected function setUp(): void {
		parent::setUp();
		$this->setUserLang( 'qqx' );
		$this->clearCaptchaFactoryGlobalInstances();
		$this->unsetCaptchaStore();

		$this->language = NewItem::withId( 'Q1' )->build();
		$this->lexCat = NewItem::withId( 'Q2' )->build();

		$this->lexemeFrom = NewLexeme::havingId( 'L1' )
			->withLanguage( $this->language->getId() )
			->withLexicalCategory( $this->lexCat->getId() )
			->withLemma( 'en-gb', 'colour' )
			->build();

		$this->lexemeTo = NewLexeme::havingId( 'L2' )
			->withLanguage( $this->language->getId() )
			->withLexicalCategory( $this->lexCat->getId() )
			->withLemma( 'en', 'color' )
			->build();

		WikibaseRepo::getEntityStore()->saveEntity(
			$this->lexemeTo, 'test', $this->getTestUser()->getUser(), EDIT_NEW
		);

		WikibaseRepo::getEntityStore()->saveEntity(
			$this->lexemeFrom, 'test', $this->getTestUser()->getUser(), EDIT_NEW
		);
	}

	private function unsetCaptchaStore() {
		if ( !ExtensionRegistry::getInstance()->isLoaded( 'ConfirmEdit' ) ) {
			return;
		}
		CaptchaStore::unsetInstanceForTests();
	}

	protected function tearDown(): void {
		$this->clearCaptchaFactoryGlobalInstances();

		parent::tearDown();
	}

	protected function newSpecialPage(): SpecialMergeLexemes {
		$services = $this->getServiceContainer();

		return new SpecialMergeLexemes(
			self::TAGS,
			WikibaseLexemeServices::getMergeLexemesInteractor( $services ),
			WikibaseRepo::getTokenCheckInteractor( $this->getServiceContainer() ),
			WikibaseRepo::getEntityNamespaceLookup( $services ),
			WikibaseRepo::getEntityTitleLookup( $services ),
			$this->createMock( ExceptionLocalizer::class ),
			$services->getPermissionManager(),
			WikibaseRepo::getAnonymousEditWarningBuilder(),
			WikibaseRepo::getCaptchaFormFieldsService( $services ),
		);
	}

	public function testCaptchaWidgetRendered_WhenHCaptchaTriggersForNamespace(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertStringContainsString( 'h-captcha', $html );
		$this->assertStringContainsString( 'data-sitekey', $html );
	}

	public function testPrivacyPolicyNoticeRenderedBelowSubmitButton_WhenHCaptchaTriggers(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertSame( 1, substr_count( $html, self::PRIVACY_POLICY_NOTICE ) );
		$this->assertGreaterThan(
			strpos( $html, 'mw-htmlform-submit-buttons' ),
			strpos( $html, self::PRIVACY_POLICY_NOTICE )
		);
	}

	public function testPrivacyPolicyNoticeRenderedOnceBelowSubmitButton_InInvisibleMode(): void {
		$this->configureHCaptcha( [ 'edit' => true ], [ 'HCaptchaInvisibleMode' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertSame( 1, substr_count( $html, self::PRIVACY_POLICY_NOTICE ) );
		$this->assertGreaterThan(
			strpos( $html, 'mw-htmlform-submit-buttons' ),
			strpos( $html, self::PRIVACY_POLICY_NOTICE )
		);
	}

	public function testPrivacyPolicyNoticeNotRendered_WhenActiveCaptchaIsNotHCaptcha(): void {
		$this->configureHCaptcha( [ 'edit' => true ], [ 'CaptchaClass' => 'SimpleCaptcha' ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertStringNotContainsString( '(hcaptcha-privacy-policy)', $html );
	}

	public function testCaptchaWidgetNotRendered_WhenUserCanSkipCaptcha(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->setGroupPermissions( [ '*' => [ 'skipcaptcha' => true ] ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertStringNotContainsString( 'id="h-captcha"', $html );
		$this->assertStringNotContainsString( '(hcaptcha-privacy-policy)', $html );
	}

	public function testCaptchaWidgetNotRendered_WhenTriggerDisabledForNamespace(): void {
		$lexemeNamespace = WikibaseRepo::getEntityNamespaceLookup()
			->getEntityNamespace( Lexeme::ENTITY_TYPE );
		$this->configureHCaptcha( [ 'edit' => true ], [
			'CaptchaTriggersOnNamespace' => [
				$lexemeNamespace => [ 'edit' => false ],
			],
		] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		$this->assertStringNotContainsString( 'id="h-captcha"', $html );
	}

	public function testCaptchaWidgetRendered_WhenActiveCaptchaIsNotHCaptcha(): void {
		$this->configureHCaptcha( [ 'edit' => true ], [ 'CaptchaClass' => 'SimpleCaptcha' ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		[ $html ] = $this->executeSpecialPage();

		// The generic API wraps any captcha's HTML in <div class="captcha">.
		$this->assertStringContainsString( 'class="captcha"', $html );
	}

	private function newSubmitRequest( array $extraData = [] ): FauxRequest {
		$request = new FauxRequest( $extraData + [
			'wpEditToken' => RequestContext::getMain()->getUser()->getEditToken(),
		], true );
		// ConfirmEdit reads the token from $wgRequest
		$this->setRequest( $request );
		return $request;
	}

	private function mockHCaptchaSiteVerify( bool $success ): void {
		$this->installMockHttp( $this->makeFakeHttpRequest(
			json_encode(
				[ 'success' => $success ] + ( $success ? [] : [ 'error-codes' => [ 'invalid-input-response' ] ] )
			)
		) );
	}

	private function assertCaptchaFailureShown( string $html, string $messageKey ): void {
		$this->assertMatchesRegularExpression(
			'/cdx-message--error[^>]*><span class="cdx-message__icon"><\/span>' .
				'<div class="cdx-message__content">\(' . $messageKey . '\)/',
			$html
		);
		$this->assertSame( 1, substr_count( $html, "($messageKey)" ) );
		$this->assertMatchesRegularExpression( '/<div id="h-captcha" class="[^"]*mw-confirmedit-captcha-fail/', $html );
	}

	public function testSubmitWithoutCaptcha_DoesNotSaveAndShowsErrorKeepingInput(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		/** @var FauxResponse $response */
		[ $html, $response ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'from-id' => $this->lexemeFrom->getId()->getSerialization(),
			'to-id' => $this->lexemeTo->getId()->getSerialization(),
		] ) );

		$this->assertNull( $response->getHeader( 'location' ) );
		$this->assertCaptchaFailureShown( $html, 'wikibase-entityform-hcaptcha-fail' );
		$this->assertStringContainsString(
			"value='" . $this->lexemeFrom->getId()->getSerialization() . "'",
			$html
		);
		$this->assertStringContainsString(
			"value='" . $this->lexemeTo->getId()->getSerialization() . "'",
			$html
		);
	}

	public function testSubmitWithInvalidCaptcha_DoesNotSaveAndShowsVerificationFailed(): void {
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->mockHCaptchaSiteVerify( false );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		/** @var FauxResponse $response */
		[ $html, $response ] = $this->executeSpecialPage(
			'',
			$this->newSubmitRequest( [
				'from-id' => $this->lexemeFrom->getId()->getSerialization(),
				'to-id' => $this->lexemeTo->getId()->getSerialization(),
				'h-captcha-response' => 'invalid-token',
			] )
		);

		$this->assertNull( $response->getHeader( 'location' ) );
		$this->assertCaptchaFailureShown( $html, 'wikibase-captcha-fail' );
	}

	public function testSubmitWithForceShowCaptcha_DoesNotShowResubmitError(): void {
		$this->configureHCaptcha( [ 'edit' => [
			'trigger' => true,
			'config' => [ 'HCaptchaAlwaysChallengeSiteKey' => 'challenge-key' ],
		] ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		// As set by AbuseFilter's "showcaptcha".
		$this->getServiceContainer()->getService( 'ConfirmEditCaptchaFactory' )
			->getGlobalInstance( 'edit' )
			->setForceShowCaptcha( true );
		[ $html, $response ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'from-id' => $this->lexemeFrom->getId()->getSerialization(),
			'to-id' => $this->lexemeTo->getId()->getSerialization(),
		] ) );

		$this->assertNull( $response->getHeader( 'location' ) );
		$this->assertStringNotContainsString( '(hcaptcha-force-show-captcha-edit)', $html );
	}

	public function testLexemeMergeExceptionShownWhenTriggeredAndNoCaptchaFails(): void {
		$unmergeablelexemeFrom = NewLexeme::havingId( 'L6' )
			->withLanguage( $this->language->getId() )
			->withLexicalCategory( $this->lexCat->getId() )
			->withLemma( 'en', 'color-duplicate' )
			->build();

		WikibaseRepo::getEntityStore()->saveEntity(
			$unmergeablelexemeFrom, 'test', $this->getTestUser()->getUser(), EDIT_NEW
		);
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );
		$this->configureHCaptcha( [ 'edit' => true ], [
			'CaptchaClass' => 'SimpleCaptcha',
			'CaptchaStorageClass' => CaptchaHashStore::class,
		] );

		// As set by AbuseFilter's "showcaptcha".
		$this->getServiceContainer()->getService( 'ConfirmEditCaptchaFactory' )
			->getGlobalInstance( 'edit' )
			->setForceShowCaptcha( true );
		[ $html ] = $this->executeSpecialPage( '' );
		$matches = [];
		preg_match( "/<input id='wpCaptchaId' type='hidden' value='([^']+)'/", $html, $matches );
		$this->assertNotEmpty( $matches );
		$captchaInfo = CaptchaStore::get()->retrieve( $matches[1] );

		[ $html, $response ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'from-id' => $unmergeablelexemeFrom->getId()->getSerialization(),
			'to-id' => $this->lexemeTo->getId()->getSerialization(),
			'captchaword' => $captchaInfo['answer'],
			'captchaid' => $captchaInfo['index'],
		] ) );
		$this->assertNull( $response->getHeader( 'location' ) );
		$this->assertStringNotContainsString( '(wikibase-captcha-fail)', $html );
	}

	public function testLexemeMergeSucceedsWhenCaptchaSolved(): void {
		// Disable AutoCreateTempUser so that we are not redirected after lexeme merge
		$this->disableAutoCreateTempUser();
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );
		$this->configureHCaptcha( [ 'edit' => true ], [
			'CaptchaClass' => 'SimpleCaptcha',
			'CaptchaStorageClass' => CaptchaHashStore::class,
		] );

		// As set by AbuseFilter's "showcaptcha".
		$this->getServiceContainer()->getService( 'ConfirmEditCaptchaFactory' )
			->getGlobalInstance( 'edit' )
			->setForceShowCaptcha( true );
		[ $html ] = $this->executeSpecialPage( '' );
		$matches = [];
		preg_match( "/<input id='wpCaptchaId' type='hidden' value='([^']+)'/", $html, $matches );
		$this->assertNotEmpty( $matches );
		$captchaInfo = CaptchaStore::get()->retrieve( $matches[1] );

		[ $html ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'from-id' => $this->lexemeFrom->getId()->getSerialization(),
			'to-id' => $this->lexemeTo->getId()->getSerialization(),
			'captchaword' => $captchaInfo['answer'],
			'captchaid' => $captchaInfo['index'],
		] ) );
		$this->assertStringNotContainsString( 'class="error"', $html );
		$this->assertMatchesRegularExpression(
			'!\(wikibase-lexeme-mergelexemes-success: .*' .
			$this->lexemeFrom->getId()->getSerialization() .
			'.*' . $this->lexemeTo->getId()->getSerialization() . '.*\)!',
			$html,
			'Expected success message'
		);
	}

	public static function provideFeatureFlag(): iterable {
		yield 'flag enabled' => [ true ];
		yield 'flag disabled' => [ false ];
	}

	/** @dataProvider provideFeatureFlag */
	public function testCaptchaWidgetRendered_OnlyWhenFeatureFlagEnabled( bool $flag ): void {
		// TODO: Remove this test once the feature flag is removed and hCaptcha is always enabled.
		$this->configureHCaptcha( [ 'edit' => true ] );
		$this->configureTmpEnableHCaptchaIntegrationFlag( $flag );

		[ $html ] = $this->executeSpecialPage( '', $this->newSubmitRequest( [
			'from-id' => $this->lexemeFrom->getId()->getSerialization(),
			'to-id' => $this->lexemeTo->getId()->getSerialization(),
		] ) );

		if ( $flag ) {
			$this->assertStringContainsString( 'id="h-captcha"', $html );
		} else {
			$this->assertStringNotContainsString( 'id="h-captcha"', $html );
		}
	}

	public function testSubmitButtonNameIsNotSubmit(): void {
		[ $html ] = $this->executeSpecialPage();
		$this->configureTmpEnableHCaptchaIntegrationFlag( true );

		$this->assertMatchesRegularExpression(
			'~\bname=[\'"]wikibase-lexeme-mergelexemes-submit[\'"]~',
			$html,
			'Submit button must use the namespaced name'
		);
		$this->assertDoesNotMatchRegularExpression(
			'~\bname=[\'"]submit[\'"]~',
			$html,
			'name="submit" shadows HTMLFormElement.submit() and must not appear'
		);
	}

	private function configureTmpEnableHCaptchaIntegrationFlag( bool $flag ) {
		$settings = clone WikibaseRepo::getSettings();
		$settings->setSetting( 'tmpEnableHCaptchaIntegration', $flag );
		$this->setService( 'WikibaseRepo.Settings', $settings );
	}
}
