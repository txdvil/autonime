<?php
/*
Plugin Name: Automatic Import Anime
Plugin URI: https://github.com/txdvil/autonime
Description: Automatic Import Anime dari AniList, dengan Auto Import terjadwal (hasil masuk sebagai Draft).
Version: 2.4.1
Requires PHP: 7.4
Update URI: https://github.com/txdvil/autonime
Author: Pexa Framework Team
Author URI: https://pexadesign.com/
Text Domain: ani

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 2 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

if ( !function_exists( 'add_action' ) ) {
	echo 'Hi there!  I\'m just a plugin, not much I can do when called directly.';
	exit;
}

define( 'PXA_VERSION', '2.4.1' );
define( 'PXA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PXA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PXA_PLUGIN', plugin_basename( __FILE__ ) );


if (file_exists( dirname(__FILE__) . '/vendor/autoload.php')){	
	require_once dirname(__FILE__) . '/vendor/autoload.php';
}

if(PXA\Bootstrap::class){	

	PXA\Bootstrap::execute();
	register_deactivation_hook( __FILE__, array( 'PXA\\Application\\AutoImport', 'deactivate' ) );
	require_once 'autolink.php';
}

