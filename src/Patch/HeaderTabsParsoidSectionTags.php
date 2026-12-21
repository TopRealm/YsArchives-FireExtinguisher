<?php

/**
 * @license GPL-2.0-or-later
 * @file
 */

namespace MediaWiki\Extension\YsArchivesFireExtinguisher\Patch;

use MediaWiki\Extension\YsArchivesFireExtinguisher\Patch;
use MediaWiki\Extension\YsArchivesFireExtinguisher\PatchRegistry;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOutput;

/**
 * Keep Header Tabs from breaking Parsoid tags whose attributes contain `>`.
 *
 * Parsoid wraps headings in <section> elements and stores JSON in attributes
 * such as data-mw. When serializing single-quoted attribute values, Parsoid
 * escapes `<`, `&` and `'`, but not `>`, so a data-mw value containing an HTML
 * snippet such as `&lt;div>` also contains a raw `>`.
 *
 * Header Tabs removes the <section> wrappers with `/<section\b[^>]*>/`, which
 * stops at the first `>`. For such a section tag, the regex cuts the tag in the
 * middle of its data-mw attribute and leaves the rest of the attribute value as
 * visible text in the tab content; because Header Tabs splits the page at <h1>
 * headings afterwards, that text appears in the tab before the heading.
 *
 * Escaping those `>` characters as `&gt;` before Header Tabs runs keeps the
 * decoded attribute value unchanged while letting Header Tabs match the whole
 * tag. The same is done for <h1>–<h6>, which Header Tabs also matches with `[^>]*`.
 *
 * @see \HeaderTabs::unwrapParsoidSections()
 */
class HeaderTabsParsoidSectionTags implements Patch {

	/** Patch name, for use with $wgYsArchivesFireExtinguisherDisabledPatches. */
	public const PATCH_NAME = 'headertabs-parsoid-section-tags';

	/**
	 * Matches a <section> or <h1>–<h6> start tag, respecting quoted attribute
	 * values. Parsoid escapes the quote character that delimits an attribute,
	 * so the other quote character and `>` may appear literally in the value.
	 */
	private const TAG_WITH_ATTRIBUTES = '#<(section|h[1-6])\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#i';

	/**
	 * @return string
	 */
	public function getName(): string {
		return self::PATCH_NAME;
	}

	/**
	 * @param MediaWikiServices $services
	 * @return void
	 */
	public function apply( MediaWikiServices $services ): void {
		// The preprocessing handler is registered on ContentAlterParserOutput at
		// extension registration time so that it runs before Header Tabs' own
		// handler; see Hooks::onRegistration().
	}

	/**
	 * Escape raw `>` characters inside the attributes of tags Header Tabs parses.
	 *
	 * @param string $html
	 * @return string
	 */
	public static function escapeTagAttributeDelimiters( string $html ): string {
		if ( stripos( $html, '<section' ) === false && !preg_match( '#<h[1-6]\b#i', $html ) ) {
			return $html;
		}

		$escaped = preg_replace_callback(
			self::TAG_WITH_ATTRIBUTES,
			static fn ( array $matches ): string =>
				'<' . $matches[1] . str_replace( '>', '&gt;', $matches[2] ) . '>',
			$html
		);

		return $escaped ?? $html;
	}

	/**
	 * Preprocess Parsoid output before Header Tabs builds its tabs.
	 *
	 * Registered as a legacy `$wgHooks` handler (see Hooks::onRegistration()) so
	 * that it runs before handlers declared in Header Tabs' extension.json.
	 *
	 * @param mixed $content Unused
	 * @param mixed $title Unused
	 * @param ParserOutput $parserOutput
	 * @return void
	 */
	public static function onContentAlterParserOutput( $content, $title, $parserOutput ): void {
		if ( !$parserOutput->hasText() ) {
			return;
		}

		$registry = MediaWikiServices::getInstance()->get( PatchRegistry::SERVICE_NAME );
		if ( !in_array( self::PATCH_NAME, $registry->getAppliedPatchNames(), true ) ) {
			return;
		}

		$text = $parserOutput->getContentHolderText();
		$cleaned = self::escapeTagAttributeDelimiters( $text );
		if ( $cleaned !== $text ) {
			$parserOutput->setContentHolderText( $cleaned );
		}
	}
}
