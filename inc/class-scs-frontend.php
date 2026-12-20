<?php

if ( ! defined( 'ABSPATH' ) ) {
  exit; // no direct access
}


class Scs_Frontend extends Scs_Core {

  public static $validation_notices = array();
  
  const OK = 'ok';
  const TOO_SHORT = 'less_than_2_letters';
  const TOO_LONG = 'more_than_15_letters';
  const INVALID_CHARACTERS = 'only_A_Z_and_question_mark_are_allowed';
  const TOO_MANY_WILDCARDS = 'more_than_2_wildcards';
  const TOO_MANY_LETTERS = 'more_than_7_letters_for_wordle';
  
  private static $target = array();
  private static $common_words_counts = array( 'all' => 0 );
  
  public static function render_links_list( $atts, $content = null ) {
    
    self::init();
    
    extract( shortcode_atts( array( 
      'letters' => '',
      'starts_with' => '',
      'ends_with' => '',
      'contains' => '',
      'excludes' => '',
      'length' => 0
    ), $atts ) );  
    
    $target = array(
      'letters' => $letters,
      'starts_with' => $starts_with,
      'ends_with' => $ends_with,
      'contains' => $contains,
      'excludes' => $excludes,
      'length' => intval( $length )
    );
    
    $root_url = get_permalink(self::$option_values['parent_for_generated_pages']);
    
    $link_blocks = self::prepare_link_list_for_target( $target, $root_url );  
    
    $out = '<div class="link-list-container">';
    
    foreach ( $link_blocks as $link_block ) {
      
      $out .= "<h3 class='link-block-title'>" . esc_html( $link_block['title'] ) . "</h3>";
      
      $out .= "<div class='links-list'>";  
      $out .= self::render_link_block( $link_block );
      $out .= '</div>';
      
    }
    
    $out .= '</div>';
    
    $out .= self::render_internal_linking_block();
    
    return $out;
  }
  
  /**
   * 
   */
  public static function render_internal_linking_block() {
    
    $out = '';
    $links = self::prepare_internal_links();
    
    if ( is_array( $links ) && count($links ) ) {
      
      $out .= '<div class="internal-linking-block-container">';
      
      $block_title = stripslashes( self::$option_values['linking_block_title'] );
    
      $out .= "<div class='internal-linking-block-title'>" . wp_kses_post( $block_title ) . "</div>";
      $out .= "<div class='internal-linking-block-body'>";  

      foreach( $links as $link_url => $link_title ) {
        $out .= '<a href="' . self::escape_href( $link_url ) . '">' . esc_html( $link_title ) . '</a>';
      }

      $out .= '</div>';
      $out .= '</div>';

      
    }
    
    return $out;
  }
  
  /**
   * Returns an array of page URLs along with their titles.
   * 
   * @return array
   */
  public static function prepare_internal_links() {
    self::init();
    $links = array();
    $prepared_links = array();
    
    $total = intval(self::$option_values['links_in_block']);
    
    $t1 = intval( stripslashes( self::$option_values['tier_1_rate'] ) );
    $t2 = intval( stripslashes( self::$option_values['tier_2_rate'] ) );
    $t3 = intval( stripslashes( self::$option_values['tier_3_rate'] ) );

    $rate_1_to_2 = $t2 > 0 ? round( $t1 / $t2, 1 ): -1;
    $rate_2_to_3 = $t3 > 0 ? round( $t2 / $t3, 1 ): -1;
    
    
    if ( $total > 0 && $rate_1_to_2 > 0 && $rate_2_to_3 > 0 ) {
    
      // returns array of link tiers
      // each link in a tier is array( $link_title, $page_url )
      $link_tiers = self::generate_internal_links( $total, $rate_1_to_2, $rate_2_to_3 );
      
      foreach ( $link_tiers as $links ) {
        foreach ( $links as $link_data ) {
          
          $url = $link_data[0];
          $is_http = ( strpos( $url, 'https://' ) === 0 ) || ( strpos( $url, 'http://' ) === 0 );
          
          if ( ! $is_http ) {
            $target_page = get_page_by_path( $url, ARRAY_A );

            if ( is_array( $target_page ) ) {
              $prepared_links[$url] = $target_page['post_title'];
            }
          }
          else {
            
            $link_text = explode(',' , str_replace('https://', '', $url ) );
            
            $prepared_links[$url] = $link_text[0];
          }
          

        }
      }
    }
    
    return $prepared_links;
  }
  
  /**
   * 
   * $link_block contains 'target' and 'links' arrays
   * 
   * @param array $link_block
   * @param integer $length
   * @return string
   */
  public static function render_link_block( $link_block ) {
    $out = '';
    
    foreach ( $link_block['links'] as $link_letter => $link_url ) {
      $out .= '<a class="letter" href="' . self::escape_href( $link_url ) . '">' . esc_html( $link_letter ) . '</a>';
    }
    
    return $out;
  }
  
  public static function prepare_link_list_for_target( $target, $root_url = '/' ) {
    
    $use_length = ! ! $target['length'];
    
    $block_ends_with = array(
      'title' => $use_length ? $target['length'] . ' letter words ending with...' : 'Words ending with...',
      'links' => array()
    );
    
    $block_starts_with = array(
      'title' => $use_length ? $target['length'] . ' letter words starting with...' : 'Words starting with...',
      'links' => array()
    );
    
    $block_contain = array(
      'title' => $use_length ? $target['length'] . ' letter words that contain...' : 'Words that contain...',
      'links' => array()
    );
    
    $block_with_numbers = array(
      'title' => 'Words with the following number of letters',
      'links' => array()
    );
    
    for ( $i = 2; $i < 13; $i++ ) {
      $block_with_numbers['links'][$i] = $root_url . $i . '-letter-words';
    }
    
    foreach ( self::$alphabet as $letter ) {
      if ( $use_length ) {
        $ends_with_link_url = $target['length'] . '-letter-words-ending-in-' . $letter;
        $starts_with_link_url =  $target['length'] . '-letter-words-starting-with-' . $letter;
        $contain_link_url =  $target['length'] . '-letter-words-with-' . $letter;
      }
      else {
        $ends_with_link_url =  'words-ending-in-' . $letter;
        $starts_with_link_url =  'words-starting-with-' . $letter;
        $contain_link_url =  'words-with-' . $letter;
      }
      
      $block_ends_with['links'][$letter]      = $root_url . $ends_with_link_url;
      $block_starts_with['links'][$letter]    = $root_url . $starts_with_link_url;
      $block_contain['links'][$letter]        = $root_url . $contain_link_url;
    }
    
    $link_blocks = array(
      $block_ends_with,
      $block_starts_with,
      $block_contain,
      $block_with_numbers,
    );
    
    return $link_blocks;
  }
  
  /**
   * Handler function for "scrabble_solver_words_form" shortcode - search form for words.
   * 
   * Applies shortcode parameters ( such as "starts_with", "excludes", etc),
   * but they can be overridden by $_POST parameters.
   * 
   * Returns the prepared HTML for the search form.
   * 
   * @param array $atts parameters provided for the shortcode
   * @param string $content
   * @return string HTML
   */
	public static function render_words_form( $atts, $content = null ) {
    
    self::init();
    self::check_inputs();
    
    $out = self::print_notices();
    
    $target_page = get_post(self::$option_values['page_with_search_form']) ;

    if ( $target_page ) {
      $target_page_url = get_permalink($target_page);
    }
    else {
      $target_page_url = '/';
    }
    
    // set default values for shortcode attributes 
    
    $input_fields = [
      'letters'       => '',
      'starts_with'   => '',
      'ends_with'     => '',
      'contains'      => '',
      'length'        => '',
      'exclude'       => '',
      'header_text'   => 'Search',
      'button_text'   => 'Find words',
      'search_mode'   => self::M_SCRABBLE
    ];
    
    extract( shortcode_atts( $input_fields, $atts ) );

    // we need decide the source of input values: either it is the POST array, or shortcode attributes 
    
    $input = array();
    
    foreach ( $input_fields as $input_field_name => $input_field_default_value ) {
      if ( isset( $_POST[ $input_field_name ] ) ) {
        $input[ $input_field_name ] = self::get_post_value( $input_field_name );
      }
      else { // here we are using variables that were produced by extract( shortcode_atts() )
        $input[ $input_field_name ] = $$input_field_name;
      }
    }
       
    // Set all selectors and dropdowns to default values
    
    $switch_search_mode = self::render_search_mode_switch( $input );
    $length_selector = self::render_length_selector( $input );
    
    $magnifier_icon = '<svg alt="Search" style="position: absolute;right: 12px; top: 20%; cursor:pointer;" id="magnifier-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" style="transform:scale(1)"><path d="M16.32 14.9l5.39 5.4a1 1 0 0 1-1.42 1.4l-5.38-5.38a8 8 0 1 1 1.41-1.41zM10 16a6 6 0 1 0 0-12 6 6 0 0 0 0 12z"></path></svg>';
		
    $out .= '
      <form  class="scrabble-solver" action="' . esc_url( $target_page_url ) .'" method="post" >
        <div class="letter-field-containter" style="position:relative;" >
          <input type="text" id="letters" class="big-letters" placeholder="Your letters" name="letters" value="' . esc_attr( $input['letters'] ) . '" style="border-radius: 16px;" />
          ' . $magnifier_icon . '
        </div>
        <div class="all-fields-containter" style="border: 1px solid #b9b9b9; border-radius: 7px; padding:5px;" >
          <div style="padding:6px;text-align:center;margin-bottom: 7px;">' . $switch_search_mode . '</div>
            
            <div>
              <div class="input-container">

                <input type="text" id="start" class="small-letters" placeholder="Starts with "  name="starts_with" value="' . esc_attr( $input['starts_with'] ) . '" />
                <span class="info sc-tooltip">?
                  <div class="top normal-position">
                    Find words that start with these letters (e.g. <strong>T</strong>&nbsp;&rArr;&nbsp;<strong>T</strong>rain, <strong>TH</strong>&nbsp;&rArr;&nbsp;<strong>TH</strong>ought)
                    <i></i>
                  </div>
                </span>
                <a class="clear-input" href="#"><div>&times;</div></a>
              </div>

              <div class="input-container">          
                <input type="text" id="end" class="small-letters"  placeholder="Ends with"  name="ends_with" value="' . esc_attr( $input['ends_with'] ) . '" />
                <span class="info sc-tooltip">?
                  <div class="top left-position">
                    Find words that end with these letters (e.g. <strong>T</strong>&nbsp;&rArr;&nbsp;car<strong>T</strong>, <strong>TH</strong>&nbsp;&rArr;&nbsp;pa<strong>TH</strong>)
                    <i></i>
                  </div>
                </span>
                <a class="clear-input" href="#"><div>&times;</div></a>
              </div>
              
              <div class="input-container">
                <input type="text" id="contain"  class="small-letters" placeholder="Includes"  name="contains" value="' . esc_attr( $input['contains'] ) . '" />
                <span class="info sc-tooltip">?
                  <div class="top normal-position">
                    Find words that contain letters in this order (e.g. <strong>TH</strong>&nbsp;&rArr;&nbsp;<strong>TH</strong>ought, pa<strong>TH</strong>, e<strong>TH</strong>os)
                    <i></i>
                  </div>
                </span>
                <a class="clear-input" href="#"><div>&times;</div></a>
              </div>

              <div class="input-container">  
                <input type="text" id="exclude"  class="small-letters"  placeholder="Excludes"  name="exclude" value="' . esc_attr( $input['exclude'] ) . '" />
                  <span class="info sc-tooltip">?
                  <div class="top left-position">
                    Only returns words that <strong>do not</strong> contain any of these letters (e.g. <strong>BCEFG</strong>&nbsp;&rArr;&nbsp;admin, dairy, hardy)
                    <i></i>
                  </div>
                </span>
                <a class="clear-input" href="#"><div>&times;</div></a>
              </div>


              <div class="input-container fullwidth">  
                  ' . $length_selector . '
                  <span class="info sc-tooltip" style="right:19px; border-radius: 0px; ">?
                  <div class="top left-position">
                    Only shows words of a specific length (e.g. <strong>5</strong>&nbsp;&rArr;&nbsp;5 letter words, <strong>3</strong>&nbsp;&rArr;&nbsp;3 letter words)
                    <i></i>
                  </div>
                </span>
                <a class="clear-input" href="#"><div>&times;</div></a>
              </div>  
            </div>
            
            <div class="submit-container">
              <input type="submit" value="' . esc_attr( $button_text ) . '">
            </div>
          
        </div>
        
    </form>';
		
		return $out;
	}
  
  private static function render_length_selector( $input ) {
    
    $out = '<select id="length" name="length">';
    
    // Prepare "Any length" option
    $selected = $input['length'] == 0 ? 'selected' : '';
    $out .= "<option value='0' $selected >All Words</option>";
    
    
    // Prepare options for each possible length
    for ( $i = 2; $i < 15; $i++ ) {
      
      $selected = $input['length'] == $i ? 'selected' : '';
      
      $out .= "<option value='$i' $selected >$i-letter words</option>";
    }
    
    $out .= '</select>';
    
    return $out;
  }
  
  
  private static function render_search_mode_switch( $input ) {
    
    $checked = array(
      self::M_SCRABBLE => $input['search_mode'] == self::M_SCRABBLE ? 'checked' : '',
      self::M_WORDLE   => $input['search_mode'] == self::M_WORDLE ? 'checked' : '',
    );
    
    $out = ''
      . '   
            <div style="display:inline-block; font-size: 0.75em; padding-right: 2px;">Search mode:</div>
            <div style="display:inline-block">
              <div class="switch-field">
                <input type="radio" id="radio-mode-scrabble" name="search_mode" value="' . self::M_SCRABBLE . '" ' . $checked[ self::M_SCRABBLE ] . '/>
                <label for="radio-mode-scrabble">Unscramble 
                  <span class="info sc-tooltip">?
                    <div class="top normal-position">
                      Works like Scrabble: finds words that can be made using only entered letters (e.g. <strong>BROUGHT</strong>&nbsp;&rArr;&nbsp;ROUGHT, BROTH, HUG)
                      <i></i>
                    </div>
                  </span>
                </label>
                <input type="radio" id="radio-mode-wordle" name="search_mode" value="' . self::M_WORDLE . '" ' . $checked[ self::M_WORDLE ] . '/>
                <label for="radio-mode-wordle">Contains
                  <span class="info sc-tooltip">?
                    <div class="top left-position">
                      Finds words that contain ALL of the letters entered somewhere within the word in any order (e.g. <strong>AND</strong>&nbsp;&rArr;&nbsp;DRAIN, DANCER, ABUNDANT)
                      <i style="left:131px;"></i>
                    </div>
                  </span>
                </label>
              </div>  
            </div>';
    
    return $out; 
  }
  
  /**
   * Prepares HTML for the part of search form 
   * which provides "Group by" and "Sort by" dropdown fields.
   * 
   * @param string $selected_sort
   * @param string $selected_group
   * @param bool $show_form
   * @return string
   */
  private static function render_ordering_form( $selected_sort, $selected_group, $show_form = true ) {

    if ( $show_form && $show_form !== 'false' && $show_form !== '0') { // extra caution as this value may come from shortcode parameters filled manually
      
      $out =  '<h4>Ordering</h4>
        <div class="input-block">
          <div class="input-container">
          <label for="sort_order"></label>
          <select name="sort_order" id="sort_order" >
            <optgroup label="Sort words:"> 
            <option value="" disabled ' . ( $selected_sort == '' ?  'selected' : '' ) . ' hidden>Sort words:</option>
              <option value="' . self::SORT_AZ . '" ' . ( $selected_sort == self::SORT_AZ ?  'selected' : '' ) . ' >A - Z</option>
              <option value="' . self::SORT_ZA . '" ' . ( $selected_sort == self::SORT_ZA ?  'selected' : '' ) . '>Z - A</option>
              <option value="' . self::SORT_POINTS . '" ' . ( $selected_sort == self::SORT_POINTS ?  'selected' : '' ) . '>Points</option>
              <option value="' . self::SORT_FREQUENCY . '" ' . ( $selected_sort == self::SORT_FREQUENCY ?  'selected' : '' ) . '>Popularity</option>
            </optgroup>
          </select>
          </div>

          <div class="input-container">
          <label for="group"></label>
          <select name="group" id="group" >
            <optgroup label="Group words:">
              <option value="" disabled ' . ( $selected_group === '' ?  'selected' : '' ) . ' hidden>Group words:</option>
              <option value="length" ' . ( $selected_group === 'length' ?  'selected' : '' ) . '>By length</option>
              <option value="0" ' . ( $selected_group === '0' ?  'selected' : '' ) . '>No grouping</option>
            </optgroup>
          </select>
          </div>
          
          <div class="submit-container">
            <input type="submit" value="Re-order">
          </div>
        </div>';
    }
    else {
      $out = '<input type="hidden" name="sort_order" value="' . esc_attr( $selected_sort ) . '" >';
      $out .= '<input type="hidden" name="group" value="' . esc_attr( $selected_group ) . '" >';
    }
      
    return $out;
  }


  /**
   * Safely reads a text value from POST request.
   * 
   * @param string $key
   * @param string $default
   * @return string
   */
  private static function get_post_value( $key, $default = '' ) {
    
    if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
      return $default;
    }
    
    return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
  }
  
  public static function check_inputs() {
    
    if ( self::get_post_value( 'letters' ) != '' ) {
      $check_results = self::validate_search( self::get_post_value( 'letters' ), self::get_post_value( 'search_mode' ) );
        
      if ( isset( $check_results[ self::TOO_SHORT ]) ) {
        self::$validation_notices[] = 'The entered "Letters" input is too short, must have at least two symbols';
      }
      
      if ( isset( $check_results[ self::TOO_LONG ]) ) {
        self::$validation_notices[] = 'The entered "Letters" input is too long, must have maximum of fifteen symbols';
      }
      
      if ( isset( $check_results[ self::INVALID_CHARACTERS ]) ) {
        self::$validation_notices[] = 'Only A-Z letters and wildcards are allowed in "Letters" input';
      }
      
      if ( isset( $check_results[ self::TOO_MANY_WILDCARDS ]) ) {
        self::$validation_notices[] = 'Maximum of two wildcards are allowed';
      }
      
      if ( isset( $check_results[ self::TOO_MANY_LETTERS ]) ) {
        self::$validation_notices[] = 'Maximum of 7 letters are used in "Contains" mode';
      }
    }
      
    if ( self::get_post_value( 'starts_with' ) != '' ) {
      $check_start = self::validate_string( self::get_post_value( 'starts_with' ), self::get_post_value( 'letters' ) );

      if ( isset( $check_start[ self::TOO_LONG ]) ) {
        self::$validation_notices[] = 'The "starts with" is longer than letters list';
      }

      if ( isset( $check_start[ self::INVALID_CHARACTERS ]) ) {
        self::$validation_notices[] = 'Only A-Z letters are allowed in "starts with" string';
      }
    }

    if ( self::get_post_value( 'ends_with' ) != '' ) {
      $check_end = self::validate_string( self::get_post_value( 'ends_with' ), self::get_post_value( 'letters' ));

      if ( isset( $check_end[ self::TOO_LONG ]) ) {
        self::$validation_notices[] = 'The "ends with" is longer than letters list';
      }

      if ( isset( $check_end[ self::INVALID_CHARACTERS ]) ) {
        self::$validation_notices[] = 'Only A-Z letters are allowed in "end with" string';
      }
    }
    
    
    if ( self::get_post_value( 'contains' ) != '' ) {
      $check_contain = self::validate_string( self::get_post_value( 'contains' ), self::get_post_value( 'letters' ));

      if ( isset( $check_contain[ self::TOO_LONG ]) ) {
        self::$validation_notices[] = 'The "contains" string is longer than letters list';
      }

      if ( isset( $check_contain[ self::INVALID_CHARACTERS ]) ) {
        self::$validation_notices[] = 'Only A-Z letters are allowed in "contains" string';
      }
    }
    
    if ( self::get_post_value( 'exclude' ) != '' ) {
      $check_exclude = self::validate_string( self::get_post_value( 'exclude' ), self::get_post_value( 'letters' ));

      if ( isset( $check_exclude[ self::TOO_LONG ]) ) {
        self::$validation_notices[] = 'The "exclude" is longer than letters list';
      }

      if ( isset( $check_exclude[ self::INVALID_CHARACTERS ]) ) {
        self::$validation_notices[] = 'Only A-Z letters are allowed in "exclude" string';
      }
    }

  }
  
  public static function print_notices() {
    
    $out = '';
    foreach ( self::$validation_notices as $notice ) {
      $out .= '<div class="scrabble-notice">' . $notice . '</div>';
    }

    self::$validation_notices = array();
    
    return $out;
  }
    
  public static function validate_string( $string, $letters ) {
    
    $results = array();
    
    if ( $letters && strlen($string) > strlen($letters)) {
      $results[self::TOO_LONG] = true;
    }
    
    if ( ! preg_match("/^[a-z]+$/", strtolower($string) ) ) {
      $results[self::INVALID_CHARACTERS] = true;
    }
    
    return $results;
  }
  
  public static function validate_search( $string, $mode ) {
    
    $results = array();
    
    if ( strlen($string) < 2) {
      $results[self::TOO_SHORT] = true;
    }
    
    if ( strlen($string) > 15) {
      $results[self::TOO_LONG] = true;
    }
    
    if (substr_count( $string, self::WILDCARD ) > 2) {
      $results[self::TOO_MANY_WILDCARDS] = true;
    }
    
    if ( ! preg_match("/^[a-z\?]+$/", strtolower($string) ) ) {
      $results[self::INVALID_CHARACTERS] = true;
    }
    
    if ( strlen($string) > 7 && $mode == self::M_WORDLE ) {
      $results[self::TOO_MANY_LETTERS] = true;
    }
    
    return $results;
  }
  
  /**
   * Prepares blocks with words grouped by length
   * 
   * A block is an array that contains words of a specific length.
   * 
   * @return array of blocks: array( $word_length => $words )
   */
  public static function prepare_word_blocks( $target = false ) {
    
    if ( is_array( $target ) ) {
      self::$target = $target;
    }
    
    $results = array();
    
    // too many letters would make the search very slow
    if ( strlen( trim( (string) self::$target['letters'] ) ) > self::MAX_LETTERS ) {
      return $results;
    }
      
    $factory = new Scs_Search_Factory();
    
    if ( self::$target['letters'] ) { // these letters may be unsorted
      $factory->set_letters( self::$target['letters'] );
    }

    if ( self::$target['starts_with'] ) {
      $factory->set_starts_with( self::$target['starts_with'] );
    }
    
    if ( self::$target['ends_with'] ) {
      $factory->set_ends_with( self::$target['ends_with'] );
    }
    
    if ( self::$target['contains'] ) {
      $factory->set_contains( self::$target['contains'] );
    }
    
    if ( self::$target['excludes'] ) {
      $factory->set_exclude( self::$target['excludes'] );
    }

    if ( self::$target['length'] ) {
      $factory->set_length( self::$target['length'] );
    }
    
    if ( isset(self::$target['last_word'] ) ) {
      $factory->set_last_word( self::$target['last_word'] );
    }
    
    if ( self::$target['search_mode'] ) {
      $factory->set_mode( self::$target['search_mode'] );
    }

    $factory->run_search_with_cache();

    if ( $factory->has_results() ) {
      $results = $factory->get_results();
    }

    return $results;
  }
  
  /**
   * Sorts words inside blocks
   * 
   * @param array $blocks
   * @param string $sort
   */
  public static function sort_word_list_with_grouping( $blocks, $sort ) {
    
    foreach ( $blocks as &$words_block ) {
      uasort( $words_block, self::get_sort_function( $sort ) );
    }
    
    return $blocks;
  }
  
  /**
   * Sorts words, merged into a single list before sorting
   * 
   * @param array $blocks
   * @param string $sort
   */
  public static function sort_word_list_without_grouping( array $blocks, $sort ) {
    
    $list = array();
    
    if ( is_array( $blocks ) ) {
      $list = array_merge( ...$blocks ); 
      
      uasort( $list, self::get_sort_function( $sort ) );
    }
    return $list;
  }
  
  public static function get_sort_function( $sort ) {
    switch( $sort ) {
      case self::SORT_POINTS:
        $sort_function = 'scrabble_sort_by_points';
        break;
      case self::SORT_ZA:
        $sort_function = 'scrabble_sort_z_a';
        break;
      case self::SORT_AZ:
        $sort_function = 'scrabble_sort_a_z';
        break;
      case self::SORT_FREQUENCY:
      default:
        $sort_function = 'scrabble_sort_by_frequency_then_a_z';
    }
    
    return $sort_function;
  }
 
  public static function render_words_list( $atts, $content = null ) {
		
    $out = "";
    
    if ( $_POST ) { // use POST parameters to set search params 

      $allow_show_more_button = false;
      $group_by_length = self::get_post_value( 'group', true );
      $sort = self::get_post_value( 'sort_order', self::SORT_FREQUENCY );

      
      self::$target = array(
        'letters'         => self::get_post_value( 'letters' ), // these letters may be unsorted
        'starts_with'     => self::get_post_value( 'starts_with' ),
        'ends_with'       => self::get_post_value( 'ends_with' ),
        'contains'        => self::get_post_value( 'contains' ),
        'excludes'        => self::get_post_value( 'exclude' ),
        'length'          => self::get_post_value( 'length' ),
        'search_mode'     => self::get_post_value( 'search_mode' ),
        'sort'            => strtoupper($sort)
      );
    }
    else { // use shortcode attributes to explicilty set search parameters 
      
      extract( shortcode_atts( array( 
      'letters'       => '',
      'starts_with'   => '',
      'ends_with'     => '',
      'contains'      => '',
      'excludes'      => '',
      'length'        => 0,
      'search_mode'   => 'scrabble',
      ), $atts ) );

      $allow_show_more_button = true;
      $group_by_length = true;
      
      self::$target = array(
        'letters'         => $letters,  // these letters may be unsorted
        'starts_with'     => $starts_with,
        'ends_with'       => $ends_with,
        'contains'        => $contains,
        'excludes'        => $excludes,
        'length'          => $length,
        'search_mode'     => $search_mode,
        'sort'            => self::SORT_FREQUENCY, // apply default sorting when only shortcode parameters are provided
      );
    }
    
    if ( self::is_target_not_empty() ) {
      
      // array( $word_length => $words )
      $blocks = self::prepare_word_blocks();

      if ( is_array( $blocks ) ) {

        $out .= '<div class="scrabble-buttons-bar">';
        $out .= self::render_sorting_buttons();
        $out .= self::render_group_buttons();
        $out .= '</div>';
        
        $words_total = self::count_all_words_in_blocks( $blocks );
        self::$common_words_counts = self::count_common_words_in_blocks( $blocks );
        
        // By default, we show words grouped by length. But the frontend user 
        // should be able to switch display into one big list. 
        // To implement this feature, we provide HTML for the both options: grouped and non-grouped
        
        $blocks = self::sort_word_list_with_grouping( $blocks, self::$target['sort'] );

        if ( is_array($blocks) && count( $blocks ) ) {

          // Prepare HTML for grouped words
          $out .= '<div id="scrabble-grouped-words" style="display:block">' . self::render_words_list_with_grouping( $blocks ) . '</div>';
          
          $list = self::sort_word_list_without_grouping( $blocks, self::$target['sort'] );
          
          // Prepare hidden HTML for non-grouped words
          $out .= '<div id="scrabble-ungrouped-words" style="display:none">' . self::render_words_list_without_grouping( $list ) . '</div>';
        }
        else {
          $out .= '<h3 class="scrabble-not-found">No words found</h3>';  
        }
        
      }
      else {
        $out = '<h3 class="scrabble-not-found">No words found</h3>';
      }
    }
    
		return $out;
	}
  
  /**
   * Accepts list of already sorted words 
   * 
   * @param array $list
   * @return string
   */
  public static function find_end_words_without_grouping( $list ) {
    $words = '';
    $sep = '';
    $i = 0;
    
    foreach ( $list as $word ) {
      $i++;
      if ( $i == self::MAX_SHOWN_WORDS ) {
        $words .= $sep . $word['w'];
        $sep = ',';
        $i = 0;
      }
    }
    
    return $words;
  }
  
  public static function is_target_not_empty() {
    $result = self::$target['letters'] 
      || self::$target['starts_with'] 
      || self::$target['ends_with'] 
      || self::$target['contains'] 
      || self::$target['excludes']
      || (self::$target['length'] != 0 );
    
    return $result;
  }
  
  
  public static function count_all_words_in_blocks( $blocks ) {
    $i = 0;
    
    foreach( $blocks as $block ) {
      $i += count( $block );
    }
      
    return $i;
  }

  public static function count_common_words_in_blocks( $blocks ) {
    $word_counts = array(
      'all' => 0 // counter for all common words regardless of their lengths
    );
    
    foreach ( $blocks as $length => $block ) {
      
      $word_counts[$length] = 0;
      
      foreach ( $block as $word ) {
        if ( $word['c'] ) {
          $word_counts[$length]++;
          $word_counts['all']++;
        }
      }
    }
      
    return $word_counts;
  }
  
  public static function get_cached_word_blocks( $letters ) {
    
    $blocks = array();
    $sorted_letters = Scs_Solver::sort_letters( $letters );
    
    $result = Scs_Cache::load( $sorted_letters );
    
    if ( count( $result ) ) {
      $words = json_decode( $result['results'], JSON_OBJECT_AS_ARRAY );
      $blocks = self::make_blocks_by_length( $words );
    }
    return $blocks;
    
  }
  
  public static function make_blocks_by_length( $words ) {
    $blocks = array();
    
    foreach ( $words as $word ) {
      $length = strlen( $word['word'] );
      
      if ( ! isset( $blocks[$length] ) ) {
        $blocks[$length] = array();
      }
      
      $blocks[$length][] = $word;
    }
    
    return $blocks;
  }
  
  public static function get_sorting_icons() {
    $icons = array(  
      self::SORT_AZ         => '<svg width="24px" height="24px" alt="A to Z" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M10.22 15.97L9 17.19V5C9 4.59 8.66 4.25 8.25 4.25C7.84 4.25 7.5 4.59 7.5 5V17.19L6.28 15.97C5.99 15.68 5.51 15.68 5.22 15.97C4.93 16.26 4.93 16.74 5.22 17.03L7.72 19.53C7.79 19.6 7.87 19.65 7.96 19.69C8.05 19.73 8.15 19.75 8.25 19.75C8.35 19.75 8.45 19.73 8.54 19.69C8.63 19.65 8.71 19.6 8.78 19.53L11.28 17.03C11.57 16.74 11.57 16.26 11.28 15.97C10.99 15.68 10.51 15.68 10.22 15.97Z" fill="#000000"/><path d="M14 11.21C14.39 11.35 14.82 11.15 14.96 10.76L15.24 9.98001H17.27L17.55 10.76C17.66 11.07 17.95 11.26 18.26 11.26C18.34 11.26 18.43 11.25 18.51 11.22C18.9 11.08 19.1 10.65 18.96 10.26L17.25 5.47001C17.08 5.04001 16.69 4.76001 16.25 4.76001C15.81 4.76001 15.42 5.04001 15.25 5.49001L13.55 10.26C13.41 10.65 13.61 11.08 14 11.22V11.21ZM16.73 8.48001H15.77L16.25 7.14001L16.73 8.48001Z" fill="#000000"/><path d="M18.67 13.46C18.48 13.02 18.08 12.75 17.62 12.75H14.51C14.1 12.75 13.76 13.09 13.76 13.5C13.76 13.91 14.1 14.25 14.51 14.25H16.9L14.07 17.2C13.73 17.56 13.64 18.08 13.83 18.54C14.02 18.98 14.42 19.25 14.88 19.25H18.01C18.42 19.25 18.76 18.91 18.76 18.5C18.76 18.09 18.42 17.75 18.01 17.75H15.62L18.44 14.82C18.78 14.46 18.88 13.93 18.68 13.47L18.67 13.46Z" fill="#000000"/></svg>',
      self::SORT_ZA         => '<svg width="24px" height="24px" alt="Z ot A" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M10.22 15.97L9 17.19V5C9 4.59 8.66 4.25 8.25 4.25C7.84 4.25 7.5 4.59 7.5 5V17.19L6.28 15.97C5.99 15.68 5.51 15.68 5.22 15.97C4.93 16.26 4.93 16.74 5.22 17.03L7.72 19.53C7.79 19.6 7.87 19.65 7.96 19.69C8.05 19.73 8.15 19.75 8.25 19.75C8.35 19.75 8.44 19.73 8.54 19.69C8.63 19.65 8.71 19.6 8.78 19.53L11.28 17.03C11.57 16.74 11.57 16.26 11.28 15.97C10.99 15.68 10.51 15.68 10.22 15.97Z" fill="#000000"/><path d="M18.96 18.25L17.25 13.46C17.08 13.03 16.69 12.75 16.25 12.75C15.81 12.75 15.42 13.03 15.25 13.48L13.55 18.25C13.41 18.64 13.61 19.07 14 19.21C14.39 19.35 14.82 19.15 14.96 18.76L15.24 17.98H17.27L17.55 18.76C17.66 19.07 17.95 19.26 18.26 19.26C18.34 19.26 18.43 19.25 18.51 19.22C18.9 19.08 19.1 18.65 18.96 18.26V18.25ZM15.77 16.48L16.25 15.14L16.73 16.48H15.77Z" fill="#000000"/><path d="M13.83 10.54C14.02 10.98 14.42 11.25 14.88 11.25H18.01C18.42 11.25 18.76 10.91 18.76 10.5C18.76 10.09 18.42 9.75001 18.01 9.75001H15.62L18.44 6.82001C18.78 6.46001 18.88 5.93001 18.68 5.47001C18.49 5.03001 18.09 4.76001 17.63 4.76001H14.52C14.11 4.76001 13.77 5.10001 13.77 5.51001C13.77 5.92001 14.11 6.26001 14.52 6.26001H16.91L14.08 9.21001C13.74 9.57001 13.65 10.09 13.84 10.55L13.83 10.54Z" fill="#000000"/></svg>',
      self::SORT_POINTS     => '<svg width="24px" height="24px" alt="Points" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M10.88 8.25003C10.7777 8.24741 10.677 8.22387 10.5841 8.18088C10.4913 8.13788 10.4082 8.07634 10.34 8.00003L8.34 6.00003L6.34 8.00003C6.2006 8.11906 6.02331 8.18445 5.84 8.18445C5.6567 8.18445 5.4794 8.11906 5.34 8.00003C5.21701 7.86253 5.14902 7.68451 5.14902 7.50003C5.14902 7.31555 5.21701 7.13754 5.34 7.00003L7.84 4.50003C7.98357 4.36134 8.17538 4.28381 8.375 4.28381C8.57462 4.28381 8.76644 4.36134 8.91 4.50003L11.41 7.00003C11.5505 7.14066 11.6293 7.33128 11.6293 7.53003C11.6293 7.72878 11.5505 7.91941 11.41 8.06003C11.2653 8.19072 11.0748 8.25901 10.88 8.25003Z" fill="#000000"/><path d="M8.38 19.75C8.18015 19.75 7.98834 19.6713 7.8461 19.5309C7.70386 19.3906 7.62262 19.1998 7.62 19V5C7.62262 4.80017 7.70386 4.60942 7.8461 4.46905C7.98834 4.32868 8.18015 4.24998 8.38 4.25C8.57717 4.25263 8.76538 4.33281 8.90387 4.47317C9.04237 4.61354 9.12001 4.80281 9.12 5V19C9.12001 19.1972 9.04237 19.3865 8.90387 19.5268C8.76538 19.6672 8.57717 19.7474 8.38 19.75Z" fill="#000000"/><path d="M17.12 19.2499C16.9228 19.2473 16.7346 19.1671 16.5961 19.0268C16.4576 18.8864 16.38 18.6971 16.38 18.4999V14.4399L15.99 14.6599C15.815 14.7567 15.6086 14.78 15.4164 14.7247C15.2242 14.6694 15.0618 14.54 14.965 14.3649C14.8682 14.1899 14.8449 13.9836 14.9002 13.7913C14.9555 13.5991 15.085 13.4367 15.26 13.3399L15.92 12.9799C16.0943 12.8527 16.2999 12.7753 16.5148 12.7559C16.7297 12.7365 16.9458 12.7759 17.14 12.8699C17.3633 12.9752 17.5518 13.1423 17.6829 13.3515C17.8141 13.5606 17.8825 13.8031 17.88 14.0499V18.4999C17.8774 18.6998 17.7961 18.8905 17.6539 19.0309C17.5116 19.1713 17.3198 19.25 17.12 19.2499Z" fill="#000000"/><path d="M16.62 9.24998C16.1754 9.248 15.7414 9.11437 15.3727 8.86593C15.004 8.6175 14.7172 8.26541 14.5484 7.85411C14.3797 7.44281 14.3365 6.99072 14.4245 6.55493C14.5124 6.11913 14.7275 5.71916 15.0425 5.40549C15.3576 5.09182 15.7585 4.87852 16.1947 4.79251C16.6309 4.7065 17.0828 4.75164 17.4933 4.92222C17.9039 5.09281 18.2547 5.3812 18.5015 5.75099C18.7483 6.12078 18.88 6.5554 18.88 6.99998C18.8813 7.29667 18.8237 7.59067 18.7105 7.86491C18.5973 8.13915 18.4307 8.38817 18.2204 8.5975C18.0102 8.80683 17.7604 8.9723 17.4857 9.08431C17.2109 9.19632 16.9167 9.25263 16.62 9.24998ZM16.62 6.24998C16.4211 6.24998 16.2303 6.329 16.0897 6.46965C15.949 6.6103 15.87 6.80107 15.87 6.99998C15.87 7.19889 15.949 7.38966 16.0897 7.53031C16.2303 7.67096 16.4211 7.74998 16.62 7.74998C16.8189 7.74998 17.0097 7.67096 17.1503 7.53031C17.291 7.38966 17.37 7.19889 17.37 6.99998C17.37 6.80107 17.291 6.6103 17.1503 6.46965C17.0097 6.329 16.8189 6.24998 16.62 6.24998Z" fill="#000000"/><path d="M16.11 11.25H15.62C15.4211 11.25 15.2303 11.171 15.0897 11.0303C14.949 10.8897 14.87 10.6989 14.87 10.5C14.87 10.3011 14.949 10.1103 15.0897 9.96967C15.2303 9.82902 15.4211 9.75 15.62 9.75H16.11C16.4292 9.7433 16.7344 9.61752 16.9657 9.39735C17.197 9.17719 17.3376 8.87853 17.36 8.56C17.36 8.27 17.36 7.92 17.36 7.5V7C17.36 6.80281 17.4376 6.61354 17.5761 6.47317C17.7146 6.33281 17.9028 6.25263 18.1 6.25C18.2998 6.24998 18.4916 6.32868 18.6339 6.46905C18.7761 6.60942 18.8574 6.80017 18.86 7V7.5C18.86 7.95 18.86 8.32 18.86 8.64C18.817 9.34229 18.5093 10.0022 17.999 10.4865C17.4886 10.9709 16.8136 11.2437 16.11 11.25Z" fill="#000000"/></svg>',
      self::SORT_FREQUENCY  => '<svg width="24px" height="24px" alt="Frequency" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M9 8.24994C8.81 8.24994 8.62 8.17994 8.47 8.02994L6.5 6.05994L4.53 8.02994C4.24 8.31994 3.76 8.31994 3.47 8.02994C3.18 7.73994 3.18 7.25994 3.47 6.96994L5.97 4.46994C6.26 4.17994 6.74 4.17994 7.03 4.46994L9.53 6.96994C9.82 7.25994 9.82 7.73994 9.53 8.02994C9.38 8.17994 9.19 8.24994 9 8.24994Z" fill="#000000"/><path d="M6.5 19.75C6.09 19.75 5.75 19.41 5.75 19V5C5.75 4.59 6.09 4.25 6.5 4.25C6.91 4.25 7.25 4.59 7.25 5V19C7.25 19.41 6.91 19.75 6.5 19.75Z" fill="#000000"/><path d="M20 17.25H12C11.59 17.25 11.25 16.91 11.25 16.5C11.25 16.09 11.59 15.75 12 15.75H20C20.41 15.75 20.75 16.09 20.75 16.5C20.75 16.91 20.41 17.25 20 17.25Z" fill="#000000"/><path d="M16 11.25H12C11.59 11.25 11.25 10.91 11.25 10.5C11.25 10.09 11.59 9.75 12 9.75H16C16.41 9.75 16.75 10.09 16.75 10.5C16.75 10.91 16.41 11.25 16 11.25Z" fill="#000000"/><path d="M14 8.25H12C11.59 8.25 11.25 7.91 11.25 7.5C11.25 7.09 11.59 6.75 12 6.75H14C14.41 6.75 14.75 7.09 14.75 7.5C14.75 7.91 14.41 8.25 14 8.25Z" fill="#000000"/><path d="M18 14.25H12C11.59 14.25 11.25 13.91 11.25 13.5C11.25 13.09 11.59 12.75 12 12.75H18C18.41 12.75 18.75 13.09 18.75 13.5C18.75 13.91 18.41 14.25 18 14.25Z" fill="#000000"/></svg>',  
    );
    
    return $icons;
  }
  
  public static function render_sorting_buttons() {
    $selected_sort = self::$target['sort'];
    
    $sort_options = self::get_sorting_icons();
    /*
    $sort_options = array(
      self::SORT_AZ         => 'A to Z',
      self::SORT_ZA         => 'Z to A',
      self::SORT_POINTS     => 'Points',
      self::SORT_FREQUENCY  => 'Popularity',
    );
    */
    $out = '   
            <div class="scrabble-label-container">Sort:</div>
            <div style="display:inline-block" class="scrabble-solver sort-buttons">
              <div class="switch-field sort-switcher">
                
              ';
    foreach ( $sort_options as $key => $icon ) {
      
      $checked = $key == $selected_sort ? 'checked="checked"' : '';
      
      $out .= '<input type="radio" id="sort-' . $key. '" name="sort_mode" value="' . $key . '" ' . $checked . '">
                <label for="sort-' . $key. '">' . $icon . '</label>';
    }
    
    $out .= '</div></div>';
    
    return $out;
  }
  
  public static function render_group_buttons() {
    
    $group_options = array(
      'on'          => '<svg fill="#000000" width="24px" height="24px" viewBox="0 0 100 100" data-name="Layer 1" xmlns="http://www.w3.org/2000/svg"><path d="M31,34H69a1,1,0,0,0,1-1V29a1,1,0,0,0-1-1H31a1,1,0,0,0-1,1v4a1,1,0,0,0,1,1m41,6H28a4,4,0,0,1-4-4V26a4,4,0,0,1,4-4H72a4,4,0,0,1,4,4V36a4,4,0,0,1-4,4" fill-rule="evenodd"/><path d="M31,72H69a1,1,0,0,0,1-1V67a1,1,0,0,0-1-1H31a1,1,0,0,0-1,1v4a1,1,0,0,0,1,1m41,6H28a4,4,0,0,1-4-4V64a4,4,0,0,1,4-4H72a4,4,0,0,1,4,4V74a4,4,0,0,1-4,4" fill-rule="evenodd"/><path d="M77,54H67a3,3,0,0,1-3-3V49a3,3,0,0,1,3-3H77a3,3,0,0,1,3,3v2a3,3,0,0,1-3,3" fill-rule="evenodd"/><path d="M55,54H45a3,3,0,0,1-3-3V49a3,3,0,0,1,3-3H55a3,3,0,0,1,3,3v2a3,3,0,0,1-3,3" fill-rule="evenodd"/><path d="M33,54H23a3,3,0,0,1-3-3V49a3,3,0,0,1,3-3H33a3,3,0,0,1,3,3v2a3,3,0,0,1-3,3" fill-rule="evenodd"/></svg>',
      'off'         => '<svg width="24px" height="24px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="5" width="18" height="14" rx="2" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
    );
    
    $out = '  
            <div class="scrabble-label-container" style="margin-left: 10px;">Group by length:</div>
            <div style="display:inline-block; vertical-align: top;" class="scrabble-solver group-buttons">
              <div class="switch-field sort-switcher">
                
              ';
    foreach ( $group_options as $key => $icon ) {
      
      $checked = $key == 'on' ? 'checked="checked"' : '';
      
      $out .= '<input type="radio" id="scrabble-group-' . $key. '" name="group_mode" value="' . $key . '" ' . $checked . '">
                <label for="scrabble-group-' . $key. '">' . $icon . '</label>';
    }
    
    $out .= '</div></div>';
    
    return $out;
  }
  
  public static function render_words_list_with_grouping( $words_blocks ) {
  
    $out = '<div class="word-results" >';
    
    
    foreach ( $words_blocks as $length => $words_list ) {
      
      $title = "$length letters";
      
      $out .= self::render_words_list_without_grouping( $words_list, $title, $length );
    }
    
    $out .= '</div>'; // end .word-results
    
    return $out;
  
  }
  
  /**
   * 
   * @param array $words_list
   * @param string $title
   * @param integer $word_length
   * @return string
   */
  public static function render_words_list_without_grouping( $words_list, $title = 'All words', $word_length = 0 ) {

    $out = '';
    
    $total_count = count( $words_list );
    
    if (  $total_count > 3 && $total_count < self::MAX_SEARCH_RESULTS ) {
      $title .= ' <span>(' . count( $words_list ) . ' words)</span>';
    }
    
    if ( $word_length == 0 ) { // this list will contain words of all length
      $count_common = self::$common_words_counts['all']; // need to get total count of common words
    }
    else {  // this list will contain only words of specific length
      $count_common = self::$common_words_counts[ $word_length ]; // need to get count of common words with that specific length
    }
    
    
    
    $list_class = 'list-body word-length-' . $word_length;
    
    if ( $total_count < 4 ) {
      $list_class .= ' short-list'; 
    }
    
    $out  = '<div class="word-list" >';
    $out .= '<div class="list-header" >' .  $title . '</div>';
    $out .= '<div class="' . $list_class . '" >';


      $out .= '<div class="scrabble-button-group">
      <button type="button" class="scrabble-button " id="commonWords">Common (' . $count_common . ')</button>
      <button type="button" class="scrabble-button active" id="allWords">All words (' . $total_count . ')</button>
      </div>';


    // $out .= '<div class="words-filters">';
    // $out .= '<div class="words-common">Common</div>';
    // $out .= '<div class="words-all">All</div>';
    // $out .= '</div>';

    $out .= '<div class="words-list-content">';

    foreach ( $words_list as $i => $word ) {
      
      $commonClass = $word['c'] ? 'common-word' : '';
      $out .= '<div class="single-word ' . $commonClass . '" data-frequency="' . $word['f'] . '">' . $word['w'] . '&#8203;<span class="word-points">' . $word['p'] . '</span></div> ';
    }

    $out .= '</div>'; // end .words-list-content
    
    $out .= '</div>'; // end .list-body
    $out .= '</div>'; // end .word-list
    
    return $out;
  
  }

}


function scrabble_sort_by_points($a, $b) {
    if ($a['p'] == $b['p']) {
        return 0;
    }
    return ($a['p'] < $b['p']) ? 1 : -1;
}


function scrabble_sort_z_a($a, $b) {
    if ($a['w'] == $b['w']) {
        return 0;
    }
    return ($a['w'] < $b['w']) ? 1 : -1;
}


function scrabble_sort_a_z($a, $b) {
    return ( - scrabble_sort_z_a($a, $b) );
}

function scrabble_sort_by_frequency_then_a_z($a, $b) {
  if ($a['f'] == $b['f']) {
      return strcmp($a['w'], $b['w']);
  }

  if ($a['f'] == 0) {
      return 1;
  }

  if ($b['f'] == 0) {
      return -1;
  }

  return ($a['f'] < $b['f']) ? 1 : -1;
}