<?php
// Usage: php screenshot.php <hero.jpg> <logo.png> <out.png>  -> 1200x900 theme screenshot
[$_, $heroF, $logoF, $out] = $argv;
$hero = imagecreatefromjpeg( $heroF );
$W    = 1200;
$H    = 900;
$dst  = imagecreatetruecolor( $W, $H );
$hw   = imagesx( $hero );
$hh   = imagesy( $hero );
$scale = max( $W / $hw, $H / $hh );
$sw    = (int) ( $W / $scale );
$sh    = (int) ( $H / $scale );
imagecopyresampled( $dst, $hero, 0, 0, (int) ( ( $hw - $sw ) / 2 ), (int) ( ( $hh - $sh ) / 2 ), $W, $H, $sw, $sh );
// Navy overlay.
imagealphablending( $dst, true );
imagefilledrectangle( $dst, 0, 0, $W, $H, imagecolorallocatealpha( $dst, 21, 22, 35, 50 ) );
$logo = imagecreatefrompng( $logoF );
$lw   = imagesx( $logo );
$lh   = imagesy( $logo );
$tw   = 560;
$th   = (int) ( $lh * $tw / $lw );
imagecopyresampled( $dst, $logo, (int) ( ( $W - $tw ) / 2 ), (int) ( ( $H - $th ) / 2 ), 0, 0, $tw, $th, $lw, $lh );
imagepng( $dst, $out, 9 );
echo 'ok ' . round( filesize( $out ) / 1024 ) . " KB\n";
