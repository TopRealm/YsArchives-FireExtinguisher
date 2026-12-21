<?php
/**
 * @license GPL-2.0-or-later
 * @file
 */

namespace MediaWiki\Extension\YsArchivesFireExtinguisher;

use MediaWiki\MediaWikiServices;

/**
 * A single patch applied to MediaWiki core, an extension or a skin.
 *
 * Patches placed in `src/Patch/` are discovered and applied automatically, unless
 * they are listed in $wgYsArchivesFireExtinguisherDisabledPatches. A patch class
 * in that directory must have a constructor without required arguments and must
 * not depend on anything but the service container, since it is instantiated while
 * MediaWiki is still initializing. Classes in that directory that do not implement
 * this interface, and classes that cannot be instantiated, are ignored, so helper
 * classes may live next to the patches.
 *
 * Patches run from the MediaWikiServices hook, while the service container is
 * still being initialized. At that point only wiring may be manipulated:
 *
 * - {@see \Wikimedia\Services\ServiceContainer::defineService()},
 *   {@see \Wikimedia\Services\ServiceContainer::redefineService()} and
 *   {@see \Wikimedia\Services\ServiceContainer::addServiceManipulator()} to add,
 *   replace or wrap services that have not been instantiated yet;
 * - {@see \MediaWiki\HookContainer\HookContainer::register()} to add hook
 *   handlers at runtime;
 * - configuration through {@see \MediaWiki\Config\Config}.
 *
 * A patch must not fetch service instances from the container, because that
 * would instantiate services from incomplete wiring. The exceptions are
 * MainConfig and ConfigFactory, which are safe to read, and HookContainer, which
 * is already instantiated when the patches run and therefore can no longer be
 * replaced or wrapped, only used.
 *
 * @stable to implement
 */
interface Patch {

	/**
	 * Identifier of this patch, unique within the registry.
	 *
	 * @return string
	 */
	public function getName(): string;

	/**
	 * Apply the patch.
	 *
	 * @param MediaWikiServices $services The service container being initialized
	 * @return void
	 */
	public function apply( MediaWikiServices $services ): void;
}
