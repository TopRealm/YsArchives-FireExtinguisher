<?php
/**
 * @license GPL-2.0-or-later
 * @file
 */

namespace MediaWiki\Extension\YsArchivesFireExtinguisher;

use MediaWiki\Extension\YsArchivesFireExtinguisher\Patch\HeaderTabsParsoidSectionTags;
use MediaWiki\Hook\MediaWikiServicesHook;
use MediaWiki\Settings\SettingsBuilder;

/**
 * Hook handlers of this extension.
 */
class Hooks implements MediaWikiServicesHook {

	/**
	 * Register the Parsoid preprocessing handler in $wgHooks.
	 *
	 * Handlers declared in extension.json are collected after global hooks, so
	 * this hook is prepended to the global hook list to make sure it runs before
	 * Header Tabs' ContentAlterParserOutput handler.
	 *
	 * @param array $credits Unused
	 * @param SettingsBuilder $settings Unused
	 * @return void
	 */
	public static function onRegistration( array $credits, SettingsBuilder $settings ): void {
		$handlers = $GLOBALS['wgHooks']['ContentAlterParserOutput'] ?? [];
		array_unshift(
			$handlers,
			[ HeaderTabsParsoidSectionTags::class, 'onContentAlterParserOutput' ]
		);
		$GLOBALS['wgHooks']['ContentAlterParserOutput'] = $handlers;
	}

	/**
	 * Apply the registered patches while the service container is initialized.
	 *
	 * The registry service only reads the bootstrap config, and the patches
	 * themselves only manipulate wiring, so nothing is instantiated from
	 * incomplete wiring here.
	 *
	 * @param \MediaWiki\MediaWikiServices $services
	 * @return void
	 */
	public function onMediaWikiServices( $services ) {
		$services->get( PatchRegistry::SERVICE_NAME )->apply( $services );
	}
}
