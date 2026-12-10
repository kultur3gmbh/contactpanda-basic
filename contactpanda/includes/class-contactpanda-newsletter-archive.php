<?php

defined( 'ABSPATH' ) || exit;

/** Explicit publication of a mailing as a public archive issue. */
final class ContactPanda_Newsletter_Archive {
	public static function available() {
		return (bool) apply_filters( 'contactpanda_newsletter_archive_available', false );
	}

	public static function eligible( array $campaign ) {
		return in_array( $campaign['status'], array( 'queued', 'sending', 'cancelled' ), true )
			|| ( absint( $campaign['sent_count'] ) > 0 && in_array( $campaign['status'], array( 'completed', 'sent', 'imported' ), true ) );
	}

	public static function render_switch( array $campaign ) {
		$id = absint( $campaign['id'] );
		$visible = ! empty( $campaign['archive_visible'] );
		$eligible = self::eligible( $campaign );
		echo '<form class="contactpanda-archive-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="contactpanda_archive_mailing"><input type="hidden" name="campaign_id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'contactpanda_archive_mailing_' . $id );
		echo '<button class="panda-switch panda-switch-small" role="switch" type="submit" name="archive_visible" value="' . esc_attr( $visible ? '0' : '1' ) . '" aria-checked="' . esc_attr( $visible ? 'true' : 'false' ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: newsletter title. */ __( 'In archive: %s', 'contactpanda' ), $campaign['subject'] ?: $campaign['name'] ) ) . '"' . disabled( ! $eligible && ! $visible, true, false ) . '><span aria-hidden="true">' . esc_html( $visible ? __( 'On', 'contactpanda' ) : __( 'Off', 'contactpanda' ) ) . '</span></button><span class="contactpanda-archive-feedback" role="status"></span></form>';
	}

	/** Retain the newsletter's responsive styles in the sandboxed preview. */
	public static function sanitize_content( $html ) {
		$allowed = wp_kses_allowed_html( 'post' );
		$allowed['style'] = array( 'media' => true, 'type' => true );
		$html = preg_replace( '@<script\b[^>]*>.*?</script\s*>@is', '', (string) $html );
		$tags = new WP_HTML_Tag_Processor( wp_kses( $html, $allowed ) );
		while ( $tags->next_tag() ) {
			foreach ( array( 'href', 'src' ) as $attribute ) {
				$url = $tags->get_attribute( $attribute );
				if ( is_string( $url ) && ContactPanda_Basic_Newsletter_Campaigns::is_private_link( $url ) ) {
					$tags->remove_attribute( $attribute );
				}
			}
			$tags->remove_attribute( 'srcset' );
		}
		return $tags->get_updated_html();
	}

	public static function save() {
		$id = absint( $_POST['campaign_id'] ?? 0 );
		check_admin_referer( 'contactpanda_archive_mailing_' . $id );
		$result = self::set_visibility( $id, sanitize_key( wp_unslash( $_POST['archive_visible'] ?? '' ) ) );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $result->get_error_data() ) );
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=contactpanda-campaigns' ) );
		exit;
	}

	public static function save_ajax() {
		$id = absint( $_POST['campaign_id'] ?? 0 );
		check_ajax_referer( 'contactpanda_archive_mailing_' . $id, '_wpnonce' );
		$result = self::set_visibility( $id, sanitize_key( wp_unslash( $_POST['archive_visible'] ?? '' ) ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $result->get_error_data() );
		}
		wp_send_json_success( array( 'visible' => $result, 'label' => $result ? __( 'On', 'contactpanda' ) : __( 'Off', 'contactpanda' ) ) );
	}

	private static function set_visibility( $id, $requested ) {
		if ( ! self::available() || ! current_user_can( ContactPanda_Capabilities::for_area( 'marketing' ) ) ) {
			return new WP_Error( 'archive_forbidden', __( 'You do not have permission.', 'contactpanda' ), 403 );
		}
		if ( ! in_array( $requested, array( '0', '1' ), true ) ) {
			return new WP_Error( 'archive_invalid', __( 'Invalid archive setting.', 'contactpanda' ), 400 );
		}

		ContactPanda_Newsletter_Schema::install();
		global $wpdb;
		$tables = ContactPanda_Newsletter_Schema::table_names();
		$campaign = $wpdb->get_row( $wpdb->prepare( 'SELECT sent_count, status, archive_visible, archive_public_html, archived_html, template_id FROM %i WHERE id = %d', $tables['campaigns'], $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current mailing from the owned table.
		if ( ! $campaign || ( '1' === $requested && ! self::eligible( $campaign ) ) ) {
			return new WP_Error( 'archive_unavailable', __( 'This mailing cannot be shown in the public archive.', 'contactpanda' ), 409 );
		}
		if ( (int) $requested !== (int) $campaign['archive_visible'] ) {
			$data = array( 'archive_visible' => (int) $requested );
			if ( '1' === $requested && empty( $campaign['archive_public_html'] ) ) {
				$template = ContactPanda_Basic_Newsletters::template( absint( $campaign['template_id'] ) );
				$html = $campaign['archived_html'] ?: ( $template ? ContactPanda_Basic_Newsletters::render_for_archive( $template ) : '' );
				$data['archive_public_html'] = self::sanitize_content( $html );
				if ( '' === trim( $data['archive_public_html'] ) ) {
					return new WP_Error( 'archive_no_content', __( 'This newsletter has no content for the public archive.', 'contactpanda' ), 409 );
				}
			}
			$result = $wpdb->update( $tables['campaigns'], $data, array( 'id' => $id, 'archive_visible' => (int) $campaign['archive_visible'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Write only the archive flag and public copy on this mailing.
			if ( false === $result ) {
				return new WP_Error( 'archive_save_failed', __( 'The archive setting could not be saved.', 'contactpanda' ), 500 );
			}
		}
		return '1' === $requested;
	}

	public static function issues( $limit ) {
		ContactPanda_Newsletter_Schema::install();
		global $wpdb;
		$tables = ContactPanda_Newsletter_Schema::table_names();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.subject, c.name, COALESCE((SELECT MIN(r.sent_at) FROM %i r WHERE r.campaign_id = c.id AND r.sent_at IS NOT NULL), CASE WHEN c.status IN ('sent','imported','completed') AND c.sent_count > 0 THEN COALESCE(c.started_at, c.completed_at) END) AS sent_at FROM %i c WHERE c.archive_visible = 1 AND (c.status IN ('queued','sending','cancelled') OR (c.sent_count > 0 AND c.status IN ('completed','sent','imported'))) AND c.archive_public_html IS NOT NULL ORDER BY sent_at DESC, c.id DESC LIMIT %d", $tables['recipients'], $tables['campaigns'], min( 100, max( 1, absint( $limit ) ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Public queries must observe the current archive flag.
	}

	public static function issue( $id ) {
		ContactPanda_Newsletter_Schema::install();
		global $wpdb;
		$table = ContactPanda_Newsletter_Schema::table_names()['campaigns'];
		return $wpdb->get_row( $wpdb->prepare( "SELECT name, subject, archive_public_html FROM %i WHERE id = %d AND archive_visible = 1 AND archive_public_html IS NOT NULL AND (status IN ('queued','sending','cancelled') OR (sent_count > 0 AND status IN ('completed','sent','imported')))", $table, absint( $id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recheck publication for every direct view.
	}
}
