<?php
// Usage: php resize.php <in.jpg> <out.jpg> <maxWidth> [quality]
[$_, $in, $out, $max] = $argv;
$q   = isset( $argv[4] ) ? (int) $argv[4] : 80;
$src = imagecreatefromjpeg( $in );
$w   = imagesx( $src );
$h   = imagesy( $src );
$nw  = min( (int) $max, $w );
$nh  = (int) round( $h * $nw / $w );
$dst = imagecreatetruecolor( $nw, $nh );
imagecopyresampled( $dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h );
imageinterlace( $dst, true );
imagejpeg( $dst, $out, $q );
echo "{$w}x{$h} -> {$nw}x{$nh}, " . round( filesize( $out ) / 1024 ) . " KB\n";
