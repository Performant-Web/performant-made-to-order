<?php
/**
 * The failure record and the status header (SPEC §8 F2 step 4, F7, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use Automattic\WooCommerce\Utilities\OrderUtil;
use DateTimeImmutable;

/**
 * Keeps the small event log in the option `perfmto_events` and works out the status header. Nothing about a shopper is stored (SPEC §6.7).
 */
class Status {

	const OPTION   = 'perfmto_events';
	const KEEP_FOR = 30 * DAY_IN_SECONDS;
	const KEEP_MAX = 1000;

	/**
	 * Record that no working day was found, at most once per store date.
	 *
	 * @param DateTimeImmutable $now The request's moment.
	 */
	public static function record_no_working_day( DateTimeImmutable $now ): void {
		$date = $now->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		if ( Settings::get()['last_failure_date'] === $date ) {
			return;
		}

		$events   = self::events();
		$events[] = array(
			'time'       => $now->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
			'type'       => 'no_working_day',
			'store_date' => $date,
		);
		update_option( self::OPTION, self::trim( $events, $now->getTimestamp() ), false );
		Settings::set( 'last_failure_date', $date );
	}

	/**
	 * The stored events, oldest first.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function events(): array {
		$events = get_option( self::OPTION, array() );
		return is_array( $events ) ? array_values( $events ) : array();
	}

	/**
	 * Drop entries older than 30 days and keep the newest 1,000.
	 *
	 * @param array<int,array<string,string>> $events The events, oldest first.
	 * @param int                             $now    A Unix timestamp.
	 * @return array<int,array<string,string>>
	 */
	public static function trim( array $events, int $now ): array {
		$events = array_filter(
			$events,
			static function ( $event ) use ( $now ): bool {
				$time = isset( $event['time'] ) ? strtotime( (string) $event['time'] ) : false;
				return false !== $time && $time >= $now - self::KEEP_FOR;
			}
		);
		return array_slice( array_values( $events ), -self::KEEP_MAX );
	}

	/**
	 * The status header: the first matching line of SPEC F7's table.
	 *
	 * @param DateTimeImmutable $now The store's moment.
	 * @return array{colour:string,text:string,link:string} Colour is red, amber, green or grey.
	 */
	public static function header( DateTimeImmutable $now ): array {
		if ( self::recent_failure( $now ) ) {
			return self::line( 'red', __( 'An estimate could not be worked out: no working day within five years. Check Working days and Closed dates.', 'performant-made-to-order-for-woocommerce' ) );
		}
		$total = self::overdue_total( $now );
		if ( $total > 0 ) {
			/* translators: %s: the number of overdue orders. */
			return self::line( 'amber', sprintf( _n( '%s order in Processing is past its estimated ready-to-ship date.', '%s orders in Processing are past their estimated ready-to-ship date.', $total, 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $total ) ) );
		}
		if ( self::block_missing() ) {
			$id = get_stylesheet() . '//single-product';
			return self::line(
				'amber',
				__( 'Your theme uses blocks, so product pages show no making time until you add the Made to Order block to the Single Product template.', 'performant-made-to-order-for-woocommerce' ),
				admin_url( 'site-editor.php?postType=wp_template&postId=' . rawurlencode( $id ) ),
				__( 'Open the Site Editor', 'performant-made-to-order-for-woocommerce' )
			);
		}
		$zone = wp_timezone_string();
		if ( preg_match( '/^[+-]\d{2}:\d{2}$/', $zone ) ) {
			/* translators: %s: a UTC offset such as -05:00. */
			return self::line( 'amber', sprintf( __( "Your site's time zone is a fixed offset (UTC%s), so estimates won't follow daylight saving time. Choose a city in Settings → General.", 'performant-made-to-order-for-woocommerce' ), $zone ) );
		}
		$counts = self::rule_counts();
		if ( ! $counts['any'] ) {
			return self::line( 'grey', __( 'No making times yet. Set one on a product (Product data → Inventory), on a product category, or as the store default below.', 'performant-made-to-order-for-woocommerce' ) );
		}
		if ( ! self::has_closed_date( $now ) ) {
			return self::line( 'amber', __( 'No closed dates in the next 12 months: estimates count every working day, holidays included.', 'performant-made-to-order-for-woocommerce' ) );
		}
		return self::line( 'green', self::green_text( $counts ) );
	}

	/**
	 * The green line's sentence: the rule counts and, if one is set, the store default.
	 *
	 * @param array{any:bool,products:int,variations:int,categories:int,terms:int} $counts The rule counts.
	 */
	private static function green_text( array $counts ): string {
		$text = sprintf(
			/* translators: 1: number of products, 2: number of variations, 3: number of categories, 4: the term rules' count, or ''. */
			__( 'Making times are set on %1$s, %2$s and %3$s%4$s.', 'performant-made-to-order-for-woocommerce' ),
			/* translators: %s: a number of products. */
			sprintf( _n( '%s product', '%s products', $counts['products'], 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $counts['products'] ) ),
			/* translators: %s: a number of variations. */
			sprintf( _n( '%s variation', '%s variations', $counts['variations'], 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $counts['variations'] ) ),
			/* translators: %s: a number of categories. */
			sprintf( _n( '%s category', '%s categories', $counts['categories'], 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $counts['categories'] ) ),
			self::terms_text( $counts['terms'] )
		);
		$settings = Settings::get();
		if ( ! empty( $settings['default_from'] ) ) {
			$to = ! empty( $settings['default_to'] ) ? (int) $settings['default_to'] : (int) $settings['default_from'];
			/* translators: %s: the store default, such as 5 working days. */
			$text .= ' ' . sprintf( __( 'Store default: %s.', 'performant-made-to-order-for-woocommerce' ), Wording::days( (int) $settings['default_from'], $to ) );
		}
		return $text;
	}

	/**
	 * How many orders are overdue, worked out once per request and shared with the diagnostics.
	 *
	 * @param DateTimeImmutable $now The store's moment.
	 */
	private static function overdue_total( DateTimeImmutable $now ): int {
		$key    = 'overdue_' . $now->format( 'Y-m-d' );
		$cached = wp_cache_get( $key, 'perfmto_request' );
		if ( false === $cached ) {
			$cached = Overdue::find( $now->format( 'Y-m-d' ) )['total'];
			wp_cache_set( $key, $cached, 'perfmto_request' );
		}
		return (int) $cached;
	}

	/**
	 * Build a header line.
	 *
	 * @param string $colour red, amber, green or grey.
	 * @param string $text   The sentence.
	 * @param string $link   Optional link address.
	 * @param string $label  Optional link text.
	 * @return array{colour:string,text:string,link:string,label:string}
	 */
	private static function line( string $colour, string $text, string $link = '', string $label = '' ): array {
		return array(
			'colour' => $colour,
			'text'   => $text,
			'link'   => $link,
			'label'  => $label,
		);
	}

	/**
	 * Is there a no_working_day event under 24 hours old and after the last save?
	 *
	 * @param DateTimeImmutable $now The moment.
	 */
	private static function recent_failure( DateTimeImmutable $now ): bool {
		$saved = (string) Settings::get()['saved_at'];
		$saved = '' === $saved ? false : strtotime( $saved );
		foreach ( self::events() as $event ) {
			$time = isset( $event['time'] ) ? strtotime( (string) $event['time'] ) : false;
			if ( false === $time || ( $event['type'] ?? '' ) !== 'no_working_day' ) {
				continue;
			}
			if ( $time > $now->getTimestamp() - DAY_IN_SECONDS && ( false === $saved || $time > $saved ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Does a block theme's Single Product template lack both blocks?
	 */
	private static function block_missing(): bool {
		if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() || ! function_exists( 'get_block_template' ) ) {
			return false;
		}
		$template = get_block_template( get_stylesheet() . '//single-product' );
		if ( ! $template ) {
			return false;
		}
		$content = (string) $template->content;
		return ! has_block( 'performant/made-to-order', $content ) && ! has_block( 'woocommerce/legacy-template', $content );
	}

	/**
	 * The green line's clause for term rules: ", 1 tag, shipping class, attribute or brand" once one exists, else ''.
	 *
	 * @param int $n How many tag, shipping class, attribute and brand rules there are.
	 */
	private static function terms_text( int $n ): string {
		if ( $n < 1 ) {
			return '';
		}
		/* translators: %s: a number of tag, shipping class, attribute or brand rules (singular for one). */
		return ', ' . sprintf( _n( '%s tag, shipping class, attribute or brand', '%s tags, shipping classes, attributes and brands', $n, 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $n ) );
	}

	/**
	 * How many products, variations, categories and term rules carry a rule, and whether any rule exists.
	 *
	 * @return array{any:bool,products:int,variations:int,categories:int,terms:int}
	 */
	private static function rule_counts(): array {
		$cached = wp_cache_get( 'rule_counts', 'perfmto_request' );
		if ( is_array( $cached ) && isset( $cached['any'], $cached['products'], $cached['variations'], $cached['categories'], $cached['terms'] ) ) {
			return array(
				'any'        => (bool) $cached['any'],
				'products'   => (int) $cached['products'],
				'variations' => (int) $cached['variations'],
				'categories' => (int) $cached['categories'],
				'terms'      => (int) $cached['terms'],
			);
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One grouped count, for our own screen only (SPEC F7).
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_type, COUNT(*) AS n FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type IN ('product','product_variation') GROUP BY p.post_type",
				'_perfmto_mode',
				'own'
			)
		);
		$out  = array(
			'any'        => false,
			'products'   => 0,
			'variations' => 0,
			'categories' => 0,
			'terms'      => 0,
		);
		foreach ( (array) $rows as $row ) {
			$out[ 'product' === $row->post_type ? 'products' : 'variations' ] = (int) $row->n;
		}
		$out['categories'] = CategoryRules::count();
		$out['terms']      = TermRules::stored_count();
		$out['any']        = $out['products'] + $out['variations'] + $out['categories'] + $out['terms'] > 0 || ! empty( Settings::get()['default_from'] );
		wp_cache_set( 'rule_counts', $out, 'perfmto_request' );
		return $out;
	}

	/**
	 * Is any of today and the next 364 store dates closed?
	 *
	 * @param DateTimeImmutable $now The moment.
	 */
	private static function has_closed_date( DateTimeImmutable $now ): bool {
		$entries = ClosedDates::entries();
		if ( ! $entries ) {
			return false;
		}
		$matcher = ClosedDates::matcher( $entries );
		$day     = $now->setTimezone( wp_timezone() )->setTime( 12, 0 );
		for ( $i = 0; $i < 365; $i++ ) {
			if ( $matcher( $day->modify( "+{$i} days" )->format( 'Y-m-d' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Our fields for support: one source for the screen and Site Health → Info (SPEC §8 F8, CORE C8). No order numbers,
	 * names or customer data.
	 *
	 * @param DateTimeImmutable $now The store's moment.
	 * @return array<string,array{label:string,value:string}>
	 */
	public static function diagnostics( DateTimeImmutable $now ): array {
		global $wpdb;
		// The values stay English on purpose: the text is pasted to us for support and must read the same on every site.
		$s      = Settings::get();
		$theme  = wp_get_theme();
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$home   = (array) wp_parse_url( home_url() );
		$header = self::header( $now );
		$counts = self::rule_counts();
		$closed = self::closed_summary();
		$pages  = self::page_contents();
		$yes    = static fn( $on ): string => $on ? __( 'yes', 'performant-made-to-order-for-woocommerce' ) : __( 'no', 'performant-made-to-order-for-woocommerce' );
		$none   = __( 'none', 'performant-made-to-order-for-woocommerce' );
		$rows   = array(
			'wordpress'    => array( __( 'WordPress version', 'performant-made-to-order-for-woocommerce' ), get_bloginfo( 'version' ) ),
			'php'          => array( __( 'PHP version', 'performant-made-to-order-for-woocommerce' ), PHP_VERSION ),
			'database'     => array( __( 'Database server version', 'performant-made-to-order-for-woocommerce' ), (string) $wpdb->db_server_info() ),
			'web_server'   => array( __( 'Web server', 'performant-made-to-order-for-woocommerce' ), '' !== $server ? $server : __( 'unknown', 'performant-made-to-order-for-woocommerce' ) ),
			'woocommerce'  => array( __( 'WooCommerce version', 'performant-made-to-order-for-woocommerce' ), defined( 'WC_VERSION' ) ? WC_VERSION : $none ),
			'plugin'       => array( __( 'Plugin version', 'performant-made-to-order-for-woocommerce' ), defined( 'PERFMTO_VERSION' ) ? PERFMTO_VERSION : '' ),
			'site'         => array( __( 'Site', 'performant-made-to-order-for-woocommerce' ), ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ) ),
			'plugins'      => array( __( 'Active plugins', 'performant-made-to-order-for-woocommerce' ), self::active_plugins() ),
			'theme'        => array( __( 'Theme', 'performant-made-to-order-for-woocommerce' ), trim( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ) . ' (' . ( wp_is_block_theme() ? 'block' : 'classic' ) . ')' ),
			'working_days' => array( __( 'Working days', 'performant-made-to-order-for-woocommerce' ), self::weekday_names( (array) $s['weekdays'] ) ),
			'cutoff'       => array( __( 'Cut-off', 'performant-made-to-order-for-woocommerce' ), '' === (string) $s['cutoff'] ? $none : (string) $s['cutoff'] ),
			'default'      => array( __( 'Store default', 'performant-made-to-order-for-woocommerce' ), empty( $s['default_from'] ) ? $none : Wording::days( (int) $s['default_from'], ! empty( $s['default_to'] ) ? (int) $s['default_to'] : (int) $s['default_from'] ) ),
			'product_text' => array( __( 'Product page text', 'performant-made-to-order-for-woocommerce' ), Wording::product_text() ),
			'cart_label'   => array( __( 'Cart label', 'performant-made-to-order-for-woocommerce' ), Wording::cart_label() ),
			'auto_place'   => array( __( 'Show on product pages automatically', 'performant-made-to-order-for-woocommerce' ), $yes( $s['auto_place'] ) ),
			'on_orders'    => array( __( 'Show on orders and emails', 'performant-made-to-order-for-woocommerce' ), $yes( $s['show_on_orders'] ) ),
			'keep_data'    => array( __( 'Keep data on uninstall', 'performant-made-to-order-for-woocommerce' ), $yes( Settings::keep_data() ) ),
			'timezone'     => array( __( 'Time zone', 'performant-made-to-order-for-woocommerce' ), wp_timezone_string() ),
			'closed'       => array( __( 'Closed dates', 'performant-made-to-order-for-woocommerce' ), $closed ),
			'rules'        => array( __( 'Rules', 'performant-made-to-order-for-woocommerce' ), self::counted( $counts['products'], 'product', 'products' ) . ', ' . self::counted( $counts['variations'], 'variation', 'variations' ) . ', ' . self::counted( $counts['categories'], 'category', 'categories' ) . ', ' . self::counted( $counts['terms'], 'tag, shipping class, attribute or brand', 'tags, shipping classes, attributes and brands' ) ),
			'overdue'      => array( __( 'Overdue orders', 'performant-made-to-order-for-woocommerce' ), (string) self::overdue_total( $now ) ),
			'hpos'         => array( __( 'HPOS', 'performant-made-to-order-for-woocommerce' ), class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ? 'on' : 'off' ),
			'cart_blocks'  => array( __( 'Cart page uses blocks', 'performant-made-to-order-for-woocommerce' ), $yes( self::page_has_block( $pages, 'cart', 'woocommerce/cart' ) ) ),
			'checkout'     => array( __( 'Checkout page uses blocks', 'performant-made-to-order-for-woocommerce' ), $yes( self::page_has_block( $pages, 'checkout', 'woocommerce/checkout' ) ) ),
			'status'       => array( __( 'Status', 'performant-made-to-order-for-woocommerce' ), $header['colour'] . ': ' . $header['text'] ),
			'events'       => array( __( 'Event log', 'performant-made-to-order-for-woocommerce' ), self::recent_events() ),
		);
		$out    = array();
		foreach ( $rows as $key => $row ) {
			$out[ $key ] = array(
				'label' => $row[0],
				'value' => (string) $row[1],
			);
		}
		return $out;
	}

	/**
	 * A count with its English noun, singular for one: "1 variation", "3 products".
	 *
	 * @param int    $n        The count.
	 * @param string $singular The noun for one.
	 * @param string $plural   The noun for any other count.
	 */
	private static function counted( int $n, string $singular, string $plural ): string {
		return $n . ' ' . ( 1 === $n ? $singular : $plural );
	}

	/**
	 * The fields as plain text, "Label: value" per line.
	 *
	 * @param array<string,array{label:string,value:string}> $fields From diagnostics().
	 */
	public static function diagnostics_text( array $fields ): string {
		$lines = array();
		foreach ( $fields as $field ) {
			$lines[] = $field['label'] . ': ' . str_replace( "\n", "\n  ", $field['value'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Add our section to Site Health → Info.
	 *
	 * @param mixed $info WordPress's debug information.
	 * @return array<string,mixed>
	 */
	public static function site_health( $info ) {
		$info                             = is_array( $info ) ? $info : array();
		$info['performant-made-to-order'] = array(
			'label'  => __( 'Performant Made to Order', 'performant-made-to-order-for-woocommerce' ),
			'fields' => self::diagnostics( Plugin::now() ),
		);
		return $info;
	}

	/**
	 * Active plugins by name, with versions.
	 */
	private static function active_plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$names = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( in_array( $file, $active, true ) ) {
				$names[] = trim( $data['Name'] . ' ' . $data['Version'] );
			}
		}
		sort( $names, SORT_STRING );
		return implode( ', ', $names );
	}

	/**
	 * The ticked weekdays, by name.
	 *
	 * @param array<int|string,mixed> $weekdays ISO day number (1 Monday to 7 Sunday) => ticked.
	 */
	private static function weekday_names( array $weekdays ): string {
		global $wp_locale;
		$names = array();
		for ( $n = 1; $n <= 7; $n++ ) {
			if ( ! empty( $weekdays[ $n ] ) ) {
				$names[] = $wp_locale->get_weekday( $n % 7 );
			}
		}
		return $names ? implode( ', ', $names ) : __( 'none', 'performant-made-to-order-for-woocommerce' );
	}

	/**
	 * The number of closed dates, and the first and last by start date.
	 */
	private static function closed_summary(): string {
		$entries = ClosedDates::stored();
		usort(
			$entries,
			static fn( $a, $b ): int => strcmp( (string) ( $a['from'] ?? '' ), (string) ( $b['from'] ?? '' ) )
		);
		$show = static function ( $e ): string {
			$text = (string) ( $e['from'] ?? '' );
			if ( ! empty( $e['to'] ) ) {
				$text .= ' to ' . $e['to'];
			}
			return ! empty( $e['yearly'] ) ? $text . ' (every year)' : $text;
		};
		if ( ! $entries ) {
			return '0';
		}
		return count( $entries ) . '; first ' . $show( $entries[0] ) . '; last ' . $show( $entries[ count( $entries ) - 1 ] );
	}

	/**
	 * The content of the cart and checkout pages, in one query.
	 *
	 * @return array<int,string> Page id => content.
	 */
	private static function page_contents(): array {
		$ids = array_values( array_filter( array( self::page_id( 'cart' ), self::page_id( 'checkout' ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$out = array();
		foreach ( get_posts(
			array(
				'include'     => $ids,
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => 2,
			)
		) as $post ) {
			$out[ $post->ID ] = (string) $post->post_content;
		}
		return $out;
	}

	/**
	 * A WooCommerce page's id, 0 when none.
	 *
	 * @param string $page cart or checkout.
	 */
	private static function page_id( string $page ): int {
		return function_exists( 'wc_get_page_id' ) ? max( 0, (int) wc_get_page_id( $page ) ) : 0;
	}

	/**
	 * Does the cart or checkout page use its block?
	 *
	 * @param array<int,string> $pages Page id => content.
	 * @param string            $page  cart or checkout.
	 * @param string            $block The block name.
	 */
	private static function page_has_block( array $pages, string $page, string $block ): bool {
		$id = self::page_id( $page );
		return isset( $pages[ $id ] ) && has_block( $block, $pages[ $id ] );
	}

	/**
	 * The newest 20 events, oldest first, one per line.
	 */
	private static function recent_events(): string {
		$events = self::events();
		usort( $events, static fn( $a, $b ): int => strcmp( (string) ( $a['time'] ?? '' ), (string) ( $b['time'] ?? '' ) ) );
		$lines = array();
		foreach ( array_slice( $events, -20 ) as $event ) {
			$lines[] = trim( ( $event['time'] ?? '' ) . ' ' . ( $event['type'] ?? '' ) . ' ' . ( $event['store_date'] ?? '' ) );
		}
		return $lines ? implode( "\n", $lines ) : __( 'none', 'performant-made-to-order-for-woocommerce' );
	}
}
