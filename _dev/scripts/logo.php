<?php
// Usage: php logo.php <logo.png> <out-mark.png>
[$_, $in, $out] = $argv;
$im = imagecreatefrompng( $in );
$w = imagesx( $im ); $h = imagesy( $im );
echo "size {$w}x{$h}\n";
$c = imagecolorat( $im, 0, 0 );
echo 'corner alpha: ' . ( ( $c >> 24 ) & 0x7F ) . "\n";
// Sample a few points to find the brand orange and roof grey.
foreach ( array( array( 110, 150 ), array( 150, 200 ), array( 320, 120 ), array( 230, 40 ), array( 200, 330 ) ) as $pt ) {
	$c = imagecolorat( $im, $pt[0], $pt[1] );
	printf( "(%d,%d) #%02X%02X%02X a=%d\n", $pt[0], $pt[1], ( $c >> 16 ) & 255, ( $c >> 8 ) & 255, $c & 255, ( $c >> 24 ) & 127 );
}
// Find the last row of the mark (before the text): first fully-transparent row after y=200.
$cut = $h;
for ( $y = 200; $y < $h; $y++ ) {
	$empty = true;
	for ( $x = 0; $x < $w; $x += 2 ) {
		$a = ( imagecolorat( $im, $x, $y ) >> 24 ) & 0x7F;
		if ( $a < 120 ) { $empty = false; break; }
	}
	if ( $empty ) { $cut = $y; break; }
}
echo "cut at $cut\n";
// Trim horizontally.
$minx = $w; $maxx = 0;
for ( $y = 0; $y < $cut; $y++ ) for ( $x = 0; $x < $w; $x++ ) {
	if ( ( ( imagecolorat( $im, $x, $y ) >> 24 ) & 0x7F ) < 120 ) { $minx = min( $minx, $x ); $maxx = max( $maxx, $x ); }
}
$cw = $maxx - $minx + 1;
$dst = imagecreatetruecolor( $cw, $cut );
imagealphablending( $dst, false ); imagesavealpha( $dst, true );
imagefill( $dst, 0, 0, imagecolorallocatealpha( $dst, 0, 0, 0, 127 ) );
imagecopy( $dst, $im, 0, 0, $minx, 0, $cw, $cut );
imagepng( $dst, $out );
echo "mark {$cw}x{$cut}\n";
