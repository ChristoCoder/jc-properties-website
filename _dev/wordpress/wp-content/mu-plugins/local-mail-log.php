<?php
/**
 * Local dev only: don't try to send real email; save each message to wp-content/mail-log/ instead.
 */
add_filter(
	'pre_wp_mail',
	function ( $null, $atts ) {
		$dir = WP_CONTENT_DIR . '/mail-log';
		wp_mkdir_p( $dir );
		$to   = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : $atts['to'];
		$head = is_array( $atts['headers'] ) ? implode( "\n", $atts['headers'] ) : (string) $atts['headers'];
		$file = $dir . '/' . gmdate( 'Ymd-His' ) . '-' . substr( md5( $to . $atts['subject'] . microtime() ), 0, 6 ) . '.html';
		file_put_contents( $file, "<!-- To: {$to}\nSubject: {$atts['subject']}\n{$head} -->\n" . $atts['message'] );
		return true;
	},
	10,
	2
);
