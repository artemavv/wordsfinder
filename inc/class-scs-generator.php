<?php

if ( ! defined( 'ABSPATH' ) ) {
  exit; // no direct access
}


/**
 * Generates pages and prepares solver cache for each page.
 */
class Scs_Generator extends Scs_Core {
  
  public const GLUE = '__glue__';
  
  public static $placeholders = array(
    'number_of_words' => 'number of found words for the target page',
    'longest_word' => 'longest found word',
    'shortest_word' => 'shortest found word',
    'word_with_most_points' => 'the word which has the most points. If there are several suitable words, the first one is chosen (by alphabetic order)',
    'most_points_in_word' => 'the maximum achievable amount of points'
  );
  
  public static $targets = array(
    'word_length' => 'if the number N of letters is specified, print "N-letter". Otherwise, print nothing',
    'contains' => 'if "contains" clause is specified, print "that contain XXX". Otherwise, print nothing',
    'starts_with' => 'if "starts_with" clause is specified, print "that end with XXX". Otherwise, print nothing',
    'ends_with' => 'if "ends_with" clause is specified, print "that ends with XXX". Otherwise, print nothing',
    'letters' => 'if "letters" clause is specified, print "that consists of letters XXX". Otherwise, print nothing',
    'singular_word_description' => "Print description for singular matching word. E.g. 'that contains OE and ends with Y' ",
    'plural_word_description' => "Print the description for plural matching words. E.g. 'that contain OE and end with Y' "
  );
  
  
  public static function render_placeholder_list() {
    $out = '<ul>';
    
    foreach ( self::$placeholders as $placeholder => $description ) {
      $out .= '<li><strong>{{' .  $placeholder . '}}</strong> - ' . $description . '</li>';
    }
    
    foreach ( self::$targets as $target => $description ) {
      $out .= '<li><strong>{{' .  $target. '}}</strong> - ' . $description . '</li>';
    }
    
    $out .= '<li><strong>{{word_list_shortcode}}</strong> - shortcode to output the list of words</li>';
    $out .= '<li><strong>{{word_form_shortcode}}</strong> - shortcode to output the search form</li>';
    $out .= '<li><strong>{{link_list_shortcode}}</strong> - shortcode to output the list of links to other pages</li>';
    $out .= '<li><strong>{{v1}}</strong> - shortcode to output the first variable (from the CSV sheet)</li>';
    $out .= '<li><strong>{{v2}}</strong> - shortcode to output the second variable (from the CSV sheet)</li>';
    
    
    $out .= '</ul>';
    
    return $out;
  }
  
  /**
   * Make text contents for a page, specified by page template, and word list
   * 
   * @param array $words
   * @param string $template
   * @param array $target
   */
  public static function generate_preview_page_content( $word_blocks, $template, $target ) {
    
    
    $placeholder_values = self::calculate_placeholder_values( $word_blocks, $target );
    $target_values = self::calculate_target_values( $target );
    
    $out = self::process_placeholders( $template, $placeholder_values, true );
    $out = self::process_targets( $out, $target_values );
    $out = self::process_length_related_part( $out, $target['length'] );
    
    $count_words = 0;
    
    foreach ( $word_blocks as $length => $word_block ) {
      
      $out .=  "<h5>$length letter words</h5>";
      
      foreach ( $word_block as $word ) {
        $out .=  $word['w'] . ' [' . $word['p'] . '] ';
        $count_words++;
        
        if ( $count_words > 1000 ) {
          break;
        }
      }
      
      if ( $count_words > 1000 ) {
        break;
      }
    }
    
    
    return $out;
  }
  
  /**
   * Make text contents for a page, specified by page template, and word list
   * 
   * @param array $word_blocks
   * @param string $template
   * @param array $target
   */
  public static function generate_live_page_content( $word_blocks, $template, $target ) {
    
    
    $placeholder_values = self::calculate_placeholder_values( $word_blocks, $target );
    $target_values = self::calculate_target_values( $target );
    
    $out = self::process_shortcode_placeholders( $template, $target );
    $out = self::process_placeholders( $out, $placeholder_values, false );
    $out = self::process_targets( $out, $target_values );
    $out = self::process_length_related_part( $out, $target['length'] );
    
    return $out;
  }
  
  /**
   * Takes a record from CSV file and returns array for generate_live_page_content()
   * 
   * @param array $csv_line
   */
  public static function prepare_target( $csv_line ) {
    
    $variable_params = self::read_variable_parameters( $csv_line );
    
    $target = array(
      'starts_with' => $csv_line[3],
      'ends_with'   => $csv_line[4],
      'contains'    => $csv_line[5],
      'excludes'    => $csv_line[6],
      'length'      => $csv_line[2],
      'letters'     => $csv_line[7],
      'variable_params' => $variable_params
    );
    
    return $target;
  }
  
  
  public static function process_length_related_part( $content, $target_length ) {
    
   if ( intval($target_length) != 0 ) {
      $start = strpos($content, '[no_length_restrictions]');

      if ($start) {
        $start += strlen('[no_length_restrictions]');

        $end = strpos($content, '[/no_length_restrictions]');

        if ($end > $start) {
          $part_to_remove = substr($content, $start, $end - $start);

          if ($part_to_remove) {
            $content = str_replace('[no_length_restrictions]' . $part_to_remove . '[/no_length_restrictions]', '', $content);
          }
        }
      }
    } else {
      $content = str_replace('[no_length_restrictions]', '', $content);
      $content = str_replace('[/no_length_restrictions]', '', $content);
    }
    
    return $content;
  }
  
  public static function process_shortcode_placeholders( $template, $target ) {
    
    $words_list_shortcode = self::generate_shortcode_for_target( $target, 'scrabble_solver_words_list' ); 
    $links_list_shortcode = self::generate_shortcode_for_target( $target, 'scrabble_solver_links_list' ); 
    $words_form_shortcode = self::generate_shortcode_for_target( $target, 'scrabble_solver_words_form' ); 
    
    $out = str_replace('{{word_list_shortcode}}', $words_list_shortcode, $template );
    $out = str_replace('{{word_form_shortcode}}', $words_form_shortcode, $out );
    $out = str_replace('{{link_list_shortcode}}', $links_list_shortcode, $out );
    
    return $out;
  }
  
  public static function generate_shortcode_for_target( $target, $shortcode_name  ) {
    
    $available_atts = [
      'letters',
      'starts_with',
      'ends_with',
      'contains',
      'excludes',
      'length',
      'last_word',
      'sort'
    ];
    
    $atts = '';
    
    foreach ( $available_atts as $key ) {
      if ( isset($target[ $key ]) && $target[ $key ] != '' ) {
        $atts .= " $key='" .  $target[$key]. "' ";
      }
    }
    $shortcode = "[$shortcode_name $atts ]";
    
    return $shortcode;
  }
  
  public static function process_placeholders( $template, $placeholder_values, $nl_to_br = true ) {
    
    if ( $nl_to_br ) {
      $out = nl2br( $template );
    }
    else {
      $out = $template;
    }
    
    foreach ( $placeholder_values as $placeholder => $value ) {
      $out = str_replace('{{' . $placeholder . '}}', $value, $out );
    }
    
    return $out;
  }
  
  public static function process_targets( $template, $target_values ) {
    
    $out = $template;
    
    foreach ( $target_values as $target => $value ) {
      $out = str_replace('{{' . $target . '}}', $value, $out );
    }
    
    return $out;
  }
  
  public static function calculate_placeholder_values( $word_blocks, $target ) {
    $values = array();
    
    $words = array_merge( ...$word_blocks );
    
    foreach ( self::$placeholders as $placeholder => $description ) {
      $function_name = 'calc_' . $placeholder;
      $value = self::{$function_name}( $words );
      $values[ $placeholder ] = $value;
    }
    
    if ( isset( $target['variable_params'] ) ) {
      foreach ($target['variable_params'] as $key => $value ) {
        $placeholder = 'v' . $key; // e.g. v3, v2
        $values[ $placeholder ] = $value; // take value for the variable from column in CSV sheet
      }
    }
    
    return $values;
  }
  
  protected static function calculate_target_values( $target ) {
    $values = array();
    
    foreach ( self::$targets as $target_name => $description ) {
      $function_name = 'target_' . $target_name;
      $value = self::{$function_name}( $target );
      $values[ $target_name ] = $value;
    }
    
    return $values;
  }
  
  protected static function target_word_length( $target ) {
    
    $out = '';
      
    if ( isset( $target['length']) && intval($target['length']) > 0 ) {
      $out = intval($target['length']) . '-letter';
    }
    
    return $out;
  }
  
  public static function target_singular_word_description( $target ) {
    $description = self::word_description( $target, 'singular' );
    
    if ( strlen( $description) < 4 ) {
      return '';
    }
    
    return 'that ' . $description; 
  }
  
  public static function target_plural_word_description( $target ) {
    $description = self::word_description( $target, 'plural' );
    
    if ( strlen( $description) < 4 ) {
      return '';
    }
    
    return 'that ' . $description; 
  }
  
  public static function word_description( $target, $mode = 'singular' ) {
    
    $out = '';
   
    if ( $mode == 'singular' ) {
      $verbs = [
        'starts_with' => 'starts with',
        'ends_with' => 'ends with',
        'contains' => 'contains',
        'excludes' => 'does not contain',
        'letters' => 'consists of letters',
      ];
    }
    else {
      $verbs = [
        'starts_with' => 'start with',
        'ends_with' => 'end with',
        'contains' => 'contain',
        'excludes' => 'do not contain',
        'letters' => 'can be made from letters',
      ];
    }
    
    $count_clauses = 0;
    
    $clauses = [
      'starts_with',
      'ends_with',
      'contains',
      'excludes',
      'letters'
    ];
    
    foreach ( $clauses as $clause ) {
      if ( isset( $target[$clause] ) && $target[$clause] != '' ) {
        $out .= self::GLUE . $verbs[$clause] . ' ' . strtoupper( $target[$clause] ) . '';
        $count_clauses ++;
      }  
    }
    
    if ( $count_clauses === 1 ) {
       $glues = [ '' ];
    }
    else if ( $count_clauses === 2 ) {
       $glues = [ '', ' and ' ];
    }
    else if ( $count_clauses === 3 ) {
       $glues = [ '', ', ', ' and ' ];
    }
    else if ( $count_clauses === 4 ) {
       $glues = [ '', ', ', ', ', ' and ' ];
    }
    else if ( $count_clauses === 5 ) {
       $glues = [ '', ', ', ', ', ' and ', ' and ' ];
    }
    
    for ( $i = 0; $i < $count_clauses; $i++ ) {
      $out = preg_replace( '/' . self::GLUE . '/', $glues[$i], $out, 1 );
    }
    
    return $out;
  } 
  
  protected static function target_contains( $target ) {
    
    $out = '';
      
    if ( isset( $target['contains']) && $target['contains'] != '' ) {
      $out = 'that contain ' . strtoupper( $target['contains'] );
    }
    
    return $out;
  }
  
  protected static function target_starts_with( $target ) {
    
    $out = '';
      
    if ( isset( $target['starts_with']) && $target['starts_with'] != '' ) {
      $out = 'that starts with ' . strtoupper( $target['starts_with'] );
    }
    
    return $out;
  }
  
  protected static function target_ends_with( $target ) {
    
    $out = '';
      
    if ( isset( $target['ends_with']) && $target['ends_with'] != '' ) {
      $out = 'that ends with ' . strtoupper( $target['ends_with'] );
    }
    
    return $out;
  }
  
  protected static function target_letters( $target ) {
    
    $out = '';
      
    if ( isset( $target['letters']) && $target['letters'] != '' ) {
      $out = 'that has letters ' . strtoupper( $target['letters'] );
    }
    
    return $out;
  }
  
  protected static function calc_number_of_words( $words ) {
    $result = count( $words );
    
    if ( $result == self::MAX_SEARCH_RESULTS ) {
      $result = "several thousands";
    }
    return $result;
  }
  
  protected static function calc_longest_word( $words ) {
    $result = '';
    
    $max_length = 0;
    foreach ( $words as $word ) {
      if ( strlen($word['w']) > $max_length ) {
        $max_length = strlen($word['w']);
        $result = $word['w'];
      }
    }
    
    return $result;
  }
  
  protected static function calc_shortest_word( $words ) {
    $result = '';
    
    $min_length = 100;
    foreach ( $words as $word ) {
      if ( strlen($word['w']) < $min_length ) {
        $min_length = strlen($word['w']);
        $result = $word['w'];
      }
    }
    
    return $result;
  }
  
  protected static function calc_word_with_most_points( $words ) {
    $result = '';
    
    $max_points = 0;
    foreach ( $words as $word ) {
      if ( $word['p'] > $max_points ) {
        $max_points = $word['p'];
        $result = $word['w'];
      }
    }
    
    return $result;
  }
  
  protected static function calc_most_points_in_word( $words ) {
    $result = '';
    
    $max_points = 0;
    foreach ( $words as $word ) {
      if ( $word['p'] > $max_points ) {
        $max_points = $word['p'];
        $result = $word['p'];
      }
    }
    
    return $result;
  }
}
