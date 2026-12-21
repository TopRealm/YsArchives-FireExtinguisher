<?php
/**
 * Service wiring for the YsArchivesFireExtinguisher extension.
 *
 * This file returns the array loaded by MediaWikiServices.
 *
 * @license GPL-2.0-or-later
 * @file
 */

use MediaWiki\Extension\YsArchivesFireExtinguisher\PatchRegistry;
use MediaWiki\MediaWikiServices;

return [
	PatchRegistry::SERVICE_NAME => static function ( MediaWikiServices $services ): PatchRegistry {
		// This service may be created from the MediaWikiServices hook, while the
		// container is still initializing. Only the bootstrap config is read here:
		// fetching MainConfig or ConfigFactory would instantiate them before the
		// patches run, and patches could no longer wrap those services.
		return new PatchRegistry( $services->getBootstrapConfig() );
	},
];
