<?php
/**
 * The settings page under Settings, the link to it on the plugins screen, and a notice while
 * the installation code is missing.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {

	const PAGE = 'vallonic-assistant';

	public function init() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_notices', array( $this, 'missing_code_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VALLONIC_ASSISTANT_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		add_options_page( Brand::NAME, Brand::NAME, 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'vallonic-assistant' ) )
		);

		return $links;
	}

	public function missing_code_notice() {
		if ( ! current_user_can( 'manage_options' ) || Settings::property_id() !== '' ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && $screen->id === 'settings_page_' . self::PAGE ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			wp_kses(
				sprintf(
					/* translators: %s: link to the settings page, named after the product. */
					__( 'The Assistant is not on your site yet: add your installation code under %s.', 'vallonic-assistant' ),
					sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html( __( 'Settings', 'vallonic-assistant' ) . ' → ' . Brand::NAME ) )
				),
				array( 'a' => array( 'href' => array() ) )
			)
		);
	}

	/**
	 * Connect, above the fields it fills in, with the outcome of the last attempt.
	 */
	private function render_connect( $connected ) {
		$notice = Connect::pull_notice();

		if ( $notice !== '' ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $notice ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a message.
		if ( isset( $_GET['vallonic_assistant_connect'] ) && $_GET['vallonic_assistant_connect'] === 'connected' ) {
			printf( '<div class="notice notice-success"><p>%s</p></div>', esc_html__( 'Connected. The Assistant now shows on your site.', 'vallonic-assistant' ) );
		}
		?>
		<p>
			<?php
			echo esc_html(
				$connected
					? __( 'This site is connected. Connect again to choose another property.', 'vallonic-assistant' )
					/* translators: %s: the product's name. */
					: sprintf( __( 'Connect this site to your %s dashboard: you choose the property there, and the rest is filled in here.', 'vallonic-assistant' ), Brand::NAME )
			);
			?>
		</p>
		<p>
			<a class="button <?php echo $connected ? '' : 'button-primary'; ?>" href="<?php echo esc_url( Connect::start_url() ); ?>">
				<?php echo esc_html( $connected ? __( 'Connect again', 'vallonic-assistant' ) : __( 'Connect', 'vallonic-assistant' ) ); ?>
			</a>
		</p>
		<?php
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = Settings::get();
		$has_secret = Settings::secret() !== '';
		$connected  = Settings::connection() !== null;
		$option     = Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php echo esc_html( Brand::NAME ); ?></h1>
			<?php settings_errors( Settings::GROUP ); ?>
			<?php $this->render_connect( $settings['property_id'] !== '' ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( Settings::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="vallonic-assistant-code"><?php esc_html_e( 'Installation code', 'vallonic-assistant' ); ?></label>
						</th>
						<td>
							<input type="text" id="vallonic-assistant-code" class="regular-text code"
								name="<?php echo esc_attr( $option ); ?>[property_id]"
								value="<?php echo esc_attr( $settings['property_id'] ); ?>" autocomplete="off" />
							<p class="description"><?php esc_html_e( 'Filled in by Connect. Or paste the installation code from the dashboard (Widget → Installation), or only the ID in it.', 'vallonic-assistant' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Widget', 'vallonic-assistant' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[enabled]" value="1" <?php checked( $settings['enabled'] ); ?> />
								<?php esc_html_e( 'Show the Assistant on this site', 'vallonic-assistant' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Recognise signed-in customers', 'vallonic-assistant' ); ?></h2>
				<?php if ( $connected ) : ?>
					<p><?php esc_html_e( 'On. Connect gave this site a key of its own, with which it tells the Assistant which customer is signed in.', 'vallonic-assistant' ); ?></p>
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<?php if ( class_exists( 'WooCommerce' ) ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Orders', 'vallonic-assistant' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[orders]" value="1" <?php checked( $settings['orders'] ); ?> />
								<input type="hidden" name="<?php echo esc_attr( $option ); ?>[orders_shown]" value="1" />
								<?php esc_html_e( 'Let the Assistant look up the status of an order', 'vallonic-assistant' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Only one order at a time, with its order number and the postcode or e-mail address it was placed with, or the signed-in customer\'s own orders. The Assistant gets the status, dates, items and track and trace, never names, addresses or phone numbers.', 'vallonic-assistant' ); ?></p>
							<?php if ( ! $connected ) : ?>
								<p class="description"><?php esc_html_e( 'Needs Connect.', 'vallonic-assistant' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<?php endif; ?>
					<?php if ( ! $connected ) : ?>
					<tr>
						<th scope="row">
							<label for="vallonic-assistant-secret"><?php esc_html_e( 'Key for signed-in customers', 'vallonic-assistant' ); ?></label>
						</th>
						<td>
							<input type="password" id="vallonic-assistant-secret" class="regular-text code"
								name="<?php echo esc_attr( Settings::SECRET_OPTION ); ?>" value="" autocomplete="new-password" />
							<p class="description"><?php esc_html_e( 'Not needed with Connect. Only if this site cannot connect: the key from the dashboard (Widget → Installation → Recognise signed-in customers). Leave empty to keep the current key.', 'vallonic-assistant' ); ?></p>
							<?php if ( $has_secret ) : ?>
								<p><?php esc_html_e( 'A key is set.', 'vallonic-assistant' ); ?></p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Settings::SECRET_REMOVE_FIELD ); ?>" value="1" />
									<?php esc_html_e( 'Remove the key', 'vallonic-assistant' ); ?>
								</label>
							<?php endif; ?>
						</td>
					</tr>
					<?php endif; ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
