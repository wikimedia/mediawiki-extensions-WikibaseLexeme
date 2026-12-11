<?php

declare( strict_types = 1 );

namespace Wikibase\Lexeme\Hooks;

use MediaWiki\Context\IContextSource;
use MediaWiki\Extension\ConfirmEdit\CaptchaTriggers;
use MediaWiki\Extension\ConfirmEdit\Hooks\ConfirmEditGetGlobalInstanceFromContextHook;
use Wikibase\Lib\SettingsArray;

/**
 * Selects the edit CAPTCHA configuration for entity modification special pages
 * @see \MediaWiki\Extension\ConfirmEdit\Hooks\ConfirmEditGetGlobalInstanceFromContextHook
 *
 * @license GPL-2.0-or-later
 */
class ConfirmEditGetGlobalInstanceFromContextHookHandler implements ConfirmEditGetGlobalInstanceFromContextHook {

	private SettingsArray $repoSettings;

	public function __construct( SettingsArray $repoSettings ) {
		$this->repoSettings = $repoSettings;
	}

	public function onConfirmEditGetGlobalInstanceFromContext(
		IContextSource $context, string &$action
	): void {
		if ( !$this->repoSettings->getSetting( 'tmpEnableHCaptchaIntegration' ) ) {
			return;
		}
		if ( $context->getTitle()->isSpecial( 'MergeLexemes' ) ) {
			$action = CaptchaTriggers::EDIT;
		}
	}
}
