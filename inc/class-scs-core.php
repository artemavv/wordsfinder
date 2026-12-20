<?php

if ( ! defined( 'ABSPATH' ) ) {
  exit; // no direct access
}



class Scs_Core {

  protected const TABLE_WORDS = 'scrabble_words';
  protected const TABLE_CACHE = 'scrabble_cache';
  
  protected const SORT_AZ = 'A_Z';
  protected const SORT_ZA = 'Z_A';
  protected const SORT_POINTS = 'P';
  protected const SORT_FREQUENCY = 'F';
  
  // Search modes
  protected const M_SCRABBLE = 'scrabble';
  protected const M_WORDLE = 'wordle';
  protected const M_BOTH = 'both';
  
  public const WILDCARD = '?';

  // this is to prevent extremely large search results that may
  // be produced by incorrect search mode
  public const MAX_SEARCH_RESULTS = 20000;
  
  public const MAX_SHOWN_WORDS = 30;
  
  // max number of symbols in the "Letters" input
  public const MAX_LETTERS = 15;
  
  public const MAX_WILDCARDS = 2;
  
  // actions for Generate Pages
  protected const ACTION_GENERATE = 'Generate pages';
  protected const ACTION_DELETE = 'Delete matching pages';
  protected const ACTION_PREVIEW = 'Preview pages';
  protected const ACTION_SAVE_OPTIONS  = 'Save options';
  protected const ACTION_CALCULATE = 'Run calculations';
  
  // actions for Internal Linking
  protected const ACTION_SAVE_LINKING  = 'Save tiers';
  protected const ACTION_UPDATE_PAGES  = 'Update pages';
  
  protected static $alphabet = array(
    'a',
    'b',
    'c',
    'd',
    'e',
    'f',
    'g',
    'h',
    'i',
    'j',
    'k',
    'l',
    'm',
    'n',
    'o',
    'p',
    'q',
    'r',
    's',
    't',
    'u',
    'v',
    'w',
    'x',
    'y',
    'z',
  );

	const DATE_FORMAT = 'Y-m-d H:i:s';

	public static $prefix = 'scs_';
	
	public static $option_names = [
		'author_id_for_generated_pages',
    'parent_for_generated_pages',
    'page_with_search_form',
    'default_template', // text for the generated pages
    // 'page_wp_template', // wordpress template to apply for the generated pages
    'page_gp_sidebar',   // GeneratePress sidebar options to apply for the generated pages
    'tier_1_urls',
    'tier_2_urls',
    'tier_3_urls',
    'tier_1_rate',
    'tier_2_rate',
    'tier_3_rate',
    'links_in_block',
    'linking_block_title'
  ];

	public static $default_option_values = [
    'page_with_search_form'         => '1',
		'author_id_for_generated_pages' => '1',
    'parent_for_generated_pages'    => '1',
    'page_gp_sidebar'               => '0',
    'default_template'              => 'On this page, we will show you all of the 5-letter words in the dictionary that contain “ae” in that order. The WordsRated WordFinder helps you to find words to use in games like Wordle, Words With Friends, Scrabble, or other games. 

In the English language that are {{number_of_words}} 5-letter words that contain ae. 

The longest of these words is {{longest_word}} and one of the shortest words containing ae is {{shortest_word}}. ',
    'tier_1_urls'                   => '',
    'tier_2_urls'                   => '',
    'tier_3_urls'                   => '',
    'tier_1_rate'                   => '100',
    'tier_2_rate'                   => '30',
    'tier_3_rate'                   => '6',
    'links_in_block'                => '20',
    'linking_block_title'           => 'Our links'
	];

	public static $option_values = array();

	public static function init() {
		self::load_options();
	}

	public static function load_options() {
		$stored_options = get_option( 'scs_options', array() );
		foreach ( self::$option_names as $option_name ) {
			if ( isset( $stored_options[$option_name] ) ) {
				self::$option_values[$option_name] = $stored_options[$option_name];
			}
			else {
				self::$option_values[$option_name] = self::$default_option_values[$option_name];
			}
		}
	}

	public static function get_user_id() {
		$current_user = wp_get_current_user();
		return $current_user->ID;
	}

	protected function display_messages( $error_messages, $messages ) {
		$out = '';
		if ( count( $error_messages ) ) {
			foreach ( $error_messages as $message ) {
				$out .= '<div class="notice-error settings-error notice is-dismissible"><p>'
				. '<strong>'
				. $message
				. '</strong></p>'
				. '<button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>'
				. '</div>';
			}
		}
		if ( count( $messages ) ) {
			foreach ( $messages as $message ) {
				$out .= '<div class="notice-info notice is-dismissible"><p>'
				. '<strong>'
				. $message
				. '</strong></p>'
				. '<button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>'
				. '</div>';
			}
		}

		return $out;
	}
  
  
  
  
  /**
   * Generates tier amounts given total amoint of links, and tier ratios
   * 
   * @param integer $total
   * @param integer $rate_1_to_2
   * @param integer $rate_2_to_3
   * @return array
   */
  public static function calculate_tier_amounts( $total, $rate_1_to_2, $rate_2_to_3 ) {
    
    if ( $rate_1_to_2 < 0 ) { $rate_1_to_2 = 0; }
    if ( $rate_2_to_3 < 0 ) { $rate_2_to_3 = 0; }
    
    /**
     * We need to calculate a1, a2, a3: number of links of each tier.
     *
     * Given:
     * 
     * $total = $a1 + $a2 + $a3;
     * $a1 = $rate_1_to_2 * $a2;
     * $a2 = $rate_2_to_3 * $a3;
     * 
     * from that: 
     * 
     * $total = ($rate_1_to_2 * $a2) + ( $rate_2_to_3 * $a3 ) + $a3;
     * $total = ($rate_1_to_2 * $rate_2_to_3 * $a3) + ( $rate_2_to_3 * $a3 ) + $a3;
     * $total = (($rate_1_to_2 * $rate_2_to_3) + $rate_2_to_3 + 1 ) * $a3;
     * 
     * from that: 
     * 
     * $a3 = $total / (($rate_1_to_2 * $rate_2_to_3) + $rate_2_to_3 + 1 );
     */
        

    $a3 = $total / (($rate_1_to_2 * $rate_2_to_3) + $rate_2_to_3 + 1 );
    
    $a2 = ceil($rate_2_to_3 * $a3);
    
    $a1 = ceil($rate_1_to_2 * $a2);
    
    $a3 = ( $a2 + $a1 ) >= $total ? 0 : $total - $a2 - $a1;

    // special case to make at least one Tier 3 link
    if ( $a3 == 0 && $a2 > 1 ) {
      $a3 = 1;
      $a2--;
    }
    
    return [ $a1, $a2, $a3 ];
    
  }
  /**
   * Generates array of internal links according to the specified total and ratios
   * 
   * @param integer $total
   * @param integer $rate_1_to_2
   * @param integer $rate_2_to_3
   * @return array
   */
  public static function generate_internal_links( $total, $rate_1_to_2, $rate_2_to_3 ) {
    
    $tier_amounts = self::calculate_tier_amounts( $total, $rate_1_to_2, $rate_2_to_3 );
    
    $internal_links = array(
      1 => array(), // Tier 1 links
      2 => array(), // Tier 2 links
      3 => array(), // Tier 3 links
    );
    
    $tier_1_urls = self::extract_tier_urls( self::$option_values['tier_1_urls'] );
    $tier_2_urls = self::extract_tier_urls( self::$option_values['tier_2_urls'] );
    $tier_3_urls = self::extract_tier_urls( self::$option_values['tier_3_urls'] );
    
    $tier_1_keys = $tier_2_keys = $tier_3_keys = array();
    
    // Process Tier 1 links 
    
    if ( $tier_amounts[0] >= count( $tier_1_urls ) ) {
      $tier_1_keys = array_keys( $tier_1_urls );
    }
    elseif ( $tier_amounts[0] > 0 ) {
      $tier_1_keys = (array) array_rand( $tier_1_urls, $tier_amounts[0] );
    }
    
    foreach ( $tier_1_keys as $key ) {
      $internal_links[1][] = $tier_1_urls[$key];
    }
    
    // Process Tier 2 links 
    
    if ( $tier_amounts[1] >= count( $tier_2_urls ) ) {
      $tier_2_keys = array_keys( $tier_2_urls );
    }
    elseif ( $tier_amounts[0] > 0 ) {
      $tier_2_keys = (array) array_rand( $tier_2_urls, $tier_amounts[1] );
    }
    
    foreach ( $tier_2_keys as $key ) {
      $internal_links[2][] = $tier_2_urls[$key];
    }
    
    // Process Tier 3 links 
    
    if ( $tier_amounts[2] >= count( $tier_3_urls ) ) {
      $tier_3_keys = array_keys( $tier_3_urls );
    }
    elseif ( $tier_amounts[2] > 0 ) {
      $tier_3_keys = (array) array_rand( $tier_3_urls, $tier_amounts[2] );
    }
    
    foreach ( $tier_3_keys as $key ) {
      $internal_links[3][] = $tier_3_urls[$key];
    }
    
    return $internal_links;
  }
  
  /**
   * Extracts page URLs and link titles from the text saved in "internal linking tier" textarea 
   * 
   * @param string $text
   * @return array
   */
  public static function extract_tier_urls( $text ) {
  
    $urls = array();
    
    $lines = explode("\r\n", stripslashes( $text ) );
    
    foreach ( $lines as $line ) { // expect to get string " Page title :: /page-url "
      if ( trim($line) != '' ) {
        $chunks = explode( "::", $line ); 
        $page_url = untrailingslashit( trim( array_pop( $chunks ) ) ); // get the last chunk
        $is_http = ( strpos( $page_url, 'https://' ) === 0 ) || ( strpos( $page_url, 'http://' ) === 0 );
        $page_url = $is_http ? $page_url : '/' . $page_url; // prepend slash for local links to make sure is a root link
        
        if ( count( $chunks) >= 1 ) {
          $link_title = trim( $chunks[0] ); 
        }
        else {
          $link_title = '';
        }
        
        $urls[] = array( $link_title, $page_url );
      }
    }
    
    return $urls;
  }
  
  /**
   * Returns array with page title and page URL if page with a given slug exists
   * 
   * @global object $wpdb
   * @param string $slug
   * @return array
   */
  public static function get_page_by_slug( $slug ) {
    
    global $wpdb;
  
    $sql = $wpdb->prepare("
      SELECT ID
      FROM $wpdb->posts
      WHERE post_name = %s
      AND post_type IN ('page')
      AND post_status = 'publish' ", $slug 
    );

    $pages = $wpdb->get_results( $sql, ARRAY_A );
    
    if ( is_array($pages) && count($pages) ) {
      $page = array_pop( $pages );
      
      $title = get_the_title( $page['ID'] );
      $url = get_permalink( $page['ID'] );
      
      return array( $title, $url );
    }
    
    return false;
  }
  
  /**
   * Gets IDs, URLs, and titles for all pages published on the site.
   * 
   * @global object $wpdb
   * @return array
   */
	public static function get_published_site_pages() {
    global $wpdb;
    
    $pages = array();
  
    $sql = $wpdb->prepare("
      SELECT ID, post_title
      FROM $wpdb->posts
      WHERE post_type IN ('page')
      AND post_status = 'publish' " 
    );

    $db_results = $wpdb->get_results( $sql, ARRAY_A );
    
    if ( is_array( $db_results ) && count( $db_results ) ) {
      foreach ( $db_results as $row ) {
        $title = $row['post_title'];
        $url = get_permalink( $row['ID'] );
        
        $pages[ $row['ID'] ] = array( $url, $title );
      }
      
    }
    
    return $pages;
  }
  
  public static function clean_page_url( $url, $home = '' ) {

    if ( ! $home ) {
      $home = home_url('/');
    }
    
    $clean_url = untrailingslashit( str_replace( array( $home, 'index.php/' ), array( '', '' ), $url ) );
    
    return $clean_url;
  }
  
  protected static function read_variable_parameters( $page_params ) {
    
    $out = array();
        
    $key = 8;
    
    while ( isset( $page_params[$key] ) ) {
      $out[$key - 7] = $page_params[$key]; // value from the column #9 goes into variable #1 (count starts from #1 )
      $key++;
    }
    
    return $out;
  }
  

  
  /**
   * Prepares URL for the "href" attribute. Unlike esc_url(), keeps relative URLs intact.
   * 
   * @param string $url
   * @return string
   */
  public static function escape_href( $url ) {
    return esc_attr( wp_kses_bad_protocol( (string) $url, wp_allowed_protocols() ) );
  }

	public static function log($data) {

		// never print to the screen or write into the publicly accessible plugin folder
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'WordsFinder | ' . print_r( $data, true ) );
		}
	}

}
