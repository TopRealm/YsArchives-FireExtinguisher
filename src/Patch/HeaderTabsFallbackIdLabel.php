<?php

/**
 * @license GPL-2.0-or-later
 * @file
 */

namespace MediaWiki\Extension\YsArchivesFireExtinguisher\Patch;

use MediaWiki\Extension\YsArchivesFireExtinguisher\Patch;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOutput;

/**
 * Remove the Parsoid fallback anchors that Header Tabs prints inside its tab labels.
 *
 * Parsoid renders a heading as
 * `<h1 id="欢迎"><span id=".E6.AC.A2.E8.BF.8E" typeof="mw:FallbackId"></span>欢迎</h1>`.
 * The empty span is a legacy anchor for percent-encoded `#anchor` links and stays
 * invisible on a normal page.
 *
 * Header Tabs passes the whole inner HTML of a first-level heading to OOUI as a plain
 * string label, so OOUI escapes it and the anchor becomes literal text in the tab bar:
 *
 *     &lt;span id=&quot;.E6.AC.A2.E8.BF.8E&quot; typeof=&quot;mw:FallbackId&quot;&gt;&lt;/span&gt;欢迎
 *
 * The same string is repeated in the `data-ooui` infusion config, which the client-side
 * widget re-renders the labels from. Both escaped copies are removed; the unescaped
 * anchors in the page body are left alone, so old-style section links keep working.
 *
 * @see \HeaderTabs::replaceFirstLevelHeaders()
 */
class HeaderTabsFallbackIdLabel implements Patch {

	/** Marker of the widget Header Tabs builds. */
	private const WIDGET_MARKER = 'id="headertabs"';

	/** Attribute Parsoid puts on fallback anchors. */
	private const FALLBACK_ID = 'mw:FallbackId';

	/**
	 * An HTML-escaped, empty `mw:FallbackId` span. Quotes may appear as `&quot;` in
	 * element content or as `\"` inside the `data-ooui` config, and the closing tag may
	 * carry the backslash that `json_encode()` adds there.
	 */
	private const ESCAPED_SPAN = '#&lt;span(?:(?!&gt;)[\s\S])*?mw:FallbackId'
		. '(?:(?!&gt;)[\s\S])*?&gt;&lt;\\\\?/span&gt;#';

	/** An OOUI label element and its content. */
	private const LABEL = '#(<span\b[^>]*\bclass=(["\'])[^"\']*\boo-ui-labelElement-label\b[^"\']*\2[^>]*>)'
		. '([\s\S]*?)(</span>)#';

	/** The value of an OOUI infusion config attribute, which OOUI always quotes with `'`. */
	private const INFUSION = '#(\bdata-ooui=\')([\s\S]*?)(\')#';

	/**
	 * @return string
	 */
	public function getName(): string {
		return 'headertabs-fallbackid-label';
	}

	/**
	 * @param MediaWikiServices $services
	 * @return void
	 */
	public function apply( MediaWikiServices $services ): void {
		// Registered at runtime, so these handlers run after the ones Header Tabs
		// declares in its extension.json, i.e. after the tab widget has been built.
		$hookContainer = $services->getHookContainer();

		// Runs before the result is written to the parser cache.
		$hookContainer->register(
			'ContentAlterParserOutput',
			[ $this, 'onContentAlterParserOutput' ]
		);

		// Also covers parser output that was cached before this patch existed.
		$hookContainer->register(
			'ParserOutputPostCacheTransform',
			[ $this, 'onParserOutputPostCacheTransform' ]
		);
	}

	/**
	 * @param mixed $content Unused
	 * @param mixed $title Unused
	 * @param ParserOutput $parserOutput
	 * @return void
	 */
	public function onContentAlterParserOutput( $content, $title, $parserOutput ): void {
		if ( !$parserOutput->hasText() ) {
			return;
		}

		$text = $parserOutput->getContentHolderText();
		$cleaned = self::cleanTabs( $text );
		if ( $cleaned !== $text ) {
			$parserOutput->setContentHolderText( $cleaned );
		}
	}

	/**
	 * @param ParserOutput $parserOutput Unused
	 * @param string &$text
	 * @param array &$options Unused
	 * @return void
	 */
	public function onParserOutputPostCacheTransform( $parserOutput, &$text, &$options ): void {
		$text = self::cleanTabs( $text );
	}

	/**
	 * Strip escaped fallback anchors from the tab labels of a rendered page.
	 *
	 * @param string $html
	 * @return string
	 */
	public static function cleanTabs( string $html ): string {
		if ( !str_contains( $html, self::WIDGET_MARKER ) || !str_contains( $html, self::FALLBACK_ID ) ) {
			return $html;
		}

		// Everything before the widget belongs to the page itself and is left untouched.
		$start = strpos( $html, self::WIDGET_MARKER );
		$above = substr( $html, 0, $start );
		$tabs = substr( $html, $start );

		$cleaned = preg_replace_callback(
			self::LABEL,
			static fn ( array $matches ): string => $matches[1]
				. preg_replace( self::ESCAPED_SPAN, '', $matches[3] )
				. $matches[4],
			$tabs
		);
		if ( $cleaned === null ) {
			return $html;
		}

		$cleaned = preg_replace_callback(
			self::INFUSION,
			static fn ( array $matches ): string => $matches[1]
				. preg_replace( self::ESCAPED_SPAN, '', $matches[2] )
				. $matches[3],
			$cleaned
		);
		if ( $cleaned === null ) {
			return $html;
		}

		return $above . $cleaned;
	}
}
