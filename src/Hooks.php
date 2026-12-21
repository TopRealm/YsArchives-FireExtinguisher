<?php
/**
 * @license GPL-2.0-or-later
 * @file
 */

namespace MediaWiki\Extension\YsArchivesFireExtinguisher;

use MediaWiki\Hook\MediaWikiServicesHook;

/**
 * Hook handlers of this extension.
 */
class Hooks implements MediaWikiServicesHook {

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
