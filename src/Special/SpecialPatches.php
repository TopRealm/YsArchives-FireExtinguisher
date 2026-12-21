<?php
/**
 * @license GPL-2.0-or-later
 * @file
 */

namespace MediaWiki\Extension\YsArchivesFireExtinguisher\Special;

use MediaWiki\Extension\YsArchivesFireExtinguisher\PatchRegistry;
use MediaWiki\Html\Html;
use MediaWiki\Message\Message;
use MediaWiki\SpecialPage\SpecialPage;

/**
 * Read-only special page listing the enabled and disabled patches of this extension.
 */
class SpecialPatches extends SpecialPage {

	private PatchRegistry $registry;

	/**
	 * @param PatchRegistry $registry
	 */
	public function __construct( PatchRegistry $registry ) {
		parent::__construct( 'Patches' );
		$this->registry = $registry;
	}

	/**
	 * @return Message
	 */
	public function getDescription() {
		return $this->msg( 'ysarchivesfireextinguisher-patches' );
	}

	/**
	 * @param string|null $subPage
	 */
	public function execute( $subPage ) {
		$this->setHeaders();
		$this->checkPermissions();
		$this->outputHeader( 'ysarchivesfireextinguisher-patches-summary' );

		$out = $this->getOutput();
		$enabled = $this->registry->getAppliedPatchNames();
		$disabled = $this->registry->getDisabledPatchNames();

		if ( !$this->registry->isEnabled() ) {
			$out->addWikiMsg( 'ysarchivesfireextinguisher-patches-globally-disabled' );
			$disabled = array_values( array_unique( array_merge(
				$disabled,
				$this->registry->getPatchNames(),
				$this->registry->getPendingPatchNames()
			) ) );
		}

		$out->addHTML(
			$this->buildSection(
				'ysarchivesfireextinguisher-patches-enabled',
				'ysarchivesfireextinguisher-patches-enabled-empty',
				'mw-ysarchivesfireextinguisher-enabled-patches',
				$enabled
			) .
			$this->buildSection(
				'ysarchivesfireextinguisher-patches-disabled',
				'ysarchivesfireextinguisher-patches-disabled-empty',
				'mw-ysarchivesfireextinguisher-disabled-patches',
				$disabled
			)
		);
	}

	/**
	 * @inheritDoc
	 */
	protected function getGroupName() {
		return 'wiki';
	}

	/**
	 * @param string $headingMsg
	 * @param string $emptyMsg
	 * @param string $id
	 * @param string[] $patchNames
	 * @return string
	 */
	private function buildSection(
		string $headingMsg,
		string $emptyMsg,
		string $id,
		array $patchNames
	): string {
		if ( $patchNames === [] ) {
			$contents = Html::element( 'p', [], $this->msg( $emptyMsg )->text() );
		} else {
			$items = '';
			foreach ( $patchNames as $name ) {
				$items .= Html::rawElement( 'li', [], Html::element( 'code', [], $name ) );
			}
			$contents = Html::rawElement( 'ul', [], $items );
		}

		return Html::rawElement(
			'div',
			[ 'class' => 'mw-ysarchivesfireextinguisher-patches-section' ],
			Html::element(
				'h2',
				[ 'id' => $id ],
				$this->msg( $headingMsg, count( $patchNames ) )->text()
			) . $contents
		);
	}
}
