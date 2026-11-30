<?php
// Usage: php build-import.php <listings-raw.json> <out legacy-listings.json>
[$_, $in, $out] = $argv;
$raw = json_decode( preg_replace( '/^\xEF\xBB\xBF/', '', file_get_contents( $in ) ), true );
$by  = array();
foreach ( $raw as $r ) {
	$by[ $r['slug'] ] = $r;
}

function clean_html( $h ) {
	$h = str_replace( array( "\u{200D}", "\u{200B}" ), '', $h );
	$h = str_replace( 'მშვიდ', 'peaceful', $h );
	// Drop "Google pin" lines and bare map / photo links (the new site has a map).
	$h = preg_replace( '#<p>(?:<strong>)?\s*Google pin:?\s*(?:</strong>)?\s*(?:<br>)*\s*(?:</strong>)?</p>#i', '', $h );
	$h = preg_replace( '#(?:<br>)*\s*Google pin:\s*(</strong>)?</p>#i', '$1</p>', $h );
	$h = preg_replace( '#<p>(?:<strong>)?\s*https?://(?:www\.google\.com/maps|maps\.app\.goo\.gl)[^<]*(?:</strong>)?</p>#i', '', $h );
	// Hashtag-only paragraphs.
	$h = preg_replace( '~<p>\s*(?:#\w+\s*)+</p>~u', '', $h );
	$h = preg_replace( '#<p>\s*</p>#', '', $h );
	$h = preg_replace( '#(<br>\s*){3,}#', '<br><br>', $h );
	return trim( $h );
}

function imgs( $r, $filter = null, $first = null ) {
	$out  = array();
	$lead = array();
	foreach ( $r['images'] as $img ) {
		if ( $filter && ! preg_match( $filter, $img['url'] ) ) {
			continue;
		}
		$row = array( 'url' => $img['url'], 'file' => $img['file'] );
		if ( $first && preg_match( $first, $img['url'] ) ) {
			$lead[] = $row;
		} else {
			$out[] = $row;
		}
	}
	return array_merge( $lead, $out );
}

$RENTED = array( array( 'note' => 'Imported as "Rented" from the old website. Set the real end date (or delete this block) when the home becomes available.', 'name' => 'Current tenant' ) );

$list = array();

// 1. Pumpkinwood – available long-term rental.
$r       = $by['for-rent-charming-fully-furnished-3-bedroom-copy'];
$content = clean_html( $r['description'] );
$content = preg_replace( '#<p>\(AVAILABLE[^)]*\)\s*(<br>)*#i', '<p>', $content );
$list[]  = array(
	'key'       => 'pumkinwood-21',
	'slug'      => 'furnished-3-bedroom-house-jw-area',
	'title'     => 'Fully Furnished 3-Bedroom House in the J&W Area',
	'order'     => 3,
	'content'   => $content,
	'types'     => array( 'House' ),
	'areas'     => array( 'J&W Area' ),
	'amenities' => $r['features'],
	'meta'      => array( 'purpose' => 'rent', 'price' => '1600', 'period' => 'month', 'currency' => 'BZ$', 'beds' => '3', 'baths' => '1', 'sqft' => '1000', 'min_stay' => '30', 'address' => '#21 Pumkinwood Avenue, J&W Area, Belmopan', 'lat' => '17.2547', 'lng' => '-88.7618', 'pin_approx' => '1', 'badge' => 'Fully furnished', 'price_note' => 'Utilities separate · deposit required' ),
	'details'   => array( array( 'label' => 'Furnished', 'value' => 'Yes' ), array( 'label' => 'Utilities', 'value' => 'Separate' ), array( 'label' => 'Deposit', 'value' => 'Required' ), array( 'label' => 'Parking', 'value' => 'Fenced parking area' ) ),
	'images'    => imgs( $r ),
);

// 2–4. Casa Franco, split into its three bookable units.
$r        = $by['casa-franco-airbnb'];
$cf_intro = '<p><strong>🌿 Tranquil getaway in Las Flores, Belmopan 🌿</strong></p><p>Part of <strong>Casa Franco</strong>: three fully furnished units on one beautifully landscaped lot with a stone-front exterior, in the quiet, safe community of Las Flores, just minutes from the heart of Belmopan. Rich wooden vaulted ceilings, air-conditioned rooms and thoughtfully curated décor with a touch of Belizean charm.</p><p>📍 A short drive to downtown Belmopan, with easy access to jungles, caves and cultural sites.</p>';
$cf_main  = clean_html( $r['description'] );
$cf_base  = array(
	'types'     => array( 'Vacation Rental' ),
	'areas'     => array( 'Las Flores' ),
	'amenities' => $r['features'],
	'details'   => array( array( 'label' => 'Furnished', 'value' => 'Yes, fully' ), array( 'label' => 'Stay type', 'value' => 'Short-term (nightly)' ) ),
);
$list[]   = array_merge( $cf_base, array(
	'key'     => 'casa-franco-main',
	'slug'    => 'casa-franco-main-house',
	'title'   => 'Casa Franco – Main House',
	'order'   => 0,
	'content' => $cf_main,
	'meta'    => array( 'purpose' => 'rent', 'price' => '250', 'period' => 'night', 'currency' => 'US$', 'beds' => '3', 'guests' => '10', 'min_stay' => '1', 'address' => 'Casa Franco, Las Flores, Belmopan', 'lat' => '17.23010', 'lng' => '-88.77350', 'featured' => '1', 'badge' => 'Sleeps 8–10' ),
	'images'  => imgs( $r, '#_B%20#', '#Front#' ),
) );
$list[]   = array_merge( $cf_base, array(
	'key'     => 'casa-franco-medium',
	'slug'    => 'casa-franco-medium-casita',
	'title'   => 'Casa Franco – Medium Casita',
	'order'   => 1,
	'content' => $cf_intro . '<p>🌿 <strong>Medium Casita</strong><br>Comfortably sleeps up to 4 guests. Ideal for small families or friends, with its own kitchen, dining area and living room, plus parking.</p>',
	'meta'    => array( 'purpose' => 'rent', 'price' => '150', 'period' => 'night', 'currency' => 'US$', 'beds' => '1', 'guests' => '4', 'min_stay' => '1', 'address' => 'Casa Franco, Las Flores, Belmopan', 'lat' => '17.22992', 'lng' => '-88.77322' ),
	'images'  => imgs( $r, '#_C%20#', '#Exterior#' ),
) );
$list[]   = array_merge( $cf_base, array(
	'key'     => 'casa-franco-small',
	'slug'    => 'casa-franco-small-casita',
	'title'   => 'Casa Franco – Small Casita',
	'order'   => 2,
	'content' => $cf_intro . '<p>🌺 <strong>Small Casita</strong><br>Perfect for 2 guests. Cozy and private, with a kitchenette and its own bathroom. Great for couples.</p>',
	'meta'    => array( 'purpose' => 'rent', 'price' => '100', 'period' => 'night', 'currency' => 'US$', 'beds' => '1', 'baths' => '1', 'guests' => '2', 'min_stay' => '1', 'address' => 'Casa Franco, Las Flores, Belmopan', 'lat' => '17.22985', 'lng' => '-88.77362', 'badge' => 'Great for couples' ),
	'images'  => imgs( $r, '#_A%20#', '#A%20Exterior%202#' ),
) );

// 5. 19 Mariposa – rented.
$r      = $by['fully-furnished-4-bedroom-3-bath-house-in-las-flores-belmopan'];
$c      = clean_html( $r['description'] );
$c      = preg_replace( '#More photos available here\s*https://photos\.app\.goo\.gl/\S+?(?=<|\s)#', '', $c );
$list[] = array(
	'key'       => 'mariposa-19',
	'slug'      => 'furnished-4-bedroom-house-mariposa-avenue',
	'title'     => 'Fully Furnished 4-Bedroom House with Decks & Gazebo',
	'order'     => 4,
	'content'   => $c,
	'types'     => array( 'House' ),
	'areas'     => array( 'Las Flores' ),
	'amenities' => $r['features'],
	'meta'      => array( 'purpose' => 'rent', 'price' => '5000', 'period' => 'month', 'currency' => 'BZ$', 'beds' => '4', 'baths' => '3', 'sqft' => '3000', 'min_stay' => '7', 'address' => '19 Mariposa Avenue, Las Flores, Belmopan', 'lat' => '17.2318', 'lng' => '-88.7712', 'pin_approx' => '1' ),
	'details'   => array( array( 'label' => 'Furnished', 'value' => 'Yes, fully' ), array( 'label' => 'Rental terms', 'value' => 'Vacation, weekly, monthly or yearly' ) ),
	'images'    => imgs( $r ),
	'blocks'    => $RENTED,
);

// 6. Hibiscus – rented (exact pin from the old listing).
$r      = $by['luxurious-7-bedroom-4-bathroom-house-in-belmopan'];
$list[] = array(
	'key'       => 'hibiscus-2361',
	'slug'      => '7-bedroom-house-us-embassy-area',
	'title'     => '2-Storey 7-Bedroom House near the US Embassy',
	'order'     => 5,
	'content'   => clean_html( $r['description'] ),
	'types'     => array( 'House' ),
	'areas'     => array( 'US Embassy Area' ),
	'amenities' => array( 'Air Conditioning', 'Garage', 'Garden' ),
	'meta'      => array( 'purpose' => 'rent', 'period' => 'month', 'currency' => 'BZ$', 'beds' => '7', 'baths' => '4', 'sqft' => '2700', 'min_stay' => '30', 'address' => '2361 Hibiscus Street, US Embassy Area, Belmopan', 'lat' => '17.2589515', 'lng' => '-88.7728295' ),
	'details'   => array( array( 'label' => 'Garage', 'value' => '2 cars' ), array( 'label' => 'Lot', 'value' => '18,000 sq ft with fruit trees' ) ),
	'images'    => imgs( $r ),
	'blocks'    => $RENTED,
);

// 7. Agricultura ground floor – rented.
$r      = $by['4-bedrooms-2-baths-brand-new-house-ground-floor-only'];
$list[] = array(
	'key'       => 'agricultura-ground',
	'slug'      => 'new-4-bedroom-house-agricultura-street',
	'title'     => 'Brand New 4-Bedroom House (Ground Floor)',
	'order'     => 6,
	'content'   => '<p>Ground floor only: 4 bedrooms and 2 bathrooms in a brand new, fully fenced house with 2,000 sq ft of living space in Las Flores.</p><p><strong>Price:</strong> BZ$1,600/month plus utilities. Can be fully air-conditioned for BZ$2,000/month.</p>',
	'types'     => array( 'House' ),
	'areas'     => array( 'Las Flores' ),
	'amenities' => $r['features'],
	'meta'      => array( 'purpose' => 'rent', 'price' => '1600', 'period' => 'month', 'currency' => 'BZ$', 'beds' => '4', 'baths' => '2', 'sqft' => '2000', 'min_stay' => '30', 'address' => 'Agricultura Street, Las Flores, Belmopan', 'lat' => '17.2326', 'lng' => '-88.7690', 'pin_approx' => '1', 'price_note' => 'Plus utilities · BZ$2,000 fully air-conditioned' ),
	'images'    => imgs( $r ),
	'blocks'    => $RENTED,
);

// 8–9. Golden Paradise apartments – rented.
$r      = $by['exclusive-and-modern-2-bedroom-unfurnished-apartments-with-air-conditioning-apt-4'];
$list[] = array(
	'key'       => 'golden-paradise-6',
	'slug'      => 'golden-paradise-apartment-6',
	'title'     => 'Golden Paradise Apartments – Apt #6 (Top Floor)',
	'order'     => 7,
	'content'   => clean_html( $r['description'] ),
	'types'     => array( 'Apartment' ),
	'areas'     => array( 'Las Flores' ),
	'amenities' => array_merge( $r['features'], array( 'Washer & Dryer', 'Parking' ) ),
	'meta'      => array( 'purpose' => 'rent', 'price' => '1700', 'period' => 'month', 'currency' => 'BZ$', 'beds' => '2', 'baths' => '1', 'sqft' => '1000', 'min_stay' => '30', 'address' => 'Apt #6, #19 Agricultura Street, Las Flores, Belmopan', 'lat' => '17.2331', 'lng' => '-88.7683', 'pin_approx' => '1', 'price_note' => 'Utilities separate' ),
	'details'   => array( array( 'label' => 'Move-in', 'value' => '1st month + BZ$2,500 deposit' ), array( 'label' => 'Utilities', 'value' => 'Separate' ) ),
	'images'    => imgs( $r ),
	'blocks'    => $RENTED,
);
$r      = $by['exclusive-and-modern-2-bedroom-unfurnished-apartments-with-air-conditioning'];
$list[] = array(
	'key'       => 'golden-paradise-5',
	'slug'      => 'golden-paradise-apartment-5',
	'title'     => 'Golden Paradise Apartments – Apt #5',
	'order'     => 8,
	'content'   => clean_html( $r['description'] ),
	'types'     => array( 'Apartment' ),
	'areas'     => array( 'Las Flores' ),
	'amenities' => $r['features'],
	'meta'      => array( 'purpose' => 'rent', 'price' => '1300', 'period' => 'month', 'currency' => 'BZ$', 'beds' => '2', 'baths' => '1', 'sqft' => '1000', 'min_stay' => '30', 'address' => 'Apt #5, #19 Agricultura Street, Las Flores, Belmopan', 'lat' => '17.23325', 'lng' => '-88.76815', 'pin_approx' => '1', 'price_note' => 'Utilities separate · long-term only' ),
	'details'   => array( array( 'label' => 'Move-in', 'value' => 'First + last month + BZ$1,500 deposit' ), array( 'label' => 'Furnished', 'value' => 'Semi-furnished' ) ),
	'images'    => imgs( $r ),
	'blocks'    => $RENTED,
);

// 10. Blue Hole St apartment – rented.
$r      = $by['2-bedroom-apartment-apt-4'];
$list[] = array(
	'key'       => 'blue-hole-apt-4',
	'slug'      => '2-bedroom-apartment-hill-view',
	'title'     => '2-Bedroom Apartment (Apt #4), Hill View',
	'order'     => 9,
	'content'   => '',
	'types'     => array( 'Apartment' ),
	'areas'     => array( 'Hill View' ),
	'amenities' => $r['features'],
	'meta'      => array( 'purpose' => 'rent', 'period' => 'month', 'currency' => 'BZ$', 'beds' => '2', 'baths' => '1', 'min_stay' => '30', 'address' => '#4 Blue Hole Street, Hill View Area, Belmopan', 'lat' => '17.2478', 'lng' => '-88.7585', 'pin_approx' => '1' ),
	'images'    => imgs( $r ),
	'blocks'    => $RENTED,
);

// 11–12. For sale – imported hidden (the site now focuses on rentals; one click shows them).
$r      = $by['2-bedroom-1-bath-house-on-montalvo-street-las-flores-city-of-belmopan'];
$list[] = array(
	'key'       => 'montalvo-sale',
	'slug'      => '2-bedroom-house-montalvo-street-for-sale',
	'title'     => '2-Bedroom House on Montalvo Street (For Sale)',
	'order'     => 20,
	'content'   => clean_html( $r['description'] ),
	'types'     => array( 'House' ),
	'areas'     => array( 'Las Flores' ),
	'amenities' => $r['features'],
	'meta'      => array( 'purpose' => 'sale', 'price' => '245000', 'period' => 'sale', 'currency' => 'BZ$', 'beds' => '2', 'baths' => '1', 'sqft' => '800', 'address' => 'Montalvo Street, Las Flores, Belmopan', 'lat' => '17.2310', 'lng' => '-88.7700', 'pin_approx' => '1', 'hidden' => '1', 'price_note' => 'US$122,500' ),
	'images'    => imgs( $r ),
);
$r      = $by['2010-zinger-zt-260-bh-trailer-home'];
$list[] = array(
	'key'       => 'zinger-trailer-sale',
	'slug'      => '2010-zinger-trailer-home-for-sale',
	'title'     => '2010 Zinger ZT-260-BH Trailer Home (For Sale)',
	'order'     => 21,
	'content'   => clean_html( $r['description'] ),
	'types'     => array( 'Trailer Home' ),
	'areas'     => array( 'Hill View' ),
	'amenities' => $r['features'],
	'meta'      => array( 'purpose' => 'sale', 'price' => '34000', 'period' => 'sale', 'currency' => 'BZ$', 'beds' => '2', 'baths' => '1', 'guests' => '8', 'address' => '#4 Blue Hole Street, Belmopan', 'lat' => '17.24765', 'lng' => '-88.75835', 'pin_approx' => '1', 'hidden' => '1' ),
	'images'    => imgs( $r ),
);

foreach ( $list as $i => $l ) {
	printf( "%-28s imgs=%2d %s\n", $l['key'], count( $l['images'] ), $l['images'] ? '' : '<-- NO IMAGES' );
}
file_put_contents( $out, json_encode( $list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
echo 'Wrote ' . count( $list ) . " listings\n";
