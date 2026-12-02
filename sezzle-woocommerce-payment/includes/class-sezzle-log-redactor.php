<?php

/**
 * Removes merchant credentials and shopper personal data from what the plugin logs.
 *
 * The Sezzle log is uploaded to Sezzle when a payment fails, merchants send it to support, and
 * anyone with access to the store's admin or server can read it, so anything written to it must
 * be assumed to leave the merchant's control. Redaction happens at the log sink and again when
 * the log is uploaded, because there are many call sites and one that forgets leaks a
 * credential, and because a log file can hold lines an earlier plugin version wrote in clear.
 *
 * Keys are matched on their trailing words, the same rules the Magento 2 extension and the
 * Sezzle gateway apply (MERCHANT-6682): private_key, privateKey and X-Private-Key all end in
 * "private key", billing_city ends in "city" and capacity does not. Booleans and nulls are kept
 * whatever their key, so flags such as send_email stay readable. Has no WordPress dependencies.
 */
class Sezzle_Log_Redactor {

	/**
	 * Written in place of a removed value. Also what the gateway recognizes as already redacted.
	 */
	const REDACTED = '[redacted]';

	/**
	 * Written in place of text whose redaction failed. Dropping it is the safe direction.
	 */
	const REDACTION_FAILED = '[redacted: redaction failed]';

	/**
	 * Key endings for merchant credentials. A credential key holding an object is walked into
	 * rather than dropped whole: Sezzle's "authorization" and "tokenize" objects carry the
	 * approval flag and expiry support reads, next to the one leaf that is secret. The public key
	 * is not a secret, but this plugin has always redacted it and keeps doing so.
	 */
	const CREDENTIAL_KEY_SUFFIXES = array(
		array( 'private', 'key' ),
		array( 'public', 'key' ),
		array( 'token' ),
		array( 'access', 'token' ),
		array( 'refresh', 'token' ),
		array( 'authorization' ),
		array( 'password' ),
		array( 'secret' ),
		array( 'api', 'key' ),
		array( 'nonce' ),
	);

	/**
	 * Key endings for shopper data and shopper session identifiers. A bare "name" is not listed:
	 * outside an address it names a cart item or a shipping method, which support reads. City is
	 * listed with the street and postal code; state and country stay, for tax and shipping
	 * diagnosis.
	 */
	const PERSONAL_KEY_SUFFIXES = array(
		array( 'email' ),
		array( 'first', 'name' ),
		array( 'last', 'name' ),
		array( 'middle', 'name' ),
		array( 'full', 'name' ),
		array( 'customer', 'name' ),
		array( 'billing', 'name' ),
		array( 'shipping', 'name' ),
		array( 'phone' ),
		array( 'phone', 'number' ),
		array( 'telephone' ),
		array( 'mobile' ),
		array( 'fax' ),
		array( 'dob' ),
		array( 'date', 'of', 'birth' ),
		array( 'birth', 'date' ),
		array( 'birthday' ),
		array( 'gender' ),
		array( 'street' ),
		array( 'street', '1' ),
		array( 'street', '2' ),
		array( 'street', '3' ),
		array( 'line', '1' ),
		array( 'line', '2' ),
		array( 'line', '3' ),
		array( 'address', '1' ),
		array( 'address', '2' ),
		array( 'city' ),
		array( 'postcode' ),
		array( 'postal' ),
		array( 'postal', 'code' ),
		array( 'zip' ),
		array( 'zip', 'code' ),
		array( 'ip' ),
		array( 'ip', 'address' ),
		array( 'ssn' ),
		array( 'taxvat' ),
		array( 'vat', 'id' ),
		array( 'session', 'id' ),
		array( 'sess', 'id' ),
		array( 'php', 'sess', 'id' ),
		array( 'cookie' ),
		array( 'card', 'number' ),
		array( 'cvv' ),
		array( 'cvc' ),
	);

	/**
	 * Key endings for an address object or a single-line address. A string is redacted whole. An
	 * object or list is walked, and inside it everything but the keys in ADDRESS_KEPT_KEYS is
	 * redacted, whatever it is called, so a field an extension adds to the address goes too.
	 */
	const ADDRESS_KEY_SUFFIXES = array(
		array( 'address' ),
		array( 'addresses' ),
		array( 'billing' ),
		array( 'shipping' ),
	);

	/**
	 * The keys of an address that stay readable, for tax and shipping diagnosis, compared with
	 * separators removed, lower case. Neither narrows an address down to a shopper.
	 */
	const ADDRESS_KEPT_KEYS = array( 'country', 'countrycode', 'countryid', 'state', 'statecode', 'region', 'regioncode', 'regionid' );

	/**
	 * How far a nested payload is walked. A string or container below this is replaced whole:
	 * one that was not walked cannot be shown to be safe.
	 */
	const MAX_DEPTH = 10;

	/**
	 * Most bytes of a log file uploaded to Sezzle: the newest lines, starting at a whole line.
	 * Bounds the redaction work done while the shopper waits. Filterable with
	 * sezzle_log_upload_max_bytes.
	 */
	const MAX_UPLOAD_BYTES = 2097152;

	const KIND_CREDENTIAL = 'credential';
	const KIND_PERSONAL   = 'personal';
	const KIND_ADDRESS    = 'address';

	/**
	 * Matches an email address anywhere in text, "%40" being a URL-encoded "@". The Magento 2
	 * extension's pattern. Bytes above 0x7F and JSON "\uXXXX" escapes are part of an address, so
	 * josé@example.com and an internationalized domain go whole. The lookbehind and the possessive,
	 * 64-byte local part keep it linear on a long run with no "@". A JSON escape directly in front
	 * of the address (the "\n" in "Bad:\njane@example.com") is group 1 and written back.
	 */
	const EMAIL_PATTERN = '/(?<![A-Za-z0-9._%+\-\\\\\x80-\xFF])(\\\\(?:[nrtbf\/]|u[0-9a-fA-F]{4}))?'
		. '(?:[A-Za-z0-9._+\-\x80-\xFF]|%(?!40)|\\\\u[0-9a-fA-F]{4}){1,64}+'
		. '(?:@|%40)[A-Za-z0-9\-\x80-\xFF]++(?:\.[A-Za-z0-9\-\x80-\xFF]++)++/';

	/**
	 * Matches a North American phone number written with separators. Separators are required
	 * so order numbers, amounts and timestamps are left alone.
	 */
	const PHONE_PATTERN = '/(?<![\w\-+.])(?:\+?1[\s.\-]?)?\(?\d{3}\)?[\s.\-]\d{3}[\s.\-]\d{4}(?![\w\-])/';

	/**
	 * Matches a bearer or basic credential, a Sezzle private key, or a bare JSON Web Token (as
	 * Sezzle's bearer tokens are) anywhere in text. The JWT alternative is the gateway's.
	 */
	const CREDENTIAL_PATTERN = '/\b(?:(?:bearer|basic)\s+(?=[A-Za-z0-9\-._~+\/]*\d)[A-Za-z0-9\-._~+\/]{16,}=*|sz_pr_[A-Za-z0-9_\-]+|eyJ[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]*)/i';

	/**
	 * Matches the "key": of a pair of JSON in text that does not decode as a whole (a truncated
	 * body, a message with JSON in it), plain or escaped inside a JSON string. Group 2 is the
	 * escaping in front of the key's quotes, group 3 the key. A key may spell a character as a
	 * JSON "\uXXXX" escape, at any level of escaping. Where the value ends is found by
	 * pair_value_end(): a pattern cannot tell the value's closing quote from a quote inside it
	 * escaped one level deeper.
	 */
	const PAIR_KEY_PATTERN = '/((\\\\*)"((?:[A-Za-z0-9_\- ]|\\\\+u[0-9a-fA-F]{4}){1,128})\2"\s*:\s*)/';

	/**
	 * Matches name=value, as in a query string, a form body or a Cookie header.
	 */
	const ASSIGNMENT_PATTERN = '/\b([A-Za-z][A-Za-z0-9_\-]{0,63})=([^;&\s"\'\\\\<>]+)/';

	/**
	 * Matches the start of a WC_Logger line: timestamp and level.
	 */
	const LOG_LINE_PATTERN = '/^(\S+ [A-Z]+ )(.*)$/s';

	/**
	 * Joined key endings mapped to their kind, built once.
	 *
	 * @var array<string, string>|null
	 */
	private static $suffix_kinds;

	/**
	 * key_kind() answers already worked out, by key. A log repeats the same few hundred keys.
	 *
	 * @var array<string, string|null>
	 */
	private static $key_kinds = array();

	/**
	 * Redact a value about to be logged: an array or object is walked, a string goes through
	 * redact_text(). Returns a copy of the same shape.
	 *
	 * @param mixed $data
	 * @return mixed
	 */
	public static function redact( $data ) {
		return self::redact_value( $data, null, false, 0 );
	}

	/**
	 * Redact one line of the Sezzle log as it sits on disk, keeping WC_Logger's timestamp and
	 * level.
	 *
	 * @param string $line
	 * @return string
	 */
	public static function redact_log_line( $line ) {
		if ( preg_match( self::LOG_LINE_PATTERN, $line, $parts ) ) {
			return $parts[1] . self::redact_text( $parts[2] );
		}
		return self::redact_text( $line );
	}

	/**
	 * Redact a whole log file's contents, line by line.
	 *
	 * @param string $contents
	 * @return string
	 */
	public static function redact_log_contents( $contents ) {
		if ( ! is_string( $contents ) || '' === $contents ) {
			return $contents;
		}
		return implode( "\n", array_map( array( self::class, 'redact_log_line' ), explode( "\n", $contents ) ) );
	}

	/**
	 * Redact a log file for upload: its newest lines, at most $max_bytes of them starting at a
	 * whole line, each redacted.
	 *
	 * @param string $contents
	 * @param int $max_bytes
	 * @return string
	 */
	public static function redact_log_for_upload( $contents, $max_bytes = self::MAX_UPLOAD_BYTES ) {
		if ( ! is_string( $contents ) || '' === $contents ) {
			return $contents;
		}
		$max_bytes = max( 0, (int) $max_bytes );
		if ( strlen( $contents ) > $max_bytes ) {
			$tail     = substr( $contents, -$max_bytes );
			$newline  = strpos( $tail, "\n" );
			$contents = false === $newline ? '' : substr( $tail, $newline + 1 );
		}
		return self::redact_log_contents( $contents );
	}

	/**
	 * Redact a string. Each JSON object or array in it ("Response: {...} (HTTP 400)") is decoded,
	 * walked and encoded again. The text around them goes through patterns: key/value pairs judged
	 * by the same key rules, name=value pairs, credentials, emails and phone numbers.
	 *
	 * @param mixed $text
	 * @return mixed
	 */
	public static function redact_text( $text ) {
		return self::redact_string( $text, 0 );
	}

	/**
	 * @param mixed $text
	 * @param int $depth
	 * @return mixed
	 */
	private static function redact_string( $text, $depth ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return $text;
		}
		if ( $depth >= self::MAX_DEPTH ) {
			return self::REDACTED;
		}

		// Every "{" or "[" is a candidate. One that starts a balanced, decodable JSON value is
		// walked; one that does not ("[order 12]", "[redacted]") is passed over, and the search
		// goes on from the next character, so JSON after it or inside it is still found. The
		// budget keeps a pathological run of brackets linear; running out drops the text.
		$length = strlen( $text );
		$budget = 4 * $length + 1048576;
		$output = '';
		$plain  = 0;
		$i      = strcspn( $text, '{[' );
		while ( $i < $length ) {
			$end = self::json_end( $text, $i, $budget );
			if ( $end > 0 ) {
				$decoded = json_decode( substr( $text, $i, $end - $i ), false, 512, JSON_BIGINT_AS_STRING );
				if ( is_array( $decoded ) || is_object( $decoded ) ) {
					$encoded = json_encode(
						self::redact_value( $decoded, null, false, $depth + 1 ),
						JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE
					);
					if ( false === $encoded ) {
						return self::REDACTION_FAILED;
					}
					$output .= self::redact_unstructured( substr( $text, $plain, $i - $plain ), $depth ) . $encoded;
					$plain   = $end;
					$i       = $end + strcspn( $text, '{[', $end );
					continue;
				}
			}
			if ( $budget <= 0 ) {
				return self::REDACTION_FAILED;
			}
			$i += 1 + strcspn( $text, '{[', $i + 1 );
		}

		return $output . self::redact_unstructured( substr( $text, $plain ), $depth );
	}

	/**
	 * The index just after the balanced JSON object or array starting at $start, or -1. Strings
	 * are skipped whole, so a bracket inside one does not count. Only the shape is checked here;
	 * json_decode() decides whether it is JSON. What the scan reads is taken from $budget.
	 *
	 * @param string $text
	 * @param int $start
	 * @param int $budget
	 * @return int
	 */
	private static function json_end( $text, $start, &$budget ) {
		$length  = strlen( $text );
		$closers = array();
		$i       = $start;
		$end     = -1;
		while ( $i < $length && $budget > $i - $start ) {
			$char = $text[ $i ];
			if ( '"' === $char ) {
				$i = self::string_end( $text, $i + 1 );
				if ( $i < 0 ) {
					break;
				}
			} elseif ( '{' === $char || '[' === $char ) {
				if ( count( $closers ) >= 512 ) {
					break;
				}
				$closers[] = '{' === $char ? '}' : ']';
				++$i;
			} else {
				if ( array_pop( $closers ) !== $char ) {
					break;
				}
				++$i;
				if ( array() === $closers ) {
					$end = $i;
					break;
				}
			}
			if ( $i < $length ) {
				$i += strcspn( $text, '{}[]"', $i );
			}
		}
		$budget -= ( $end > 0 ? $end : max( $i, $start ) ) - $start + 1;
		return $end;
	}

	/**
	 * The index just after the closing quote of the string whose contents start at $i, or -1.
	 *
	 * @param string $text
	 * @param int $i
	 * @return int
	 */
	private static function string_end( $text, $i ) {
		$length = strlen( $text );
		while ( $i < $length ) {
			$i += strcspn( $text, '"\\', $i );
			if ( $i >= $length ) {
				break;
			}
			if ( '"' === $text[ $i ] ) {
				return $i + 1;
			}
			$i += 2;
		}
		return -1;
	}

	/**
	 * @param mixed $value
	 * @param string|null $kind The kind of the key the value is under.
	 * @param bool $in_address Whether the value is inside an address.
	 * @param int $depth
	 * @return mixed
	 */
	private static function redact_value( $value, $kind, $in_address, $depth ) {
		if ( is_bool( $value ) || null === $value ) {
			return $value;
		}

		// A credential object is walked for its approval flag and expiry; a credential list has
		// no such fields and is dropped, as the gateway does.
		$is_container = is_array( $value ) || is_object( $value );
		$is_list      = is_array( $value ) && array() !== $value && array_values( $value ) === $value;
		if ( self::KIND_PERSONAL === $kind
			|| ( self::KIND_CREDENTIAL === $kind && ( ! $is_container || $is_list ) )
			|| ( self::KIND_ADDRESS === $kind && ! $is_container ) ) {
			return ( '' === $value || self::REDACTED === $value ) ? $value : self::REDACTED;
		}

		if ( $is_container ) {
			if ( $depth >= self::MAX_DEPTH ) {
				return self::REDACTED;
			}
			$in_address = $in_address || self::KIND_ADDRESS === $kind;
			$copy       = array();
			foreach ( $value as $key => $item ) {
				$item_kind = is_string( $key ) ? self::key_kind( $key ) : null;
				if ( $in_address && null === $item_kind && ! self::is_kept_address_key( $key ) ) {
					// Inside an address, a value under any other key or index is the shopper's.
					$item_kind = self::KIND_ADDRESS;
				}
				$copy[ $key ] = self::redact_value( $item, $item_kind, $in_address, $depth + 1 );
			}
			return is_object( $value ) ? (object) $copy : $copy;
		}

		return is_string( $value ) ? self::redact_string( $value, $depth + 1 ) : $value;
	}

	/**
	 * @param int|string $key
	 * @return bool
	 */
	private static function is_kept_address_key( $key ) {
		if ( ! is_string( $key ) ) {
			return false;
		}
		$tails = self::key_tails( $key );
		return array() !== $tails && in_array( end( $tails ), self::ADDRESS_KEPT_KEYS, true );
	}

	/**
	 * Redact text that is not a JSON document.
	 *
	 * @param string $text
	 * @param int $depth
	 * @return string
	 */
	private static function redact_unstructured( $text, $depth ) {
		if ( '' === $text ) {
			return $text;
		}

		$result = self::redact_pairs( $text, $depth );

		if ( null !== $result ) {
			$result = preg_replace_callback(
				self::ASSIGNMENT_PATTERN,
				static function ( $match ) {
					$name = $match[1];
					$kind = self::key_kind( $name );
					$is_session_cookie = in_array( strtolower( $name ), array( 'phpsessid', 'frontend' ), true )
						|| 0 === strpos( strtolower( $name ), 'wordpress_' )
						|| 0 === strpos( strtolower( $name ), 'wp_woocommerce_session_' );
					if ( null === $kind && ! $is_session_cookie ) {
						return $match[0];
					}
					return $name . '=' . self::REDACTED;
				},
				$result
			);
		}

		$replacements = array(
			self::CREDENTIAL_PATTERN => self::REDACTED,
			self::EMAIL_PATTERN      => '$1' . self::REDACTED,
			self::PHONE_PATTERN      => self::REDACTED,
		);
		foreach ( $replacements as $pattern => $replacement ) {
			if ( null === $result ) {
				break;
			}
			$result = preg_replace( $pattern, $replacement, $result );
		}

		return null === $result ? self::REDACTION_FAILED : $result;
	}

	/**
	 * Redact the value of each "key": value pair in text under a sensitive key, plain or escaped
	 * at any depth. The value of an ordinary key is left in place, except that a string holding
	 * escapes is scrubbed inside, as it can hold a serialized payload.
	 *
	 * @param string $text
	 * @param int $depth
	 * @return string|null Null if a pattern failed.
	 */
	private static function redact_pairs( $text, $depth ) {
		if ( false === preg_match_all( self::PAIR_KEY_PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return null;
		}

		$output  = '';
		$written = 0;
		foreach ( $matches as $match ) {
			$start = $match[0][1];
			if ( $start < $written ) {
				continue; // Inside a value already rewritten.
			}
			$escape      = $match[2][0];
			$value_start = $start + strlen( $match[0][0] );
			$value_end   = self::pair_value_end( $text, $value_start, strlen( $escape ) );
			if ( $value_end < 0 ) {
				continue;
			}
			$quote = $escape . '"';
			$value = substr( $text, $value_start, $value_end - $value_start );
			if ( $value === $quote . $quote || $value === $quote . self::REDACTED . $quote ) {
				continue;
			}

			$kind = self::key_kind( self::unescape_key( $match[3][0] ) );
			if ( null !== $kind ) {
				$replacement = $quote . self::REDACTED . $quote;
			} elseif ( '"' === substr( $value, -1 ) && false !== strpos( substr( $value, strlen( $quote ), -strlen( $quote ) ), '\\' ) ) {
				$inner       = substr( $value, strlen( $quote ), -strlen( $quote ) );
				$inner       = $depth + 1 >= self::MAX_DEPTH ? self::REDACTED : self::redact_unstructured( $inner, $depth + 1 );
				$replacement = $quote . $inner . $quote;
			} else {
				continue;
			}

			$output .= substr( $text, $written, $value_start - $written ) . $replacement;
			$written = $value_end;
		}

		return $output . substr( $text, $written );
	}

	/**
	 * Where the value starting at $i ends: a string whose quotes are escaped by $escape_length
	 * backslashes, or a number. -1 if neither starts there, or the string never ends.
	 *
	 * One level of escaping turns each backslash into two and each quote into \". A quote that
	 * closes the value has exactly $escape_length backslashes of its own in front of it (0, 1, 3,
	 * 7 ... for 0, 1, 2, 3 levels), and any backslashes of the value's text before those come in
	 * runs of 2 * ($escape_length + 1). A quote inside the value is escaped once more, which
	 * leaves a different remainder. So the value ends at the first quote whose run of backslashes
	 * is $escape_length modulo 2 * ($escape_length + 1). The gateway does the same.
	 *
	 * @param string $text
	 * @param int $i
	 * @param int $escape_length
	 * @return int
	 */
	private static function pair_value_end( $text, $i, $escape_length ) {
		$opening = str_repeat( '\\', $escape_length ) . '"';
		if ( 0 !== substr_compare( $text, $opening, $i, strlen( $opening ) ) ) {
			return preg_match( '/\G-?\d+(?:\.\d+)?/', $text, $number, 0, $i ) ? $i + strlen( $number[0] ) : -1;
		}

		$length  = strlen( $text );
		$period  = 2 * ( $escape_length + 1 );
		$content = $i + strlen( $opening );
		for ( $j = $content; $j < $length; $j++ ) {
			$j += strcspn( $text, '"', $j );
			if ( $j >= $length ) {
				break;
			}
			$run = 0;
			while ( $j - 1 - $run >= $content && '\\' === $text[ $j - 1 - $run ] ) {
				++$run;
			}
			if ( $escape_length === $run % $period ) {
				return $j + 1;
			}
		}
		return -1;
	}

	/**
	 * A key as matched in text, with its "\uXXXX" escapes (at any level of escaping) turned back
	 * into the ASCII characters they spell.
	 *
	 * @param string $key
	 * @return string
	 */
	private static function unescape_key( $key ) {
		if ( false === strpos( $key, '\\' ) ) {
			return $key;
		}
		return preg_replace_callback(
			'/\\\\+u([0-9a-fA-F]{4})/',
			static function ( $match ) {
				$code = hexdec( $match[1] );
				return $code < 0x80 ? chr( $code ) : '';
			},
			$key
		);
	}

	/**
	 * What kind of value a key holds, or null for an ordinary key. The key is split into words
	 * (on punctuation, camelCase and letter/digit boundaries) and each run of trailing words is
	 * looked up. An ending of five or more letters also matches part way into the last word, so
	 * customeremail is caught; the short endings (city, zip, dob, ip) need a word boundary, so
	 * capacity and gzip are not. Personal wins over address, address over credential.
	 *
	 * @param string $key
	 * @return string|null
	 */
	private static function key_kind( $key ) {
		if ( isset( self::$key_kinds[ $key ] ) || array_key_exists( $key, self::$key_kinds ) ) {
			return self::$key_kinds[ $key ];
		}
		if ( count( self::$key_kinds ) >= 4096 ) {
			self::$key_kinds = array();
		}
		return self::$key_kinds[ $key ] = self::classify_key( $key );
	}

	/**
	 * @param string $key
	 * @return string|null
	 */
	private static function classify_key( $key ) {
		$tails = self::key_tails( $key );
		if ( array() === $tails ) {
			return null;
		}

		$whole = end( $tails );
		$found = null;
		foreach ( self::suffix_kinds() as $suffix => $kind ) {
			$suffix  = (string) $suffix;
			$matches = in_array( $suffix, $tails, true ) || ( strlen( $suffix ) >= 5 && str_ends_with( $whole, $suffix ) );
			if ( ! $matches ) {
				continue;
			}
			if ( self::KIND_PERSONAL === $kind ) {
				return $kind;
			}
			if ( self::KIND_ADDRESS === $kind || null === $found ) {
				$found = $kind;
			}
		}
		return $found;
	}

	/**
	 * Every run of trailing words in a key, joined and lower case, shortest first.
	 *
	 * @param string $key
	 * @return string[]
	 */
	private static function key_tails( $key ) {
		$words    = array();
		$word     = '';
		$previous = '';
		foreach ( str_split( $key ) as $char ) {
			if ( ! ctype_alnum( $char ) ) {
				$words[]  = $word;
				$word     = '';
				$previous = '';
				continue;
			}
			if ( '' !== $word && ( ( ctype_lower( $previous ) && ctype_upper( $char ) )
					|| ( ctype_alpha( $previous ) && ctype_digit( $char ) )
					|| ( ctype_digit( $previous ) && ctype_alpha( $char ) ) ) ) {
				$words[] = $word;
				$word    = '';
			}
			$word    .= strtolower( $char );
			$previous = $char;
		}
		$words[] = $word;
		$words   = array_values( array_filter( $words, 'strlen' ) );

		$tails = array();
		$tail  = '';
		for ( $i = count( $words ) - 1; $i >= 0; $i-- ) {
			$tail    = $words[ $i ] . $tail;
			$tails[] = $tail;
		}
		return $tails;
	}

	/**
	 * @return array<string, string>
	 */
	private static function suffix_kinds() {
		if ( null === self::$suffix_kinds ) {
			self::$suffix_kinds = array();
			foreach ( self::CREDENTIAL_KEY_SUFFIXES as $words ) {
				self::$suffix_kinds[ implode( '', $words ) ] = self::KIND_CREDENTIAL;
			}
			foreach ( self::ADDRESS_KEY_SUFFIXES as $words ) {
				self::$suffix_kinds[ implode( '', $words ) ] = self::KIND_ADDRESS;
			}
			foreach ( self::PERSONAL_KEY_SUFFIXES as $words ) {
				self::$suffix_kinds[ implode( '', $words ) ] = self::KIND_PERSONAL;
			}
		}
		return self::$suffix_kinds;
	}
}
