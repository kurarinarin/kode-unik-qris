<?php
/**
 * Plugin Name:       Kode Unik & QRIS
 * Description:       Adds a unique payment code and a QRIS display to WooCommerce's built-in "Direct bank transfer" method. For stores that accept bank transfers and QRIS without a payment gateway.
 * Version:           1.2.0
 * Author:            PT ANGPHOT Orion Indonesia
 * Author URI:        https://www.angphotorion.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Text Domain:       kode-unik-qris
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Basics
 * ---------------------------------------------------------------------- */

// Range of the unique code (in the store currency) added to the order total.
define( 'KUQ_KODE_MIN', 1 );
define( 'KUQ_KODE_MAX', 999 );

// Session key that keeps the unique code while the customer shops.
define( 'KUQ_KODE_SESSION', 'kuq_kode_unik' );

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'kode-unik-qris', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

/**
 * Label of the unique code shown in the cart, checkout, orders and emails.
 *
 * @return string
 */
function kuq_fee_label() {
	return __( 'Unique payment code', 'kode-unik-qris' );
}

/**
 * Every label the fee may carry (current language, and the label used by version 1.1).
 *
 * @return array
 */
function kuq_fee_labels() {
	return array_unique( array( kuq_fee_label(), 'Unique payment code', 'Kode unik pembayaran' ) );
}

/* -------------------------------------------------------------------------
 * Compatibility with newer WooCommerce features
 * (HPOS order storage and block-based checkout)
 * ---------------------------------------------------------------------- */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/* -------------------------------------------------------------------------
 * 1. Unique payment code
 * ---------------------------------------------------------------------- */

/**
 * Get the customer's unique code from the session, or create a new one.
 *
 * @return int
 */
function kuq_get_kode_unik() {
	$kode = (int) WC()->session->get( KUQ_KODE_SESSION );

	if ( $kode < KUQ_KODE_MIN || $kode > KUQ_KODE_MAX ) {
		$kode = random_int( KUQ_KODE_MIN, KUQ_KODE_MAX );
		WC()->session->set( KUQ_KODE_SESSION, $kode );
	}

	return $kode;
}

/**
 * Add the unique code as a fee in the cart and checkout.
 * The code stays the same while the customer shops, so the total does not jump around.
 */
add_action(
	'woocommerce_cart_calculate_fees',
	function ( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( ! WC()->session || $cart->is_empty() ) {
			return;
		}

		$cart->add_fee( kuq_fee_label(), kuq_get_kode_unik(), false );
	}
);

/**
 * After the order is created:
 * - If the customer did NOT choose bank transfer (for example cash on delivery),
 *   the unique code is removed from the order so they pay a round amount.
 * - The code in the session is cleared, so the next order gets a new one.
 *
 * @param WC_Order|int $order Order or order ID.
 */
function kuq_setelah_pesanan_dibuat( $order ) {
	$order = $order instanceof WC_Order ? $order : wc_get_order( $order );

	if ( $order && 'bacs' !== $order->get_payment_method() ) {
		$removed = false;
		$labels  = kuq_fee_labels();

		foreach ( $order->get_fees() as $item_id => $fee ) {
			if ( in_array( $fee->get_name(), $labels, true ) ) {
				$order->remove_item( $item_id );
				$removed = true;
			}
		}

		if ( $removed ) {
			$order->calculate_totals( false );
			$order->save();
		}
	}

	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->__unset( KUQ_KODE_SESSION );
	}
}

// Classic (shortcode) checkout: ($order_id, $posted_data, $order).
add_action(
	'woocommerce_checkout_order_processed',
	function ( $order_id, $posted_data = array(), $order = null ) {
		kuq_setelah_pesanan_dibuat( $order ? $order : $order_id );
	},
	5,
	3
);

// Block-based checkout: ($order).
add_action(
	'woocommerce_store_api_checkout_order_processed',
	function ( $order ) {
		kuq_setelah_pesanan_dibuat( $order );
	},
	5
);

/* -------------------------------------------------------------------------
 * 2. Settings page: WooCommerce → Kode Unik & QRIS
 * ---------------------------------------------------------------------- */

/**
 * Get one plugin setting.
 *
 * @param string $key     Setting name: qris_image, merchant, batas_waktu.
 * @param string $default Default value.
 * @return string
 */
function kuq_setting( $key, $default = '' ) {
	$settings = get_option( 'kuq_settings', array() );
	return is_array( $settings ) && isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? (string) $settings[ $key ] : $default;
}

/**
 * Payment deadline text, with a translated default.
 *
 * @return string
 */
function kuq_deadline() {
	return kuq_setting( 'batas_waktu', __( '24 hours', 'kode-unik-qris' ) );
}

/**
 * Sanitize input before saving.
 *
 * @param mixed $input Form input.
 * @return array
 */
function kuq_sanitize_settings( $input ) {
	$input = is_array( $input ) ? $input : array();

	return array(
		'qris_image'  => isset( $input['qris_image'] ) ? esc_url_raw( trim( $input['qris_image'] ) ) : '',
		'merchant'    => isset( $input['merchant'] ) ? sanitize_text_field( $input['merchant'] ) : '',
		'batas_waktu' => isset( $input['batas_waktu'] ) ? sanitize_text_field( $input['batas_waktu'] ) : '',
	);
}

add_action(
	'admin_init',
	function () {
		register_setting(
			'kuq_settings_group',
			'kuq_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'kuq_sanitize_settings',
				'default'           => array(),
			)
		);
	}
);

// Let Shop Managers (not only Administrators) save these settings.
add_filter(
	'option_page_capability_kuq_settings_group',
	function () {
		return 'manage_woocommerce';
	}
);

add_action(
	'admin_menu',
	function () {
		add_submenu_page(
			'woocommerce',
			'Kode Unik & QRIS',
			'Kode Unik & QRIS',
			'manage_woocommerce',
			'kode-unik-qris',
			'kuq_render_settings_page'
		);
	},
	99
);

// "Settings" link in the plugin list.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$url = admin_url( 'admin.php?page=kode-unik-qris' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'kode-unik-qris' ) . '</a>' );
		return $links;
	}
);

// Media Library image picker, only on this plugin's settings page.
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( false === strpos( (string) $hook, 'kode-unik-qris' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_add_inline_script(
			'jquery-core',
			'var kuqText=' . wp_json_encode(
				array(
					'title'  => __( 'Choose QRIS image', 'kode-unik-qris' ),
					'button' => __( 'Use this image', 'kode-unik-qris' ),
				)
			) . ";jQuery(function($){
				var frame;
				$('#kuq-pilih-qris').on('click', function(e){
					e.preventDefault();
					if (frame) { frame.open(); return; }
					frame = wp.media({ title: kuqText.title, button: { text: kuqText.button }, library: { type: 'image' }, multiple: false });
					frame.on('select', function(){
						var file = frame.state().get('selection').first().toJSON();
						$('#kuq-qris-image').val(file.url);
						$('#kuq-qris-preview').attr('src', file.url).show();
					});
					frame.open();
				});
				$('#kuq-hapus-qris').on('click', function(e){
					e.preventDefault();
					$('#kuq-qris-image').val('');
					$('#kuq-qris-preview').attr('src', '').hide();
				});
			});"
		);
	}
);

/**
 * Settings page.
 */
function kuq_render_settings_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$qris     = kuq_setting( 'qris_image' );
	$merchant = kuq_setting( 'merchant' );
	$batas    = kuq_setting( 'batas_waktu' );
	$bacs_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=bacs' );
	?>
	<div class="wrap">
		<h1>Kode Unik &amp; QRIS</h1>
		<p>
			<?php
			printf(
				/* translators: 1: smallest code, 2: largest code */
				esc_html__( 'This plugin adds a unique code (%1$s–%2$s) to every order and shows QRIS for the Direct bank transfer method.', 'kode-unik-qris' ),
				esc_html( KUQ_KODE_MIN ),
				esc_html( KUQ_KODE_MAX )
			);
			?>
			<?php
			printf(
				/* translators: %s: link to the Direct bank transfer settings */
				esc_html__( 'Bank accounts are set in %s.', 'kode-unik-qris' ),
				'<a href="' . esc_url( $bacs_url ) . '">WooCommerce → Settings → Payments → Direct bank transfer</a>'
			);
			?>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields( 'kuq_settings_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="kuq-qris-image"><?php esc_html_e( 'QRIS image', 'kode-unik-qris' ); ?></label></th>
					<td>
						<input type="url" id="kuq-qris-image" name="kuq_settings[qris_image]" value="<?php echo esc_attr( $qris ); ?>" class="regular-text" placeholder="https://" />
						<button type="button" class="button" id="kuq-pilih-qris"><?php esc_html_e( 'Choose from Media', 'kode-unik-qris' ); ?></button>
						<button type="button" class="button-link-delete" id="kuq-hapus-qris"><?php esc_html_e( 'Remove', 'kode-unik-qris' ); ?></button>
						<p class="description"><?php esc_html_e( 'Leave empty if you do not use QRIS.', 'kode-unik-qris' ); ?></p>
						<p><img id="kuq-qris-preview" src="<?php echo esc_url( $qris ); ?>" alt="" style="max-width:200px;height:auto;margin-top:8px;border:1px solid #ddd;<?php echo $qris ? '' : 'display:none;'; ?>" /></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="kuq-merchant"><?php esc_html_e( 'QRIS merchant name', 'kode-unik-qris' ); ?></label></th>
					<td>
						<input type="text" id="kuq-merchant" name="kuq_settings[merchant]" value="<?php echo esc_attr( $merchant ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'The name customers see when they scan the QRIS, so they know they are paying the right recipient.', 'kode-unik-qris' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="kuq-batas"><?php esc_html_e( 'Payment deadline', 'kode-unik-qris' ); ?></label></th>
					<td>
						<input type="text" id="kuq-batas" name="kuq_settings[batas_waktu]" value="<?php echo esc_attr( $batas ); ?>" class="regular-text" placeholder="<?php echo esc_attr__( '24 hours', 'kode-unik-qris' ); ?>" />
						<p class="description"><?php esc_html_e( 'Shown to customers as written. Match it with "Hold stock" in WooCommerce → Settings → Products → Inventory (1440 minutes = 24 hours).', 'kode-unik-qris' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save settings', 'kode-unik-qris' ) ); ?>
		</form>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * 3. "Amount to pay" box + QRIS
 *    on the thank-you page and in the order email
 * ---------------------------------------------------------------------- */

/**
 * Order total as plain text.
 *
 * @param WC_Order $order Order.
 * @return string
 */
function kuq_total_teks( $order ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Payment box, HTML version.
 *
 * @param WC_Order $order    Order.
 * @param bool     $di_email True when shown in an email.
 */
function kuq_kotak_pembayaran_html( $order, $di_email = false ) {
	$qris     = kuq_setting( 'qris_image' );
	$merchant = kuq_setting( 'merchant' );
	$batas    = kuq_deadline();

	$kotak = $di_email
		? 'border:2px solid #4c8c2b;padding:16px;margin:0 0 24px;border-radius:6px;'
		: 'border:2px solid #4c8c2b;padding:20px;margin:0 0 24px;border-radius:8px;background:#f5faf2;';
	?>
	<div class="kode-unik-qris" style="<?php echo esc_attr( $kotak ); ?>">
		<p style="margin:0 0 4px;"><?php esc_html_e( 'Amount to pay:', 'kode-unik-qris' ); ?></p>
		<p style="margin:0 0 8px;font-size:28px;font-weight:700;color:#2f6b14;line-height:1.2;">
			<?php echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?>
		</p>
		<p style="margin:0 0 12px;">
			<?php esc_html_e( 'Please pay exactly the amount above, including the unique code, so we can match your payment right away.', 'kode-unik-qris' ); ?>
			<?php
			printf(
				/* translators: %s: order number */
				esc_html__( 'Order number: %s.', 'kode-unik-qris' ),
				'<strong>#' . esc_html( $order->get_order_number() ) . '</strong>'
			);
			?>
			<?php
			printf(
				/* translators: %s: payment deadline, such as "24 hours" */
				esc_html__( 'Payment deadline: %s.', 'kode-unik-qris' ),
				'<strong>' . esc_html( $batas ) . '</strong>'
			);
			?>
		</p>

		<?php if ( $qris ) : ?>
			<p style="margin:16px 0 8px;font-weight:700;"><?php esc_html_e( 'Pay with QRIS', 'kode-unik-qris' ); ?></p>
			<p style="margin:0 0 8px;">
				<img src="<?php echo esc_url( $qris ); ?>" alt="<?php echo esc_attr( trim( 'QRIS ' . $merchant ) ); ?>" style="max-width:280px;width:100%;height:auto;border:1px solid #ddd;border-radius:4px;" />
			</p>
			<p style="margin:0 0 12px;">
				<?php esc_html_e( 'Scan with any mobile banking or e-wallet app.', 'kode-unik-qris' ); ?>
				<?php if ( $merchant ) : ?>
					<?php
					printf(
						/* translators: %s: merchant name */
						esc_html__( 'Make sure the recipient is %s.', 'kode-unik-qris' ),
						'<strong>' . esc_html( $merchant ) . '</strong>'
					);
					?>
				<?php endif; ?>
				<?php
				printf(
					/* translators: %s: exact amount to pay */
					esc_html__( 'Then enter exactly %s.', 'kode-unik-qris' ),
					'<strong>' . esc_html( kuq_total_teks( $order ) ) . '</strong>'
				);
				?>
			</p>
		<?php endif; ?>

		<p style="margin:12px 0 0;"><?php esc_html_e( 'Or transfer to the following account:', 'kode-unik-qris' ); ?></p>
	</div>
	<?php
}

// Thank-you page (shown before WooCommerce's own list of bank accounts).
add_action(
	'woocommerce_thankyou_bacs',
	function ( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && $order->has_status( array( 'on-hold', 'pending' ) ) ) {
			kuq_kotak_pembayaran_html( $order );
		}
	},
	5
);

// "Order on hold" email to the customer (shown before the list of bank accounts).
add_action(
	'woocommerce_email_before_order_table',
	function ( $order, $sent_to_admin, $plain_text, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order ) {
			return;
		}
		if ( 'bacs' !== $order->get_payment_method() || ! $order->has_status( 'on-hold' ) ) {
			return;
		}

		if ( $plain_text ) {
			$qris     = kuq_setting( 'qris_image' );
			$merchant = kuq_setting( 'merchant' );

			/* translators: %s: amount to pay */
			echo esc_html( sprintf( __( 'AMOUNT TO PAY: %s', 'kode-unik-qris' ), kuq_total_teks( $order ) ) ) . "\n";
			echo esc_html__( 'Please pay exactly the amount above, including the unique code.', 'kode-unik-qris' ) . "\n";
			/* translators: %s: order number */
			echo esc_html( sprintf( __( 'Order number: %s.', 'kode-unik-qris' ), '#' . $order->get_order_number() ) ) . "\n";
			/* translators: %s: payment deadline */
			echo esc_html( sprintf( __( 'Payment deadline: %s.', 'kode-unik-qris' ), kuq_deadline() ) ) . "\n";
			if ( $qris ) {
				echo esc_html__( 'Pay with QRIS', 'kode-unik-qris' ) . ( $merchant ? ' (' . esc_html( $merchant ) . ')' : '' ) . ': ' . esc_url_raw( $qris ) . "\n";
			}
			echo "\n";
			return;
		}

		kuq_kotak_pembayaran_html( $order, true );
	},
	5,
	4
);
