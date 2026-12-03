<?php
/**
 * The photographs in seed/images: what each one shows, and who made it.
 *
 * The seed puts them in the media library and sets them as featured images:
 * a route takes the picture of the city its train arrives in
 * (city-<station>.jpg), and seed.php names the picture of each post and page.
 * A file that is listed here but missing from the folder is skipped.
 *
 * `alt` is read aloud in place of the picture. Author, license and source are
 * printed as the credits on the "How it's built" page, and the first two are
 * saved as the picture's caption. Every license here allows reuse and
 * changes; the CC BY ones ask for the credit.
 *
 * @package Morrow
 */

return array(
	'city-new-york.jpg'     => array(
		'title'   => 'Lower Manhattan at night',
		'alt'     => 'Lower Manhattan at night, its lights reflected in the Hudson River.',
		'author'  => 'Michael Vadon',
		'license' => 'CC BY 2.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Hudson_River_Night_Landscape_(14852762066).jpg',
	),
	'city-atlanta.jpg'      => array(
		'title'   => 'Atlanta at night',
		'alt'     => 'The Atlanta skyline at night, seen from Buckhead.',
		'author'  => 'Chuck Koehler',
		'license' => 'CC BY 2.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Atlanta_Skyline_from_Buckhead.jpg',
	),
	'city-boston.jpg'       => array(
		'title'   => 'Boston across the Charles River',
		'alt'     => 'Boston at dusk across the Charles River, with boats moored in the foreground.',
		'author'  => 'Bill Damon',
		'license' => 'CC BY 2.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Boston_skyline_from_Museum_of_Science_garage_roof_-_HDR.jpg',
	),
	'city-richmond.jpg'     => array(
		'title'   => 'Richmond at dusk',
		'alt'     => 'The Richmond skyline at dusk, seen across the water from Shockoe Bottom.',
		'author'  => 'Packer1028',
		'license' => 'CC0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Richmond,_Virginia_skyline_from_Shockoe_Bottom.jpg',
	),
	'city-cleveland.jpg'    => array(
		'title'   => 'Cleveland from the Flats',
		'alt'     => 'Downtown Cleveland at night from the Flats, beside a lit arched bridge over the river.',
		'author'  => 'Erik Drost',
		'license' => 'CC BY 2.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Cleveland_skyline_from_the_Flats.jpg',
	),
	'city-raleigh.jpg'      => array(
		'title'   => 'Raleigh beyond the tracks',
		'alt'     => 'The Raleigh skyline in daylight, with railroad tracks in the foreground.',
		'author'  => 'Catherine from Brooklyn, NY',
		'license' => 'CC BY 2.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Raleigh,_NC_skyline.jpg',
	),
	'city-detroit.jpg'      => array(
		'title'   => 'Detroit across the river',
		'alt'     => 'The Detroit skyline across the Detroit River, under streaked clouds.',
		'author'  => 'Michael Tighe',
		'license' => 'CC0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Detroit_Skyline_(123143197).jpeg',
	),
	'city-miami.jpg'        => array(
		'title'   => 'Miami at sunrise',
		'alt'     => 'The towers of downtown Miami in early morning light.',
		'author'  => 'Euthman',
		'license' => 'CC BY 4.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Miami_Skyline_at_Sunrise_9_Apr_2025_from_arriving_cruise_ship.jpg',
	),
	'city-philadelphia.jpg' => array(
		'title'   => 'Philadelphia and the Schuylkill at night',
		'alt'     => 'Center City Philadelphia at night, its lights reflected in the Schuylkill River.',
		'author'  => 'Andrew Parlette',
		'license' => 'CC BY 2.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Philadelphia_Skyline_(52747785363).jpg',
	),
	'city-indianapolis.jpg' => array(
		'title'   => 'Indianapolis at night',
		'alt'     => 'The downtown Indianapolis skyline at night.',
		'author'  => 'Chris Bowman',
		'license' => 'CC BY 2.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Downtown_Indianapolis_Skyline_at_Night.jpg',
	),
	'post-breakfast.webp'   => array(
		'title'   => 'Breakfast tray',
		'alt'     => 'A tray with coffee, a croissant, fruit and a glass of water.',
		'author'  => 'rawpixel',
		'license' => 'CC0',
		'source'  => 'https://www.rawpixel.com/image/6061523/free-public-domain-cc0-photo',
	),
	'post-timing.jpg'       => array(
		'title'   => 'Station clock',
		'alt'     => 'A brass clock with four faces in a station hall.',
		'author'  => 'Candace McDaniel',
		'license' => 'CC0',
		'source'  => 'https://stocksnap.io/photo/station-clock-RQMGVOTG2G',
	),
	'post-pack.jpg'         => array(
		'title'   => 'Duffel bag beside a chair',
		'alt'     => 'A leather duffel bag on a wooden floor beside a chair.',
		'author'  => 'Erol Ahmed',
		'license' => 'CC0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Duffel_bag_on_the_floor_next_to_a_chair_(9XiN0r2NWSM).jpg',
	),
	'cabin-coach.jpg'       => array(
		'title'   => 'Trees passing a train window',
		'alt'     => 'Trees blurring past the window of a train car, seen from a seat.',
		'author'  => 'Usamah Khan',
		'license' => 'CC0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Flickering_trees_outside_a_train_window_(Unsplash).jpg',
	),
	'night-tracks.jpg'      => array(
		'title'   => 'Rails at midnight after rain',
		'alt'     => 'Wet railroad tracks at night, leading toward a light in the distance.',
		'author'  => 'Donnie Nunley',
		'license' => 'CC BY 3.0',
		'source'  => 'https://commons.wikimedia.org/wiki/File:Midnight_After_Rain_(41173642).jpeg',
	),
);
