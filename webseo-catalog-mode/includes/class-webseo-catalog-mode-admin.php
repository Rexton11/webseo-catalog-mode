<?php
/**
 * Admin settings screen for WebSEO Catalog Mode.
 *
 * @package WebSEO_Catalog_Mode
 */

defined( 'ABSPATH' ) || exit;

final class WebSEO_Catalog_Mode_Admin {

	/**
	 * Page slug.
	 */
	const PAGE_SLUG = 'webseo-catalog-mode';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Register submenu under WooCommerce.
	 */
	public function register_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Режим каталога (WebSEO)', 'webseo-catalog-mode' ),
			__( 'Режим каталога', 'webseo-catalog-mode' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register option and sanitizer via WordPress Settings API.
	 */
	public function register_settings() {
		register_setting(
			'webseo_cm_settings_group',
			WEBSEO_CM_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => webseo_cm_get_defaults(),
			)
		);
	}

	/**
	 * Sanitize and validate submitted settings.
	 *
	 * @param mixed $raw Submitted values.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $raw ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return webseo_cm_get_settings();
		}
		if ( ! is_array( $raw ) ) {
			return webseo_cm_get_defaults();
		}

		$allowed_modes   = array( 'none', 'all', 'guests', 'outofstock' );
		$allowed_targets = array( 'shop', 'home', 'custom' );

		$hide_price = isset( $raw['hide_price_mode'] ) ? sanitize_key( (string) $raw['hide_price_mode'] ) : 'guests';
		if ( ! in_array( $hide_price, $allowed_modes, true ) ) {
			$hide_price = 'guests';
		}

		$hide_cart = isset( $raw['hide_cart_mode'] ) ? sanitize_key( (string) $raw['hide_cart_mode'] ) : 'all';
		if ( ! in_array( $hide_cart, $allowed_modes, true ) ) {
			$hide_cart = 'all';
		}

		$redirect_target = isset( $raw['redirect_target'] ) ? sanitize_key( (string) $raw['redirect_target'] ) : 'shop';
		if ( ! in_array( $redirect_target, $allowed_targets, true ) ) {
			$redirect_target = 'shop';
		}

		$excluded_cats = array();
		if ( ! empty( $raw['excluded_categories'] ) && is_array( $raw['excluded_categories'] ) ) {
			$excluded_cats = array_values( array_unique( array_filter( array_map( 'absint', $raw['excluded_categories'] ) ) ) );
		}

		$valid_roles    = array_keys( wp_roles()->roles );
		$excluded_roles = array();
		if ( ! empty( $raw['excluded_roles'] ) && is_array( $raw['excluded_roles'] ) ) {
			foreach ( $raw['excluded_roles'] as $role ) {
				$role_key = sanitize_key( (string) $role );
				if ( in_array( $role_key, $valid_roles, true ) ) {
					$excluded_roles[] = $role_key;
				}
			}
			$excluded_roles = array_values( array_unique( $excluded_roles ) );
		}

		return array(
			'enabled'             => ! empty( $raw['enabled'] ) ? 1 : 0,
			'hide_price_mode'     => $hide_price,
			'price_placeholder'   => isset( $raw['price_placeholder'] ) ? sanitize_text_field( (string) $raw['price_placeholder'] ) : '',
			'hide_cart_mode'      => $hide_cart,
			'show_cta_button'     => ! empty( $raw['show_cta_button'] ) ? 1 : 0,
			'cta_button_text'     => isset( $raw['cta_button_text'] ) ? sanitize_text_field( (string) $raw['cta_button_text'] ) : '',
			'cta_button_url'      => isset( $raw['cta_button_url'] ) ? esc_url_raw( trim( (string) $raw['cta_button_url'] ) ) : '',
			'cta_button_new_tab'  => ! empty( $raw['cta_button_new_tab'] ) ? 1 : 0,
			'disable_checkout'    => ! empty( $raw['disable_checkout'] ) ? 1 : 0,
			'redirect_target'     => $redirect_target,
			'redirect_custom_url' => isset( $raw['redirect_custom_url'] ) ? esc_url_raw( trim( (string) $raw['redirect_custom_url'] ) ) : '',
			'excluded_categories' => $excluded_cats,
			'excluded_roles'      => $excluded_roles,
		);
	}

	/**
	 * Render admin settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Недостаточно прав для доступа к настройкам.', 'webseo-catalog-mode' ) );
		}

		$s          = webseo_cm_get_settings();
		$opt_name   = WEBSEO_CM_OPTION_KEY;
		$roles      = wp_roles()->get_names();
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $categories ) ) {
			$categories = array();
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Режим каталога, скрытие цен и кнопки корзины (WooCommerce)', 'webseo-catalog-mode' ); ?></h1>
			<p class="description">
				<?php echo esc_html__( 'Переводит магазин в режим витрины без правки шаблонов темы. Совместимо с HPOS.', 'webseo-catalog-mode' ); ?>
			</p>

			<form method="post" action="options.php" style="max-width:920px;margin-top:16px;">
				<?php settings_fields( 'webseo_cm_settings_group' ); ?>

				<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:18px 22px;margin-bottom:18px;">
					<h2 style="margin-top:0;"><?php echo esc_html__( 'Основные настройки', 'webseo-catalog-mode' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php echo esc_html__( 'Статус модуля', 'webseo-catalog-mode' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $opt_name ); ?>[enabled]" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>>
									<?php echo esc_html__( 'Включить режим каталога на сайте', 'webseo-catalog-mode' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="webseo-cm-hide-price"><?php echo esc_html__( 'Скрывать цены', 'webseo-catalog-mode' ); ?></label></th>
							<td>
								<select id="webseo-cm-hide-price" name="<?php echo esc_attr( $opt_name ); ?>[hide_price_mode]">
									<option value="none" <?php selected( $s['hide_price_mode'], 'none' ); ?>><?php echo esc_html__( 'Не скрывать', 'webseo-catalog-mode' ); ?></option>
									<option value="guests" <?php selected( $s['hide_price_mode'], 'guests' ); ?>><?php echo esc_html__( 'Только для гостей (B2B-режим)', 'webseo-catalog-mode' ); ?></option>
									<option value="all" <?php selected( $s['hide_price_mode'], 'all' ); ?>><?php echo esc_html__( 'Для всех посетителей', 'webseo-catalog-mode' ); ?></option>
									<option value="outofstock" <?php selected( $s['hide_price_mode'], 'outofstock' ); ?>><?php echo esc_html__( 'Только для товаров «Нет в наличии»', 'webseo-catalog-mode' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="webseo-cm-price-text"><?php echo esc_html__( 'Текст вместо цены', 'webseo-catalog-mode' ); ?></label></th>
							<td>
								<input type="text" id="webseo-cm-price-text" class="regular-text" name="<?php echo esc_attr( $opt_name ); ?>[price_placeholder]" value="<?php echo esc_attr( (string) $s['price_placeholder'] ); ?>" placeholder="Цена по запросу">
								<p class="description"><?php echo esc_html__( 'Оставьте пустым, чтобы полностью убрать блок цены.', 'webseo-catalog-mode' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="webseo-cm-hide-cart"><?php echo esc_html__( 'Скрывать кнопку «В корзину»', 'webseo-catalog-mode' ); ?></label></th>
							<td>
								<select id="webseo-cm-hide-cart" name="<?php echo esc_attr( $opt_name ); ?>[hide_cart_mode]">
									<option value="none" <?php selected( $s['hide_cart_mode'], 'none' ); ?>><?php echo esc_html__( 'Не скрывать', 'webseo-catalog-mode' ); ?></option>
									<option value="all" <?php selected( $s['hide_cart_mode'], 'all' ); ?>><?php echo esc_html__( 'Для всех посетителей', 'webseo-catalog-mode' ); ?></option>
									<option value="guests" <?php selected( $s['hide_cart_mode'], 'guests' ); ?>><?php echo esc_html__( 'Только для гостей', 'webseo-catalog-mode' ); ?></option>
									<option value="outofstock" <?php selected( $s['hide_cart_mode'], 'outofstock' ); ?>><?php echo esc_html__( 'Только для товаров «Нет в наличии»', 'webseo-catalog-mode' ); ?></option>
								</select>
							</td>
						</tr>
					</table>
				</div>

				<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:18px 22px;margin-bottom:18px;">
					<h2 style="margin-top:0;"><?php echo esc_html__( 'Кнопка вместо «В корзину»', 'webseo-catalog-mode' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php echo esc_html__( 'Показывать CTA-кнопку', 'webseo-catalog-mode' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $opt_name ); ?>[show_cta_button]" value="1" <?php checked( ! empty( $s['show_cta_button'] ) ); ?>>
									<?php echo esc_html__( 'Выводить кнопку запроса цены в каталоге и карточке товара', 'webseo-catalog-mode' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="webseo-cm-cta-text"><?php echo esc_html__( 'Текст кнопки', 'webseo-catalog-mode' ); ?></label></th>
							<td>
								<input type="text" id="webseo-cm-cta-text" class="regular-text" name="<?php echo esc_attr( $opt_name ); ?>[cta_button_text]" value="<?php echo esc_attr( (string) $s['cta_button_text'] ); ?>" placeholder="Уточнить цену">
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="webseo-cm-cta-url"><?php echo esc_html__( 'Ссылка кнопки', 'webseo-catalog-mode' ); ?></label></th>
							<td>
								<input type="url" id="webseo-cm-cta-url" class="large-text" name="<?php echo esc_attr( $opt_name ); ?>[cta_button_url]" value="<?php echo esc_attr( (string) $s['cta_button_url'] ); ?>" placeholder="https://t.me/username или https://example.com/contacts/">
								<p class="description">
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $opt_name ); ?>[cta_button_new_tab]" value="1" <?php checked( ! empty( $s['cta_button_new_tab'] ) ); ?>>
										<?php echo esc_html__( 'Открывать в новой вкладке', 'webseo-catalog-mode' ); ?>
									</label>
								</p>
							</td>
						</tr>
					</table>
				</div>

				<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:18px 22px;margin-bottom:18px;">
					<h2 style="margin-top:0;"><?php echo esc_html__( 'Корзина, чекаут и исключения', 'webseo-catalog-mode' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php echo esc_html__( 'Блокировка корзины и заказа', 'webseo-catalog-mode' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $opt_name ); ?>[disable_checkout]" value="1" <?php checked( ! empty( $s['disable_checkout'] ) ); ?>>
									<?php echo esc_html__( 'Перенаправлять со страниц /cart и /checkout', 'webseo-catalog-mode' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="webseo-cm-redirect-target"><?php echo esc_html__( 'Куда перенаправлять', 'webseo-catalog-mode' ); ?></label></th>
							<td>
								<select id="webseo-cm-redirect-target" name="<?php echo esc_attr( $opt_name ); ?>[redirect_target]">
									<option value="shop" <?php selected( $s['redirect_target'], 'shop' ); ?>><?php echo esc_html__( 'На страницу магазина', 'webseo-catalog-mode' ); ?></option>
									<option value="home" <?php selected( $s['redirect_target'], 'home' ); ?>><?php echo esc_html__( 'На главную страницу', 'webseo-catalog-mode' ); ?></option>
									<option value="custom" <?php selected( $s['redirect_target'], 'custom' ); ?>><?php echo esc_html__( 'На произвольный URL', 'webseo-catalog-mode' ); ?></option>
								</select>
								<p style="margin-top:8px;">
									<input type="url" class="regular-text" name="<?php echo esc_attr( $opt_name ); ?>[redirect_custom_url]" value="<?php echo esc_attr( (string) $s['redirect_custom_url'] ); ?>" placeholder="https://example.com/contacts/">
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Исключить роли пользователей', 'webseo-catalog-mode' ); ?></th>
							<td>
								<?php foreach ( $roles as $role_key => $role_label ) : ?>
									<label style="display:inline-block;margin:0 16px 6px 0;">
										<input type="checkbox" name="<?php echo esc_attr( $opt_name ); ?>[excluded_roles][]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, (array) $s['excluded_roles'], true ) ); ?>>
										<?php echo esc_html( translate_user_role( $role_label ) ); ?>
									</label>
								<?php endforeach; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Исключить категории товаров', 'webseo-catalog-mode' ); ?></th>
							<td>
								<?php if ( empty( $categories ) ) : ?>
									<span class="description"><?php echo esc_html__( 'Категории товаров пока не созданы.', 'webseo-catalog-mode' ); ?></span>
								<?php else : ?>
									<div style="max-height:170px;overflow-y:auto;border:1px solid #dcdcde;border-radius:4px;padding:8px 10px;background:#f6f7f7;">
										<?php foreach ( $categories as $cat ) : ?>
											<label style="display:block;margin-bottom:4px;">
												<input type="checkbox" name="<?php echo esc_attr( $opt_name ); ?>[excluded_categories][]" value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php checked( in_array( (int) $cat->term_id, array_map( 'intval', (array) $s['excluded_categories'] ), true ) ); ?>>
												<?php echo esc_html( $cat->name ); ?>
											</label>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Сохранить настройки', 'webseo-catalog-mode' ) ); ?>
			</form>

			<div style="max-width:920px;margin-top:24px;padding:18px 22px;background:#f8fafc;border:1px solid #cbd5e1;border-left:4px solid #2563eb;border-radius:6px;">
				<h2 style="margin:0 0 8px;font-size:15px;"><?php echo esc_html__( 'Автор, поддержка и доработки', 'webseo-catalog-mode' ); ?></h2>
				<p style="margin:0 0 10px;color:#334155;">
					<?php echo esc_html__( 'Автор: Андрей Парфенович. Модуль бесплатный. Нужна доработка под проект, ускорение сайта или SEO?', 'webseo-catalog-mode' ); ?>
				</p>
				<p style="margin:0;display:flex;flex-wrap:wrap;gap:14px;">
					<a href="<?php echo esc_url( 'https://t.me/webseoby' ); ?>" target="_blank" rel="noopener noreferrer" style="font-weight:600;text-decoration:none;">
						<?php echo esc_html__( 'Telegram: @webseoby', 'webseo-catalog-mode' ); ?>
					</a>
					<a href="<?php echo esc_url( 'https://web-seo.by/modules/' ); ?>" target="_blank" rel="noopener noreferrer" style="text-decoration:none;">
						<?php echo esc_html__( 'Другие модули', 'webseo-catalog-mode' ); ?>
					</a>
					<a href="<?php echo esc_url( 'https://web-seo.by/' ); ?>" target="_blank" rel="noopener noreferrer" style="text-decoration:none;">
						<?php echo esc_html__( 'Сайт web-seo.by', 'webseo-catalog-mode' ); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}
}
