<?php
/**
 * Markdown → HTML for platforms that accept only HTML.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * The part of Markdown our articles use: headings, paragraphs, fenced code, lists, tables, quotes, rules,
 * images, links, bold, italic, inline code, raw HTML blocks. Pure.
 */
final class Markdown_Html {

	private const LIST_ITEM = '/^( *)([-*+]|\d{1,9}[.)])\s+(.*)$/u';

	/**
	 * @param string $markdown Markdown.
	 */
	public static function convert( string $markdown ): string {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $markdown );

		return self::blocks( explode( "\n", $text ) );
	}

	/**
	 * @param array<int, string> $lines Lines.
	 */
	private static function blocks( array $lines ): string {
		$out   = array();
		$count = count( $lines );
		$i     = 0;
		while ( $i < $count ) {
			$line = $lines[ $i ];
			if ( '' === trim( $line ) ) {
				++$i;
				continue;
			}

			if ( preg_match( '/^ {0,3}(`{3,}|~{3,})\s*([\w+#.-]*)/', $line, $m ) ) {
				$code  = array();
				$close = '/^ {0,3}' . preg_quote( $m[1][0], '/' ) . '{' . strlen( $m[1] ) . ',}\s*$/';
				for ( ++$i; $i < $count && ! preg_match( $close, $lines[ $i ] ); ++$i ) {
					$code[] = $lines[ $i ];
				}
				++$i;
				$class = '' !== $m[2] ? ' class="language-' . self::escape( $m[2] ) . '"' : '';
				$out[] = '<pre><code' . $class . '>' . self::escape( implode( "\n", $code ) ) . "\n</code></pre>";
				continue;
			}

			if ( preg_match( '/^ {0,3}(#{1,6})\s+(.*?)\s*#*\s*$/u', $line, $m ) ) {
				$level = strlen( $m[1] );
				$out[] = "<h{$level}>" . self::inline( $m[2] ) . "</h{$level}>";
				++$i;
				continue;
			}

			if ( preg_match( '/^ {0,3}([-*_])(?:\s*\1){2,}\s*$/', $line ) ) {
				$out[] = '<hr>';
				++$i;
				continue;
			}

			if ( self::is_table( $lines, $i ) ) {
				$rows = array();
				for ( ; $i < $count && false !== strpos( $lines[ $i ], '|' ) && '' !== trim( $lines[ $i ] ); ++$i ) {
					$rows[] = $lines[ $i ];
				}
				$out[] = self::table( $rows );
				continue;
			}

			if ( preg_match( '/^ {0,3}>/', $line ) ) {
				$quote = array();
				for ( ; $i < $count && '' !== trim( $lines[ $i ] ); ++$i ) {
					$quote[] = (string) preg_replace( '/^ {0,3}> ?/', '', $lines[ $i ] );
				}
				$out[] = '<blockquote>' . self::blocks( $quote ) . '</blockquote>';
				continue;
			}

			if ( preg_match( self::LIST_ITEM, $line ) ) {
				$out[] = self::items( $lines, $i );
				continue;
			}

			// Raw HTML goes as it is until an empty line.
			$raw  = (bool) preg_match( '~^ {0,3}</?[a-z][a-z0-9]*[\s/>]~i', $line );
			$part = array();
			do {
				$part[] = $raw ? $lines[ $i ] : ltrim( $lines[ $i ] );
				++$i;
			} while ( $i < $count && '' !== trim( $lines[ $i ] ) && ( $raw || ! self::starts_block( $lines, $i ) ) );
			$out[] = $raw ? implode( "\n", $part ) : '<p>' . self::inline( implode( "\n", $part ) ) . '</p>';
		}

		return implode( "\n", $out );
	}

	/**
	 * Whether a line ends the paragraph above it.
	 *
	 * @param array<int, string> $lines Lines.
	 * @param int                $i     Line.
	 */
	private static function starts_block( array $lines, int $i ): bool {
		return (bool) preg_match( '/^ {0,3}(#{1,6}\s|`{3}|~{3}|>|[-*+]\s+\S|1[.)]\s+\S)/', $lines[ $i ] ) || self::is_table( $lines, $i );
	}

	/**
	 * One list with its nested blocks.
	 *
	 * @param array<int, string> $lines Lines.
	 * @param int                $i     First line; moved behind the list.
	 */
	private static function items( array $lines, int &$i ): string {
		preg_match( self::LIST_ITEM, $lines[ $i ], $m );
		$indent  = strlen( $m[1] );
		$ordered = ctype_digit( $m[2][0] );
		$start   = (int) $m[2];
		$count   = count( $lines );
		$items   = array();
		$loose   = false;

		while ( $i < $count ) {
			$line = $lines[ $i ];
			if ( '' === trim( $line ) ) {
				$next = $i;
				while ( $next < $count && '' === trim( $lines[ $next ] ) ) {
					++$next;
				}
				// The list goes on only with the next item or an indented block.
				$goes = $next < $count && ( strspn( $lines[ $next ], ' ' ) > $indent || self::is_sibling( $lines[ $next ], $indent, $ordered ) );
				if ( ! $goes ) {
					break;
				}
				$loose                             = true;
				$items[ count( $items ) - 1 ][] = '';
				$i                                 = $next;
				continue;
			}
			if ( self::is_sibling( $line, $indent, $ordered ) ) {
				preg_match( self::LIST_ITEM, $line, $m );
				$items[] = array( (string) preg_replace( array( '/^\[ \]\s/', '/^\[[xX]\]\s/' ), array( '☐ ', '☑ ' ), $m[3] ) );
			} elseif ( strspn( $line, ' ' ) > $indent ) {
				$items[ count( $items ) - 1 ][] = (string) preg_replace( '/^ {1,' . ( $indent + strlen( $m[2] ) + 1 ) . '}/', '', $line );
			} elseif ( preg_match( self::LIST_ITEM, $line ) || self::starts_block( $lines, $i ) ) {
				break;
			} else {
				$items[ count( $items ) - 1 ][] = $line;
			}
			++$i;
		}

		$html = '';
		foreach ( $items as $item ) {
			$body = self::blocks( $item );
			// A tight item has no paragraph around its first line.
			$html .= '<li>' . ( $loose ? $body : (string) preg_replace( '~^<p>(.*?)</p>~s', '$1', $body ) ) . "</li>\n";
		}
		$tag = $ordered ? 'ol' : 'ul';

		return '<' . $tag . ( $ordered && $start > 1 ? ' start="' . $start . '"' : '' ) . ">\n" . $html . '</' . $tag . '>';
	}

	/**
	 * @param string $line    Line.
	 * @param int    $indent  Indent of the list.
	 * @param bool   $ordered Numbered list.
	 */
	private static function is_sibling( string $line, int $indent, bool $ordered ): bool {
		return preg_match( self::LIST_ITEM, $line, $m ) && strlen( $m[1] ) === $indent && ctype_digit( $m[2][0] ) === $ordered;
	}

	/**
	 * @param array<int, string> $lines Lines.
	 * @param int                $i     Line.
	 */
	private static function is_table( array $lines, int $i ): bool {
		return false !== strpos( $lines[ $i ], '|' )
			&& isset( $lines[ $i + 1 ] )
			&& false !== strpos( $lines[ $i + 1 ], '|' )
			&& (bool) preg_match( '/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $lines[ $i + 1 ] );
	}

	/**
	 * @param array<int, string> $rows Header, divider, rows.
	 */
	private static function table( array $rows ): string {
		$head = self::cells( $rows[0] );
		$html = '<table><thead><tr>';
		foreach ( $head as $cell ) {
			$html .= '<th>' . self::inline( $cell ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( array_slice( $rows, 2 ) as $row ) {
			$html .= '<tr>';
			foreach ( array_slice( array_pad( self::cells( $row ), count( $head ), '' ), 0, count( $head ) ) as $cell ) {
				$html .= '<td>' . self::inline( $cell ) . '</td>';
			}
			$html .= '</tr>';
		}

		return $html . '</tbody></table>';
	}

	/**
	 * Cells of a row: "\|" is a character, not a border.
	 *
	 * @param string $row Row.
	 * @return array<int, string>
	 */
	private static function cells( string $row ): array {
		$row   = (string) preg_replace( '/^\s*\||(?<!\\\\)\|\s*$/', '', $row );
		$cells = (array) preg_split( '/(?<!\\\\)\|/', $row );

		return array_map( static fn( $cell ): string => trim( str_replace( '\\|', '|', (string) $cell ) ), $cells );
	}

	/**
	 * @param string $text Text of one block.
	 */
	private static function inline( string $text ): string {
		$kept = array();
		$keep = static function ( string $html ) use ( &$kept ): string {
			$kept[] = $html;

			return "\x02" . ( count( $kept ) - 1 ) . "\x03";
		};

		$text = (string) preg_replace_callback(
			'/(?<!`)(`+)(?!`)(.+?)(?<!`)\1(?!`)/s',
			static function ( array $m ) use ( $keep ): string {
				$code = str_replace( "\n", ' ', $m[2] );
				$code = preg_match( '/^ .*[^ ].* $/', $code ) ? substr( $code, 1, -1 ) : $code;

				return $keep( '<code>' . self::escape( $code ) . '</code>' );
			},
			$text
		);
		$text = (string) preg_replace_callback( '/\\\\([\\\\`*_{}\[\]()#+.!|<>~-])/', static fn( array $m ): string => $keep( self::escape( $m[1] ) ), $text );
		$text = (string) preg_replace_callback( '~<(https?://[^\s<>]+)>~', static fn( array $m ): string => $keep( self::link( $m[1], self::escape( $m[1] ) ) ), $text );
		$text = (string) preg_replace_callback( '~</?[a-z][a-z0-9]*(?:\s+[a-z-]+(?:="[^"<>]*")?)*\s*/?>~i', static fn( array $m ): string => $keep( $m[0] ), $text );

		$text = self::escape( $text );
		$url  = '((?:[^\s()]|\([^\s()]*\))+)(?:\s+&quot;(.*?)&quot;)?';
		$text = (string) preg_replace_callback(
			'/!\[([^\]]*)\]\(' . $url . '\)/u',
			static fn( array $m ): string => $keep( '<img src="' . $m[2] . '" alt="' . $m[1] . '">' ),
			$text
		);
		$text = (string) preg_replace_callback(
			'/\[((?:[^\[\]]|\[[^\[\]]*\])+)\]\(' . $url . '\)/u',
			// The address is set aside, the words still get bold and italic. An address inside the words is not a second link.
			static function ( array $m ) use ( $keep ): string {
				$words = (string) preg_replace_callback( '~https?://[^\s]+~', static fn( array $u ): string => $keep( $u[0] ), $m[1] );

				return preg_match( '/^(?:javascript|data|vbscript):/i', $m[2] ) ? $words : $keep( '<a href="' . $m[2] . '">' ) . $words . $keep( '</a>' );
			},
			$text
		);
		$text = (string) preg_replace_callback( '~(?<![\w/"=])https?://[^\s<\x02\x03]*[^\s<\x02\x03.,;:!?)\]*_]~', static fn( array $m ): string => $keep( '<a href="' . $m[0] . '">' . $m[0] . '</a>' ), $text );

		$text = (string) preg_replace( '/\*\*(?=\S)(.+?)(?<=\S)\*\*/su', '<strong>$1</strong>', $text );
		$text = (string) preg_replace( '/(?<!\w)__(?=\S)(.+?)(?<=\S)__(?!\w)/su', '<strong>$1</strong>', $text );
		$text = (string) preg_replace( '/(?<![\w*])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![\w*])/su', '<em>$1</em>', $text );
		$text = (string) preg_replace( '/(?<!\w)_(?=[^\s_])(.+?)(?<=[^\s_])_(?!\w)/su', '<em>$1</em>', $text );
		$text = (string) preg_replace( '/~~(?=\S)(.+?)(?<=\S)~~/su', '<del>$1</del>', $text );
		$text = (string) preg_replace( '/(?: {2,}|\\\\)\n/', "<br>\n", $text );

		// A kept piece may hold another one: code inside an image title, for example.
		for ( $pass = 0; $pass < 3 && false !== strpos( $text, "\x02" ); ++$pass ) {
			$text = (string) preg_replace_callback( '/\x02(\d+)\x03/', static fn( array $m ): string => (string) ( $kept[ (int) $m[1] ] ?? '' ), $text );
		}

		return trim( $text );
	}

	/**
	 * @param string $url  Address.
	 * @param string $html Escaped words.
	 */
	private static function link( string $url, string $html ): string {
		return '<a href="' . self::escape( $url ) . '">' . $html . '</a>';
	}

	/**
	 * @param string $text Text.
	 */
	private static function escape( string $text ): string {
		return htmlspecialchars( $text, ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8', true );
	}
}
