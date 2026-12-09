<?php

defined( 'ABSPATH' ) || exit;

/** Explicit publication of a mailing as a public archive issue. */
final class ContactPanda_Newsletter_Archive {
	public static function available() {
		return (bool) apply_filters( 'contactpanda_newsletter_archive_available', false );
	}

	public static function eligible( array $campaign ) {
		return absint( $campaign['sent_count'] ) > 0 && in_array( $campaign['status'], array( 'completed', 'sent', 'imported' ), true );
	}

	public static function render_switch( array $campaign ) {
		$id = absint( $campaign['id'] );
		$visible = ! empty( $campaign['archive_visible'] );
		$eligible = self::eligible( $campaign );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="contactpanda_archive_mailing"><input type="hidden" name="campaign_id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'contactpanda_archive_mailing_' . $id );
		echo '<button class="panda-switch panda-switch-small" role="switch" type="submit" name="archive_visible" value="' . esc_attr( $visible ? '0' : '1' ) . '" aria-checked="' . esc_attr( $visible ? 'true' : 'false' ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: newsletter title. */ __( 'In archive: %s', 'contactpanda' ), $campaign['subject'] ?: $campaign['name'] ) ) . '"' . disabled( ! $eligible && ! $visible, true, false ) . '><span aria-hidden="true">' . esc_html( $visible ? __( 'On', 'contactpanda' ) : __( 'Off', 'contactpanda' ) ) . '</span></button></form>';
	}

	/** Retain the newsletter's responsive styles in the sandboxed preview. */
	public static function sanitize_content( $html ) {
		$allowed = wp_kses_allowed_html( 'post' );
		$allowed['style'] = array( 'media' => true, 'type' => true );
		$html = preg_replace( '@<script\b[^>]*>.*?</script\s*>@is', '', (string) $html );
		return wp_kses( $html, $allowed );
	}

	public static function save() {
		if ( ! self::available() || ! current_user_can( ContactPanda_Capabilities::for_area( 'marketing' ) ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'contactpanda' ), '', array( 'response' => 403 ) );
		}
		$id = absint( $_POST['campaign_id'] ?? 0 );
		check_admin_referer( 'contactpanda_archive_mailing_' . $id );
		$requested = sanitize_key( wp_unslash( $_POST['archive_visible'] ?? '' ) );
		if ( ! in_array( $requested, array( '0', '1' ), true ) ) {
			wp_die( esc_html__( 'Invalid archive setting.', 'contactpanda' ), '', array( 'response' => 400 ) );
		}

		ContactPanda_Newsletter_Schema::install();
		global $wpdb;
		$tables = ContactPanda_Newsletter_Schema::table_names();
		$campaign = $wpdb->get_row( $wpdb->prepare( 'SELECT c.sent_count, c.status, c.archive_visible, c.archive_public_html, c.archived_html, t.content_html FROM %i c LEFT JOIN %i t ON t.id = c.template_id WHERE c.id = %d', $tables['campaigns'], $tables['templates'], $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current mailing and source HTML from owned tables.
		if ( ! $campaign || ( '1' === $requested && ! self::eligible( $campaign ) ) ) {
			wp_die( esc_html__( 'Only sent newsletters can be shown in the public archive.', 'contactpanda' ), '', array( 'response' => 409 ) );
		}
		if ( (int) $requested !== (int) $campaign['archive_visible'] ) {
			$html = $campaign['archive_public_html'] ?? '';
			if ( '1' === $requested && '' === $html ) {
				$html = self::sanitize_content( $campaign['archived_html'] ?: ( $campaign['content_html'] ?? '' ) );
			}
			if ( '1' === $requested && '' === trim( $html ) ) {
				wp_die( esc_html__( 'This newsletter has no content for the public archive.', 'contactpanda' ), '', array( 'response' => 409 ) );
			}
			$result = $wpdb->update( $tables['campaigns'], array( 'archive_visible' => (int) $requested, 'archive_public_html' => $html ), array( 'id' => $id, 'archive_visible' => (int) $campaign['archive_visible'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Write only the archive flag and public copy on this mailing.
			if ( false === $result ) {
				wp_die( esc_html__( 'The archive setting could not be saved.', 'contactpanda' ), '', array( 'response' => 500 ) );
			}
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=contactpanda-campaigns' ) );
		exit;
	}

	public static function issues( $limit ) {
		ContactPanda_Newsletter_Schema::install();
		global $wpdb;
		$tables = ContactPanda_Newsletter_Schema::table_names();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.subject, c.name, COALESCE((SELECT MIN(r.sent_at) FROM %i r WHERE r.campaign_id = c.id AND r.sent_at IS NOT NULL), c.completed_at, c.started_at) AS sent_at FROM %i c WHERE c.archive_visible = 1 AND c.sent_count > 0 AND c.status IN ('completed','sent','imported') AND c.archive_public_html IS NOT NULL ORDER BY sent_at DESC, c.id DESC LIMIT %d", $tables['recipients'], $tables['campaigns'], min( 100, max( 1, absint( $limit ) ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Public queries must observe the current archive flag.
	}

	public static function issue( $id ) {
		ContactPanda_Newsletter_Schema::install();
		global $wpdb;
		$table = ContactPanda_Newsletter_Schema::table_names()['campaigns'];
		return $wpdb->get_row( $wpdb->prepare( "SELECT name, subject, archive_public_html FROM %i WHERE id = %d AND archive_visible = 1 AND archive_public_html IS NOT NULL AND sent_count > 0 AND status IN ('completed','sent','imported')", $table, absint( $id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recheck publication for every direct view.
	}
}
