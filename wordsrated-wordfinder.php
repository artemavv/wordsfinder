<?php
/*
Plugin Name: WordsRated WordsFinder
Description: Finds words in Scrabble dictionary. Also can generate pages with pre-filled results
Author: Artem Avvakumov
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Version: 0.6.6
*/

/*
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
    Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
*/

require_once 'includes.php';


define( 'SCS_VERSION', '0.6.6' );
define( 'SCS_TEXT_DOMAIN', 'wordsrated-wordfinder' );

$plugin_root = __FILE__;

register_activation_hook( $plugin_root, array('Scs_Plugin', 'install' ) );

/**** Initialise Plugin ****/

$scs_plugin = new Scs_Plugin( $plugin_root );
