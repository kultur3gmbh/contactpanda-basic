<?php
// Exercise the shared image renderer without a media library.
define( 'ABSPATH', __DIR__ );
function absint( $value ) { return abs( (int) $value ); }
function esc_attr( $value ) { return htmlspecialchars( $value, ENT_QUOTES ); }
function esc_url( $value ) { return esc_attr( $value ); }
$source = dirname( __DIR__ ) . '/contactpanda/includes/class-contactpanda-newsletters.php';
require $source;
$render = new ReflectionMethod( ContactPanda_Basic_Newsletters::class, 'single_image_html' );
if ( PHP_VERSION_ID < 80100 ) $render->setAccessible( true );
foreach ( array( '1:1', '4:5', '4:3', '16:9', 'original' ) as $format ) {
	foreach ( array( true, false ) as $contain ) {
		$html = $render->invoke( null, array( 'image_ratio' => $format, 'url' => 'https://example.test/test.jpg' ), $contain );
		$expected = 'original' === $format ? 'height:auto' : 'aspect-ratio:' . str_replace( ':', '/', $format ) . ';object-fit:' . ( $contain ? 'contain' : 'cover' );
		if ( false === strpos( $html, $expected ) || preg_match( '/height="|height:\d+px/', $html ) ) {
			throw new RuntimeException( 'Invalid responsive image markup for ' . $format );
		}
	}
}
$code = file_get_contents( $source );
if ( false !== strpos( $code, '.contactpanda-email-caption{position:static!important' ) || false !== strpos( $code, '$fixed_height' ) ) {
	throw new RuntimeException( 'Gallery height or caption placement is overridden.' );
}
echo "Newsletter gallery checks passed.\n";
