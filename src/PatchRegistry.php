<?php
/**
 * @license GPL-2.0-or-later
 * @file
 */

namespace MediaWiki\Extension\YsArchivesFireExtinguisher;

use InvalidArgumentException;
use MediaWiki\Config\Config;
use MediaWiki\MediaWikiServices;
use ReflectionClass;

/**
 * Registry of the patches provided by this extension.
 *
 * Every class in the patch directory ({@see self::PATCH_NAMESPACE}, that is
 * `src/Patch/*.php`) is discovered and applied by default. Patches are disabled
 * through the {@see self::CONFIG_DISABLED} setting, which accepts patch names as
 * returned by {@see Patch::getName()} as well as class names. A patch disabled by
 * class name is never instantiated.
 *
 * Additional patches that live elsewhere are listed in {@see self::CONFIG_PATCHES}.
 *
 * The registry is a service, so other code may inspect it or register further
 * patches through {@see self::register()}. It is created while the service
 * container is still being initialized (see {@see Hooks}), therefore it reads its
 * configuration from the bootstrap config and never touches any other service.
 * Reading MainConfig or ConfigFactory here would instantiate them before the
 * patches run, and patches could no longer wrap those services.
 */
final class PatchRegistry {

	/** Service name, for use with MediaWikiServices::get(). */
	public const SERVICE_NAME = 'YsArchivesFireExtinguisher.PatchRegistry';

	/** Configuration key of the global on/off switch. */
	public const CONFIG_ENABLED = 'YsArchivesFireExtinguisherEnabled';

	/** Configuration key of the list of disabled patches. */
	public const CONFIG_DISABLED = 'YsArchivesFireExtinguisherDisabledPatches';

	/** Configuration key of the list of additional patches. */
	public const CONFIG_PATCHES = 'YsArchivesFireExtinguisherPatches';

	/** Namespace of the patches that are enabled by default. */
	public const PATCH_NAMESPACE = __NAMESPACE__ . '\\Patch';

	/** @var array<string,Patch> Registered patches, keyed by name, in registration order. */
	private array $patches = [];

	/** @var array<string,true> Names of the patches already applied by this instance. */
	private array $applied = [];

	/** @var array<string,true> Identifiers of the patches that were skipped as disabled. */
	private array $disabled = [];

	/** @var array<string,true> Classes already taken from the pending entries. */
	private array $seenClasses = [];

	/** @var array<int,Patch|string> Discovered and configured patches, not processed yet. */
	private array $pending;

	/** @var array<string,true> Configured disabled identifiers. */
	private array $disabledIdentifiers;

	/** @var bool Whether patches are applied at all. */
	private bool $enabled;

	/** @var string Directory holding the patches that are enabled by default. */
	private string $patchDir;

	/**
	 * @param Config $config Bootstrap configuration
	 * @param string|null $patchDir Directory holding the default patches, defaults to `src/Patch`
	 */
	public function __construct( Config $config, ?string $patchDir = null ) {
		$this->patchDir = $patchDir ?? __DIR__ . '/Patch';

		// The extension defaults live in extension.json; the fallbacks below only
		// keep the registry usable when it is wired into a container whose config
		// does not define these settings.
		$this->enabled = !$config->has( self::CONFIG_ENABLED )
			|| (bool)$config->get( self::CONFIG_ENABLED );

		$this->disabledIdentifiers = [];
		foreach ( $config->has( self::CONFIG_DISABLED ) ? (array)$config->get( self::CONFIG_DISABLED ) : [] as $entry ) {
			if ( !is_string( $entry ) || $entry === '' ) {
				throw new InvalidArgumentException(
					'Disabled patch entries must be patch names or class names, got ' . get_debug_type( $entry )
				);
			}
			$this->disabledIdentifiers[$entry] = true;
		}

		$configured = $config->has( self::CONFIG_PATCHES )
			? (array)$config->get( self::CONFIG_PATCHES )
			: [];

		$this->pending = array_merge( $this->discoverPatchClasses(), $configured );
	}

	/**
	 * Register a patch.
	 *
	 * @param Patch $patch
	 * @return void
	 * @throws InvalidArgumentException If a patch with the same name is already registered
	 */
	public function register( Patch $patch ): void {
		$name = $patch->getName();
		if ( isset( $this->patches[$name] ) ) {
			throw new InvalidArgumentException( "Patch '$name' is already registered" );
		}

		$this->patches[$name] = $patch;
		$this->seenClasses[$patch::class] = true;
	}

	/**
	 * Apply every registered patch that has not been applied yet.
	 *
	 * Patches are applied in registration order: patches registered through
	 * {@see self::register()} before this method runs come first, then the
	 * discovered patches in alphabetical order of their class names, then the
	 * patches listed in {@see self::CONFIG_PATCHES} in the order given there.
	 * Disabled patches are skipped. Exceptions raised by a patch are not caught,
	 * so that a broken patch is noticed instead of being silently ignored.
	 *
	 * @param MediaWikiServices $services The service container being initialized
	 * @return void
	 */
	public function apply( MediaWikiServices $services ): void {
		if ( !$this->enabled ) {
			return;
		}

		$pending = $this->pending;
		$this->pending = [];

		foreach ( $pending as $entry ) {
			if ( !$entry instanceof Patch && !is_string( $entry ) ) {
				throw new InvalidArgumentException(
					'Patch entries must be patch instances or class names, got ' . get_debug_type( $entry )
				);
			}

			$class = $entry instanceof Patch ? $entry::class : $entry;
			if ( isset( $this->seenClasses[$class] ) ) {
				continue;
			}
			$this->seenClasses[$class] = true;

			if ( isset( $this->disabledIdentifiers[$class] ) ) {
				$this->disabled[$class] = true;
				continue;
			}

			$patch = $entry instanceof Patch ? $entry : $this->newPatch( $class );

			if ( isset( $this->disabledIdentifiers[$patch->getName()] ) ) {
				$this->disabled[$patch->getName()] = true;
				continue;
			}

			$this->register( $patch );
		}

		foreach ( $this->patches as $name => $patch ) {
			if ( isset( $this->applied[$name] ) ) {
				continue;
			}

			$class = $patch::class;
			if ( isset( $this->disabledIdentifiers[$class] ) ) {
				$this->disabled[$class] = true;
				continue;
			}
			if ( isset( $this->disabledIdentifiers[$name] ) ) {
				$this->disabled[$name] = true;
				continue;
			}

			$patch->apply( $services );
			$this->applied[$name] = true;
		}
	}

	/**
	 * Whether patches are applied at all, as controlled by {@see self::CONFIG_ENABLED}.
	 *
	 * @return bool
	 */
	public function isEnabled(): bool {
		return $this->enabled;
	}

	/**
	 * Identifiers of the patches that have not been processed by {@see self::apply()} yet.
	 *
	 * Before apply() runs, and while patches are disabled globally, this returns the
	 * discovered and configured patches in processing order. Patches that are only known
	 * by class name are not instantiated here, so their class names are returned.
	 *
	 * @return string[]
	 */
	public function getPendingPatchNames(): array {
		$identifiers = [];
		$seenClasses = $this->seenClasses;
		foreach ( $this->pending as $entry ) {
			if ( $entry instanceof Patch ) {
				$class = $entry::class;
				if ( isset( $seenClasses[$class] ) ) {
					continue;
				}
				$seenClasses[$class] = true;
				$identifiers[] = $entry->getName();
			} elseif ( is_string( $entry ) ) {
				if ( isset( $seenClasses[$entry] ) ) {
					continue;
				}
				$seenClasses[$entry] = true;
				$identifiers[] = $entry;
			}
		}
		return $identifiers;
	}

	/**
	 * Names of all registered patches, in registration order.
	 *
	 * Discovered and configured patches are only registered once {@see self::apply()} runs.
	 *
	 * @return string[]
	 */
	public function getPatchNames(): array {
		return array_keys( $this->patches );
	}

	/**
	 * Names of the patches applied by this instance, in application order.
	 *
	 * @return string[]
	 */
	public function getAppliedPatchNames(): array {
		return array_keys( $this->applied );
	}

	/**
	 * Identifiers of the patches that were skipped because they are disabled.
	 *
	 * @return string[] Patch names or class names, whichever matched the configuration
	 */
	public function getDisabledPatchNames(): array {
		return array_keys( $this->disabled );
	}

	/**
	 * Find the patches that are enabled by default.
	 *
	 * Files in the patch directory whose class does not implement {@see Patch},
	 * and classes that cannot be instantiated, are ignored, so that helper classes
	 * may live next to the patches.
	 *
	 * @return string[] Class names, in alphabetical order
	 */
	private function discoverPatchClasses(): array {
		$files = glob( $this->patchDir . '/*.php' );
		if ( $files === false ) {
			return [];
		}

		$classes = [];
		foreach ( $files as $file ) {
			$class = self::PATCH_NAMESPACE . '\\' . basename( $file, '.php' );
			if ( !class_exists( $class ) || !is_subclass_of( $class, Patch::class ) ) {
				continue;
			}

			if ( !( new ReflectionClass( $class ) )->isInstantiable() ) {
				continue;
			}

			$classes[] = $class;
		}

		sort( $classes );
		return $classes;
	}

	/**
	 * Turn a class name into a patch object.
	 *
	 * @param string $class
	 * @return Patch
	 * @throws InvalidArgumentException If the class is not a usable patch
	 */
	private function newPatch( string $class ): Patch {
		if ( !class_exists( $class ) ) {
			throw new InvalidArgumentException( "Patch class '$class' does not exist" );
		}

		if ( !is_subclass_of( $class, Patch::class ) ) {
			throw new InvalidArgumentException( "Class $class does not implement " . Patch::class );
		}

		$reflection = new ReflectionClass( $class );
		if ( !$reflection->isInstantiable() ) {
			throw new InvalidArgumentException( "Patch class $class is not instantiable" );
		}

		$constructor = $reflection->getConstructor();
		if ( $constructor !== null && $constructor->getNumberOfRequiredParameters() > 0 ) {
			throw new InvalidArgumentException(
				"Patch class $class must have a constructor without required arguments"
			);
		}

		return new $class();
	}
}
