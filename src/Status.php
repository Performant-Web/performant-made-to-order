<?php
/**
 * The failure record and the status header (SPEC §8 F2 step 4, F7, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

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
		$total = Overdue::find( $now->format( 'Y-m-d' ) )['total'];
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
		$text = sprintf(
			/* translators: 1: number of products, 2: number of variations, 3: number of categories. */
			__( 'Making times are set on %1$s, %2$s and %3$s.', 'performant-made-to-order-for-woocommerce' ),
			/* translators: %s: a number of products. */
			sprintf( _n( '%s product', '%s products', $counts['products'], 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $counts['products'] ) ),
			/* translators: %s: a number of variations. */
			sprintf( _n( '%s variation', '%s variations', $counts['variations'], 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $counts['variations'] ) ),
			/* translators: %s: a number of categories. */
			sprintf( _n( '%s category', '%s categories', $counts['categories'], 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $counts['categories'] ) )
		);
		$settings = Settings::get();
		if ( ! empty( $settings['default_from'] ) ) {
			$to = ! empty( $settings['default_to'] ) ? (int) $settings['default_to'] : (int) $settings['default_from'];
			/* translators: %s: the store default, such as 5 working days. */
			$text .= ' ' . sprintf( __( 'Store default: %s.', 'performant-made-to-order-for-woocommerce' ), Wording::days( (int) $settings['default_from'], $to ) );
		}
		return self::line( 'green', $text );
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
	 * How many products, variations and categories carry a rule, and whether any rule exists.
	 *
	 * @return array{any:bool,products:int,variations:int,categories:int}
	 */
	private static function rule_counts(): array {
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
		);
		foreach ( (array) $rows as $row ) {
			$out[ 'product' === $row->post_type ? 'products' : 'variations' ] = (int) $row->n;
		}
		$map               = get_option( CategoryRules::OPTION, array() );
		$out['categories'] = is_array( $map ) ? count( $map ) : 0;
		$out['any']        = $out['products'] + $out['variations'] + $out['categories'] > 0 || ! empty( Settings::get()['default_from'] );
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
}
