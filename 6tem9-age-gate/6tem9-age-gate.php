<?php
/**
 * Plugin Name: 6tem9 Age Gate
 * Description: Fenêtre modale générique de vérification d'âge personnalisable (logo image ou texte, titre, textes avec shortcodes, couleurs, âge minimum, activation, exclusion des utilisateurs connectés) sans impact SEO ni conflit CSS.
 * Version: 1.4.0
 * Author: 6temflex
 * Text Domain: 6tem9-age-gate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Empêche l'accès direct au fichier
}

class SixTem9_Age_Gate {

	/**
	 * Nom de l'option enregistrée en base de données
	 */
	private $option_name = 'sixtem9_age_gate_settings';

	/**
	 * Initialisation des hooks WordPress
	 */
	public function __construct() {
		// Hooks d'administration
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// Hooks front-end
		add_action( 'wp_head', array( $this, 'render_inline_css' ), 99 );
		add_action( 'wp_footer', array( $this, 'render_modal_html_and_js' ), 99 );
	}

	/**
	 * Valeurs par défaut des réglages
	 */
	private function get_defaults() {
		return array(
			'enabled'          => 1,
			'hide_logged_in'   => 1,
			'schedule_enabled' => 0,
			'schedule_start'   => '',
			'schedule_end'     => '',
			'logo_url'         => '',
			'brand_name'       => get_bloginfo( 'name' ),
			'title'            => 'Vérification d’âge',
			'min_age'          => 18,
			'subtitle'         => "L'accès à ce site est réservé aux personnes majeures.\nVeuillez indiquer votre date de naissance.",
			'disclaimer'       => "En validant, vous certifiez sur l’honneur que les informations fournies sont exactes et que vous avez l’âge légal requis.",
			'redirect_url'     => 'https://www.google.com',
			'color_primary'    => '#7c3aed',
			'color_accent'     => '#db2777',
		);
	}

	/**
	 * Récupère les options fusionnées avec les valeurs par défaut
	 */
	private function get_settings() {
		$saved = get_option( $this->option_name, array() );
		return wp_parse_args( $saved, $this->get_defaults() );
	}

	/**
	 * Ajoute l'entrée dans le menu Réglages
	 */
	public function add_settings_page() {
		add_options_page(
			"Réglages Vérification d'âge",
			"Vérification d'âge",
			'manage_options',
			'6tem9-age-gate',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Charge le sélecteur de couleur et la médiathèque WordPress sur la page du plugin
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_6tem9-age-gate' !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
	}

	/**
	 * Enregistre le groupe d'options et la fonction de nettoyage
	 */
	public function register_settings() {
		register_setting(
			'sixtem9_age_gate_group',
			$this->option_name,
			array( $this, 'sanitize_settings' )
		);
	}

	/**
	 * Nettoie et valide une date/heure de planification au format HTML5 datetime-local
	 *
	 * @param mixed  $value       Valeur brute soumise par le formulaire.
	 * @param string $field_label Libellé du champ pour les messages d'erreur.
	 * @return string Date formatée (Y-m-d\TH:i) ou chaîne vide.
	 */
	private function sanitize_schedule_datetime( $value, $field_label ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$raw = trim( sanitize_text_field( $value ) );
		if ( '' === $raw ) {
			return '';
		}

		$timezone = wp_timezone();
		$dt       = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $raw, $timezone );
		$errors   = DateTimeImmutable::getLastErrors();
		$has_err  = ( false !== $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 );

		if ( false === $dt || $has_err ) {
			add_settings_error(
				$this->option_name,
				'st9_schedule_invalid_date',
				sprintf( '%s : format de date ou d’heure invalide.', $field_label ),
				'error'
			);
			return '';
		}

		return $dt->format( 'Y-m-d\TH:i' );
	}

	/**
	 * Nettoie et valide les données avant enregistrement
	 */
	public function sanitize_settings( $input ) {
		$defaults = $this->get_defaults();
		$clean    = array();

		$clean['enabled']          = ! empty( $input['enabled'] ) ? 1 : 0;
		$clean['hide_logged_in']   = ! empty( $input['hide_logged_in'] ) ? 1 : 0;
		$clean['schedule_enabled'] = ! empty( $input['schedule_enabled'] ) ? 1 : 0;
		$clean['schedule_start']   = isset( $input['schedule_start'] ) ? $this->sanitize_schedule_datetime( $input['schedule_start'], 'Date de début d’affichage' ) : '';
		$clean['schedule_end']     = isset( $input['schedule_end'] ) ? $this->sanitize_schedule_datetime( $input['schedule_end'], 'Date de fin d’affichage' ) : '';

		// Vérification de cohérence : la date de fin ne peut pas précéder la date de début
		if ( '' !== $clean['schedule_start'] && '' !== $clean['schedule_end'] ) {
			$timezone = wp_timezone();
			$start_dt = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $clean['schedule_start'], $timezone );
			$end_dt   = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $clean['schedule_end'], $timezone );

			if ( $start_dt && $end_dt && $end_dt < $start_dt ) {
				add_settings_error(
					$this->option_name,
					'st9_schedule_invalid_range',
					'La date de fin d’affichage doit être postérieure ou égale à la date de début. La date de fin a été réinitialisée.',
					'error'
				);
				$clean['schedule_end'] = '';
			}
		}

		$clean['logo_url']       = ! empty( $input['logo_url'] ) ? esc_url_raw( $input['logo_url'] ) : '';
		$clean['brand_name']     = isset( $input['brand_name'] ) ? sanitize_text_field( $input['brand_name'] ) : $defaults['brand_name'];
		$clean['title']          = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : $defaults['title'];
		$clean['min_age']        = isset( $input['min_age'] ) ? max( 1, min( 99, absint( $input['min_age'] ) ) ) : 18;
		$clean['subtitle']       = isset( $input['subtitle'] ) ? wp_kses_post( $input['subtitle'] ) : $defaults['subtitle'];
		$clean['disclaimer']     = isset( $input['disclaimer'] ) ? wp_kses_post( $input['disclaimer'] ) : $defaults['disclaimer'];
		$clean['redirect_url']   = ! empty( $input['redirect_url'] ) ? esc_url_raw( $input['redirect_url'] ) : $defaults['redirect_url'];
		$clean['color_primary']  = ! empty( $input['color_primary'] ) ? sanitize_hex_color( $input['color_primary'] ) : $defaults['color_primary'];
		$clean['color_accent']   = ! empty( $input['color_accent'] ) ? sanitize_hex_color( $input['color_accent'] ) : $defaults['color_accent'];

		return $clean;
	}

	/**
	 * Évalue l'état courant de la fenêtre de planification selon le fuseau horaire WordPress
	 *
	 * @param array|null $settings Réglages optionnels déjà chargés.
	 * @return array{state:string,label:string,description:string,badge_class:string}
	 */
	private function get_schedule_status( $settings = null ) {
		if ( null === $settings ) {
			$settings = $this->get_settings();
		}

		if ( empty( $settings['schedule_enabled'] ) ) {
			return array(
				'state'       => 'disabled',
				'label'       => 'Planification désactivée',
				'description' => 'Affichage permanent dès que la vérification d’âge est activée.',
				'badge_class' => 'st9-badge-disabled',
			);
		}

		$timezone    = wp_timezone();
		$now         = current_datetime();
		$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		$start_dt = ! empty( $settings['schedule_start'] )
			? DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $settings['schedule_start'], $timezone )
			: false;
		$end_dt   = ! empty( $settings['schedule_end'] )
			? DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $settings['schedule_end'], $timezone )
			: false;

		if ( $start_dt && $now < $start_dt ) {
			return array(
				'state'       => 'scheduled',
				'label'       => 'Planifiée dans le futur',
				'description' => sprintf( 'La fenêtre d’affichage débutera le %s.', wp_date( $date_format, $start_dt->getTimestamp(), $timezone ) ),
				'badge_class' => 'st9-badge-scheduled',
			);
		}

		if ( $end_dt && $now > $end_dt ) {
			return array(
				'state'       => 'expired',
				'label'       => 'Expirée',
				'description' => sprintf( 'La fenêtre d’affichage s’est terminée le %s.', wp_date( $date_format, $end_dt->getTimestamp(), $timezone ) ),
				'badge_class' => 'st9-badge-expired',
			);
		}

		if ( $start_dt && $end_dt ) {
			$desc = sprintf(
				'Active du %s au %s.',
				wp_date( $date_format, $start_dt->getTimestamp(), $timezone ),
				wp_date( $date_format, $end_dt->getTimestamp(), $timezone )
			);
		} elseif ( $start_dt ) {
			$desc = sprintf( 'Active depuis le %s (sans date de fin).', wp_date( $date_format, $start_dt->getTimestamp(), $timezone ) );
		} elseif ( $end_dt ) {
			$desc = sprintf( 'Active jusqu’au %s.', wp_date( $date_format, $end_dt->getTimestamp(), $timezone ) );
		} else {
			$desc = 'Active immédiatement (aucune borne de date définie).';
		}

		return array(
			'state'       => 'active',
			'label'       => 'Fenêtre active',
			'description' => $desc,
			'badge_class' => 'st9-badge-active',
		);
	}

	/**
	 * Affiche le formulaire d'administration
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings         = $this->get_settings();
		$has_logo         = ! empty( $settings['logo_url'] );
		$schedule_enabled = ! empty( $settings['schedule_enabled'] );
		$schedule_status  = $this->get_schedule_status( $settings );
		$timezone_label   = wp_timezone_string();
		?>
		<style id="st9-admin-schedule-css">
			#st9-schedule-status {
				margin-top: 10px;
				display: flex;
				align-items: center;
				gap: 10px;
				flex-wrap: wrap;
			}
			#st9-schedule-status .st9-schedule-badge {
				display: inline-block;
				padding: 4px 10px;
				border-radius: 999px;
				font-size: 12px;
				font-weight: 600;
				line-height: 1.4;
			}
			#st9-schedule-status .st9-badge-active {
				background: #dcfce7;
				color: #166534;
				border: 1px solid #86efac;
			}
			#st9-schedule-status .st9-badge-scheduled {
				background: #dbeafe;
				color: #1e40af;
				border: 1px solid #93c5fd;
			}
			#st9-schedule-status .st9-badge-expired {
				background: #fee2e2;
				color: #991b1b;
				border: 1px solid #fca5a5;
			}
			#st9-schedule-status .st9-badge-disabled {
				background: #f3f4f6;
				color: #374151;
				border: 1px solid #d1d5db;
			}
			#st9-schedule-status .st9-schedule-note {
				color: #50575e;
				font-size: 13px;
			}
			#st9-schedule-status .st9-schedule-warning {
				width: 100%;
				margin: 2px 0 0 0;
				color: #b45309;
				font-size: 12.5px;
				font-weight: 500;
			}
		</style>
		<div class="wrap">
			<h1>Réglages — Vérification d'âge</h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'sixtem9_age_gate_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Activation</th>
						<td>
							<label for="st9_enabled">
								<input type="checkbox" id="st9_enabled" name="<?php echo esc_attr( $this->option_name ); ?>[enabled]" value="1" <?php checked( 1, $settings['enabled'] ); ?>>
								Afficher la fenêtre de vérification d'âge sur le site
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">Planification</th>
						<td>
							<label for="st9_schedule_enabled">
								<input type="checkbox" id="st9_schedule_enabled" name="<?php echo esc_attr( $this->option_name ); ?>[schedule_enabled]" value="1" <?php checked( 1, $settings['schedule_enabled'] ); ?>>
								Limiter l'affichage à une plage de dates
							</label>
							<div id="st9-schedule-status">
								<span class="st9-schedule-badge <?php echo esc_attr( $schedule_status['badge_class'] ); ?>">
									<?php echo esc_html( $schedule_status['label'] ); ?>
								</span>
								<span class="st9-schedule-note">
									<?php echo esc_html( $schedule_status['description'] ); ?>
								</span>
								<?php if ( $schedule_enabled && empty( $settings['enabled'] ) ) : ?>
									<p class="st9-schedule-warning">
										Attention : la case « Activation » ci-dessus est actuellement décochée, la modale ne s'affichera donc pas.
									</p>
								<?php endif; ?>
							</div>
						</td>
					</tr>
					<tr class="st9-schedule-row" style="<?php echo $schedule_enabled ? '' : 'display:none;'; ?>">
						<th scope="row"><label for="st9_schedule_start">Date de début d'affichage</label></th>
						<td>
							<input type="datetime-local" id="st9_schedule_start" name="<?php echo esc_attr( $this->option_name ); ?>[schedule_start]" value="<?php echo esc_attr( $settings['schedule_start'] ); ?>">
							<p class="description">Optionnel. Laissez vide pour activer immédiatement (fuseau horaire WordPress : <code><?php echo esc_html( $timezone_label ); ?></code>).</p>
						</td>
					</tr>
					<tr class="st9-schedule-row" style="<?php echo $schedule_enabled ? '' : 'display:none;'; ?>">
						<th scope="row"><label for="st9_schedule_end">Date de fin d'affichage</label></th>
						<td>
							<input type="datetime-local" id="st9_schedule_end" name="<?php echo esc_attr( $this->option_name ); ?>[schedule_end]" value="<?php echo esc_attr( $settings['schedule_end'] ); ?>">
							<p class="description">Optionnel. Laissez vide pour un affichage sans date de fin (fuseau horaire WordPress : <code><?php echo esc_html( $timezone_label ); ?></code>).</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Utilisateurs connectés</th>
						<td>
							<label for="st9_hide_logged_in">
								<input type="checkbox" id="st9_hide_logged_in" name="<?php echo esc_attr( $this->option_name ); ?>[hide_logged_in]" value="1" <?php checked( 1, $settings['hide_logged_in'] ); ?>>
								Ne pas afficher la vérification d'âge aux utilisateurs connectés
							</label>
							<p class="description">Permet aux administrateurs et clients connectés de naviguer sans être bloqués (pensez à tester en navigation privée).</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_logo_url">Logo (image)</label></th>
						<td>
							<div id="st9-logo-preview-wrapper" style="margin-bottom: 10px; <?php echo $has_logo ? '' : 'display:none;'; ?>">
								<img id="st9-logo-preview" src="<?php echo esc_url( $settings['logo_url'] ); ?>" alt="Aperçu du logo" style="max-height: 70px; max-width: 240px; width: auto; height: auto; display: block; border: 1px solid #ddd; padding: 6px; background: #fff; border-radius: 6px;">
							</div>
							<input type="hidden" id="st9_logo_url" name="<?php echo esc_attr( $this->option_name ); ?>[logo_url]" value="<?php echo esc_attr( $settings['logo_url'] ); ?>">
							<button type="button" class="button" id="st9-upload-logo-btn">Choisir un logo</button>
							<button type="button" class="button" id="st9-remove-logo-btn" style="<?php echo $has_logo ? '' : 'display:none;'; ?>">Supprimer</button>
							<p class="description">Si une image est définie, elle remplace le logo texte ci-dessous (hauteur maximale affichée : 75 px).</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_brand_name">Nom affiché (logo texte)</label></th>
						<td>
							<input type="text" id="st9_brand_name" name="<?php echo esc_attr( $this->option_name ); ?>[brand_name]" value="<?php echo esc_attr( $settings['brand_name'] ); ?>" class="regular-text">
							<p class="description">Affiché si aucune image n'est choisie (et utilisé comme texte alternatif de l'image).</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_title">Titre de la fenêtre</label></th>
						<td>
							<input type="text" id="st9_title" name="<?php echo esc_attr( $this->option_name ); ?>[title]" value="<?php echo esc_attr( $settings['title'] ); ?>" class="regular-text">
							<p class="description">Ex. : Vérification d’âge, Accès réservé aux majeurs, etc.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_min_age">Âge minimum requis</label></th>
						<td>
							<input type="number" id="st9_min_age" name="<?php echo esc_attr( $this->option_name ); ?>[min_age]" value="<?php echo esc_attr( $settings['min_age'] ); ?>" min="1" max="99" class="small-text"> ans
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_subtitle">Texte d'introduction</label></th>
						<td>
							<textarea id="st9_subtitle" name="<?php echo esc_attr( $this->option_name ); ?>[subtitle]" rows="3" class="large-text"><?php echo esc_textarea( $settings['subtitle'] ); ?></textarea>
							<p class="description">Supporte le HTML simple et les shortcodes WordPress.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_disclaimer">Mention légale (bas de fenêtre)</label></th>
						<td>
							<textarea id="st9_disclaimer" name="<?php echo esc_attr( $this->option_name ); ?>[disclaimer]" rows="3" class="large-text"><?php echo esc_textarea( $settings['disclaimer'] ); ?></textarea>
							<p class="description">Supporte le HTML simple et les shortcodes WordPress (utile pour un lien vers les CGV ou la politique de confidentialité).</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_redirect_url">URL de redirection si mineur</label></th>
						<td>
							<input type="url" id="st9_redirect_url" name="<?php echo esc_attr( $this->option_name ); ?>[redirect_url]" value="<?php echo esc_attr( $settings['redirect_url'] ); ?>" class="regular-text">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_color_primary">Couleur principale</label></th>
						<td>
							<input type="text" id="st9_color_primary" name="<?php echo esc_attr( $this->option_name ); ?>[color_primary]" value="<?php echo esc_attr( $settings['color_primary'] ); ?>" class="st9-color-field" data-default-color="#7c3aed">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="st9_color_accent">Couleur secondaire (dégradé)</label></th>
						<td>
							<input type="text" id="st9_color_accent" name="<?php echo esc_attr( $this->option_name ); ?>[color_accent]" value="<?php echo esc_attr( $settings['color_accent'] ); ?>" class="st9-color-field" data-default-color="#db2777">
							<p class="description">Choisissez la même couleur que la principale pour un bouton uni.</p>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Enregistrer les réglages' ); ?>
			</form>
		</div>
		<script>
			jQuery(document).ready(function($) {
				// Sélecteur de couleur
				$('.st9-color-field').wpColorPicker();

				// Sélecteur de logo via la médiathèque WordPress
				let mediaUploader;
				$('#st9-upload-logo-btn').on('click', function(e) {
					e.preventDefault();
					if (mediaUploader) {
						mediaUploader.open();
						return;
					}
					mediaUploader = wp.media({
						title: 'Choisir un logo',
						button: { text: 'Utiliser ce logo' },
						library: { type: 'image' },
						multiple: false
					});
					mediaUploader.on('select', function() {
						const attachment = mediaUploader.state().get('selection').first().toJSON();
						$('#st9_logo_url').val(attachment.url);
						$('#st9-logo-preview').attr('src', attachment.url);
						$('#st9-logo-preview-wrapper, #st9-remove-logo-btn').show();
					});
					mediaUploader.open();
				});

				$('#st9-remove-logo-btn').on('click', function(e) {
					e.preventDefault();
					$('#st9_logo_url').val('');
					$('#st9-logo-preview').attr('src', '');
					$('#st9-logo-preview-wrapper, #st9-remove-logo-btn').hide();
				});

				// Affichage conditionnel des champs de planification
				$('#st9_schedule_enabled').on('change', function() {
					if ($(this).is(':checked')) {
						$('.st9-schedule-row').show();
					} else {
						$('.st9-schedule-row').hide();
					}
				});
			});
		</script>
		<?php
	}

	/**
	 * Vérifie si la modale doit s'afficher sur la requête courante
	 */
	private function should_display() {
		if ( is_admin() ) {
			return false;
		}

		$settings = $this->get_settings();

		if ( empty( $settings['enabled'] ) ) {
			return false;
		}

		if ( ! empty( $settings['hide_logged_in'] ) && is_user_logged_in() ) {
			return false;
		}

		// Vérification de la fenêtre de planification si activée
		if ( ! empty( $settings['schedule_enabled'] ) ) {
			$schedule_status = $this->get_schedule_status( $settings );
			if ( 'active' !== $schedule_status['state'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Injecte le CSS isolé dans le <head>
	 */
	public function render_inline_css() {
		if ( ! $this->should_display() ) {
			return;
		}

		$settings = $this->get_settings();
		$c1       = esc_attr( $settings['color_primary'] );
		$c2       = esc_attr( $settings['color_accent'] );
		?>
		<style id="st9-age-gate-css">
			#st9-age-gate,
			#st9-age-gate * {
				box-sizing: border-box;
				font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
			}

			#st9-age-gate {
				position: fixed;
				inset: 0;
				background: rgba(17, 24, 39, 0.72);
				backdrop-filter: blur(10px);
				-webkit-backdrop-filter: blur(10px);
				display: flex;
				align-items: center;
				justify-content: center;
				z-index: 999999;
				padding: 20px;
				margin: 0;
			}

			#st9-age-gate.st9-hidden {
				display: none !important;
			}

			#st9-age-gate .st9-age-box {
				background: #ffffff;
				border-radius: 20px;
				padding: 40px 36px;
				max-width: 440px;
				width: 100%;
				text-align: center;
				box-shadow: 0 20px 50px -12px rgba(0, 0, 0, 0.25);
				border: 1px solid #f3f4f6;
				margin: 0 auto;
			}

			#st9-age-gate .st9-logo-img {
				max-height: 75px;
				max-width: 240px;
				width: auto;
				height: auto;
				margin: 0 auto 8px auto;
				display: block;
				object-fit: contain;
			}

			#st9-age-gate .st9-logo {
				font-size: 1.8rem;
				font-weight: 700;
				letter-spacing: -0.5px;
				margin: 0 0 6px 0;
				background: linear-gradient(90deg, <?php echo $c1; ?>, <?php echo $c2; ?>);
				-webkit-background-clip: text;
				-webkit-text-fill-color: transparent;
				line-height: 1.2;
			}

			#st9-age-gate .st9-title {
				font-size: 1.45rem;
				margin: 18px 0 10px 0;
				color: #1f2937;
				font-weight: 650;
				line-height: 1.3;
			}

			#st9-age-gate .st9-subtitle {
				color: #6b7280;
				font-size: 0.95rem;
				line-height: 1.5;
				margin: 0 0 26px 0;
			}

			#st9-age-gate .st9-subtitle a {
				color: <?php echo $c1; ?>;
				text-decoration: underline;
			}

			#st9-age-gate .st9-form-group {
				text-align: left;
				margin: 0 0 20px 0;
			}

			#st9-age-gate .st9-form-group label {
				display: block;
				font-size: 0.85rem;
				color: #4b5563;
				margin: 0 0 8px 0;
				font-weight: 500;
			}

			#st9-age-gate .st9-form-group input[type="date"] {
				width: 100%;
				padding: 13px 14px;
				border-radius: 12px;
				border: 1px solid #e5e7eb;
				background: #fafafa;
				color: #111827;
				font-size: 1rem;
				outline: none;
				transition: all 0.2s ease;
				margin: 0;
				height: auto;
			}

			#st9-age-gate .st9-form-group input[type="date"]:focus {
				border-color: <?php echo $c1; ?>;
				box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.08);
			}

			#st9-age-gate .st9-error-message {
				color: #dc2626;
				font-size: 0.85rem;
				margin-top: 10px;
				display: none;
				line-height: 1.4;
			}

			#st9-age-gate .st9-btn {
				width: 100%;
				padding: 14px 20px;
				border-radius: 12px;
				font-size: 1rem;
				font-weight: 600;
				cursor: pointer;
				border: none;
				transition: all 0.2s ease;
				margin: 6px 0 0 0;
				background: linear-gradient(90deg, <?php echo $c1; ?>, <?php echo $c2; ?>);
				color: #ffffff;
				text-transform: none;
				letter-spacing: normal;
			}

			#st9-age-gate .st9-btn:hover {
				transform: translateY(-1px);
				opacity: 0.94;
			}

			#st9-age-gate .st9-disclaimer {
				margin: 24px 0 0 0;
				font-size: 0.72rem;
				color: #9ca3af;
				line-height: 1.45;
			}

			#st9-age-gate .st9-disclaimer a {
				color: #6b7280;
				text-decoration: underline;
			}

			@media (max-width: 480px) {
				#st9-age-gate .st9-age-box {
					padding: 30px 22px;
				}
			}
		</style>
		<?php
	}

	/**
	 * Injecte le HTML et le JS dans le footer
	 */
	public function render_modal_html_and_js() {
		if ( ! $this->should_display() ) {
			return;
		}

		$settings    = $this->get_settings();
		$min_age     = (int) $settings['min_age'];
		$brand_name  = $settings['brand_name'];
		$logo_url    = $settings['logo_url'];
		$title       = $settings['title'];
		$storage_key = 'st9_age_verified_' . get_current_blog_id();
		?>
		<div id="st9-age-gate" role="dialog" aria-modal="true" aria-labelledby="st9-age-title">
			<div class="st9-age-box">
				<?php if ( ! empty( $logo_url ) ) : ?>
					<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $brand_name ); ?>" class="st9-logo-img">
				<?php elseif ( ! empty( $brand_name ) ) : ?>
					<div class="st9-logo"><?php echo esc_html( $brand_name ); ?></div>
				<?php endif; ?>

				<?php if ( ! empty( $title ) ) : ?>
					<div id="st9-age-title" class="st9-title"><?php echo esc_html( $title ); ?></div>
				<?php endif; ?>

				<?php if ( ! empty( $settings['subtitle'] ) ) : ?>
					<div class="st9-subtitle">
						<?php echo wp_kses_post( nl2br( do_shortcode( $settings['subtitle'] ) ) ); ?>
					</div>
				<?php endif; ?>

				<div class="st9-form-group">
					<label for="st9-birthdate">Date de naissance</label>
					<input type="date" id="st9-birthdate" required>
					<div class="st9-error-message" id="st9-error-msg">
						Vous devez avoir au moins <?php echo esc_html( $min_age ); ?> ans pour accéder à ce site.
					</div>
				</div>

				<button type="button" class="st9-btn" id="st9-confirm-btn">
					Confirmer mon âge
				</button>

				<?php if ( ! empty( $settings['disclaimer'] ) ) : ?>
					<div class="st9-disclaimer">
						<?php echo wp_kses_post( nl2br( do_shortcode( $settings['disclaimer'] ) ) ); ?>
					</div>
				<?php endif; ?>
			</div>
		</div>

		<script id="st9-age-gate-js">
			(function() {
				const AGE_MINIMUM  = <?php echo wp_json_encode( $min_age ); ?>;
				const STORAGE_KEY  = <?php echo wp_json_encode( $storage_key ); ?>;
				const REDIRECT_URL = <?php echo wp_json_encode( esc_url_raw( $settings['redirect_url'] ) ); ?>;
				const BRAND_NAME   = <?php echo wp_json_encode( $brand_name ? $brand_name : 'ce site' ); ?>;

				const gate       = document.getElementById('st9-age-gate');
				const birthInput = document.getElementById('st9-birthdate');
				const errorMsg   = document.getElementById('st9-error-msg');
				const confirmBtn = document.getElementById('st9-confirm-btn');

				if (!gate || !birthInput || !confirmBtn) return;

				if (localStorage.getItem(STORAGE_KEY) === 'true') {
					gate.classList.add('st9-hidden');
					return;
				}

				document.documentElement.style.overflow = 'hidden';
				birthInput.max = new Date().toISOString().split('T')[0];

				function calculateAge(birthdate) {
					const today = new Date();
					const birth = new Date(birthdate);
					let age = today.getFullYear() - birth.getFullYear();
					const m = today.getMonth() - birth.getMonth();
					if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) {
						age--;
					}
					return age;
				}

				function unlockSite() {
					localStorage.setItem(STORAGE_KEY, 'true');
					gate.classList.add('st9-hidden');
					document.documentElement.style.overflow = '';
				}

				function handleCheckAge() {
					const birthdate = birthInput.value;

					if (!birthdate) {
						errorMsg.style.display = 'block';
						errorMsg.textContent = 'Veuillez indiquer votre date de naissance.';
						return;
					}

					const age = calculateAge(birthdate);

					if (age >= AGE_MINIMUM) {
						unlockSite();
					} else {
						errorMsg.style.display = 'block';
						errorMsg.textContent = 'Vous devez avoir au moins ' + AGE_MINIMUM + ' ans pour accéder à ' + BRAND_NAME + '.';
						setTimeout(function() {
							window.location.href = REDIRECT_URL;
						}, 2500);
					}
				}

				confirmBtn.addEventListener('click', handleCheckAge);
			})();
		</script>
		<?php
	}
}

new SixTem9_Age_Gate();
