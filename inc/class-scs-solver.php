<?php

class Scs_Solver extends Scs_Core {
  
  
  private static $alias = 'words';
  
  /**
   * Returns words grouped by length:
   * 
   * array(
   *  5 => [ all 5 letters matching words ],
   *  4 => [ all 4 letters matching words ],
   *  ...and so on
   * )
   * 
   * @param string $letters
   * @param string $starts_with
   * @param string $end_with
   * @param int $length
   */
  public static function search( $letters, $starts_with = '', $ends_with = '', $contains = '', $exclude = '', $target_length = 0, $mode = 'scrabble' ) {
    
    global $wpdb;
    
    $table_alias = self::$alias;
    $queries = array();
        
    if ( $mode == self::M_SCRABBLE ) {
        $queries = $letters ? 
          self::prepare_scrabble_queries_to_search_with_letters( $letters, $target_length )
          : 
          self::prepare_queries_to_search_without_letters( $target_length );
    }
    else if ( $mode == self::M_WORDLE ) {
      
      $queries = $letters ? 
          self::prepare_wordle_queries_to_search_with_letters( $letters, $target_length )
          : 
          self::prepare_queries_to_search_without_letters( $target_length );
    }
    else if ( $mode == self::M_BOTH ) {
      $scrabble_queries = $letters ? 
          self::prepare_scrabble_queries_to_search_with_letters( $letters, $target_length )
          : 
          self::prepare_queries_to_search_without_letters( $target_length );
      
      $wordle_queries = $letters ? 
          self::prepare_wordle_queries_to_search_with_letters( $letters, $target_length )
          : 
          array(); // no need to generate separate batch of wordle queries because they will be the same as scrabble queries (for the case without letters)
      
      $queries = array_merge( $scrabble_queries, $wordle_queries );
    }
    
    $start_clause = '';
    $end_clause = '';
    $contains_clause = '';
    $exclude_clause = '';
    
    if ( $starts_with ) {
      $start_clause = ' AND ' . $table_alias . '.`word` LIKE "' . $starts_with . '%" ';
    }
      
    if ( $ends_with ) {
      $end_clause = ' AND ' . $table_alias . '.`word` LIKE "%' . $ends_with . '" ';
    }
    
    if ( $contains ) {
      $contains_clause = ' AND ' . $table_alias . '.`word` LIKE "%' . $contains . '%" ';
    }
    
    if ( $exclude ) {
      $exclude_clause = ' AND ' . $table_alias . '.`word` NOT LIKE "%' . $exclude . '%" ';
    }
    
    $additional_clauses = $start_clause . $end_clause . $contains_clause . $exclude_clause;
    
    //echo('TT:<pre>' . print_r($queries, 1) . '</pre>' );
    $rows = array();
    
    if (true ) { // ( $additional_clauses != '' || $letters != '' ) { // safeguard to prevent excess number of matching results
      
      $current_limit = self::MAX_SEARCH_RESULTS; // second safeguard to prevent excess number of matching results

      foreach ( $queries as $length => $query ) {

        $query_sql = $query . $additional_clauses . ' ORDER BY ' . $table_alias . '.`word` LIMIT ' . $current_limit; 

        // each row contains words grouped by length
        $rows[ $length ] = $wpdb->get_results($query_sql, ARRAY_A);

        // remove empty sets
        if ( count( $rows[ $length ]) == 0 ) {
          unset( $rows[ $length ] );
        }
        else { // update remaining limit for result
          $current_limit -= count( $rows[ $length ] ) ;
        }
      }
    }
    
    // no words found
    if ( count( $rows ) == 0 ) {
      return false;
    }
    
    // special case
    if ( count( $rows ) == 1 ) {
      $rows = self::group_words_by_length( array_pop( $rows ) );
    }

    // for "Both" mode, make sure that each row has words with correct length, and there are no duplicate words
    if ( $mode == self::M_BOTH ) {
      $rows = self::ensure_proper_grouping( $rows );
    }
    
    return $rows;
  }
  
  /**
   * Input array $rows contains several arrays of P-words.
   * 
   * Each P-word is array with two values: the word itself, and its number of points.
   * Example input: 
   * 
   * [
   *  [ ['BOAT',6], ['MOAT',5], ['GOAT',7] ],
   *  [ ['BOATS',7], ['MOATS',6], ['STRANGERS',11] ] 
   * ]
   * 
   * 
   * The goal of this function is to produce array where each sub-array has P-words with correct length, and there are no duplicate words.
   * 
   * Example output: 
   * 
   * [
   *  3 => ['BOT',5], ['RAT',5], ['GOT',5] ],
   *  4 => ['TEAR',6], ['RATE',5], ['TIER',5] ],
   *  5 => ['STARE',7], ['IRATE',7], ['START',7] ], 
   * ]
   * 
   * @param array $rows
   */
  public static function ensure_proper_grouping( array $rows ) {
    
    $out = array();
    
    foreach ( $rows as $row ) {
      
      // each P-word is array with keys 'w' and 'p':  [ 'w' => LOAM 'p' => 6 ]
      foreach ( $row as $pword ) { 
        
        $found_duplicate_word = false;
        $word_length = strlen($pword['w']);
        
        if ( ! isset( $out[$word_length] ) ) {
          $out[$word_length] = array();
        }
        
        foreach ( $out[$word_length] as $existing_word ) {
          if ( $existing_word['w'] == $pword['w'] ) {
            $found_duplicate_word = true;
            break; // skip duplicate words
          }
        }
        
        if ( ! $found_duplicate_word ) {
          $out[$word_length][] = $pword;
        }
      }
    }
    
    krsort($out);
    
    return $out;
  }
  
  public static function prepare_queries_to_search_without_letters( $target_length, $table_alias = 'words' ) {
    
    global $wpdb;
    $table_name = $wpdb->prefix . self::TABLE_WORDS;
    $table_columns = self::prepare_columns_list();
    
    
    $query = "SELECT $table_columns "
        . " FROM `$table_name` AS $table_alias "
        . " WHERE 1";
    
    if ( $target_length ) {
      $query .= " AND $table_alias.`length` = $target_length ";
    }
    
    $queries = array(
      $target_length => $query
    );  
        
    return $queries;
  }
  
  private static function common_words_column() {
    $table_alias = self::$alias;
    
    // Old version: can deduce common words only when provided with $target_length, which is not always the case.
    // return "IF($table_alias.`frequency` > " . self::get_common_words_frequency( $target_length ) . ", 1, 0) ";
    
    // New version: use individual word lengths and compare it to word's frequency
    // numbers 17 and 5.7 chosen manually to match old frequency rankings -- see get_common_words_frequency()
    return "IF( LOG( 17 - $table_alias.length, $table_alias.`frequency` + 2 ) > 5.7, 1,0 ) ";
  }

  private static function prepare_columns_list() {
    $table_alias = self::$alias;
    $frequency_column = self::common_words_column();
      
    return " $table_alias.word as `w`,"
      . " $table_alias.points as `p`,"
      . " $table_alias.frequency as `f`, "
      . " $frequency_column as `c` ";
   }

  // Deprecated, no longer in use. Left there for reference.
  private static function get_common_words_frequency( $target_length ) {
      $thresholds = [
        1 => 10000000,     
        2 => 10000000,     
        3 => 5000000,     
        4 => 2000000,     
        5 => 500000,      
        6 => 200000,      
        7 => 100000,      
        8 => 50000,       
        9 => 25000,       
        10 => 10000,      
        11 => 5000,       
        12 => 2500,       
        13 => 1000,       
        14 => 500,        
        15 => 250         
    ];

    return $thresholds[$target_length] ?? 5000;
  }
  
  /**
   * Prepares SQL queries to find all words that have ONLY specified letters in them (all specified letters, or some subset of these letters).
   * If a word has any letter not included in $letters, SQL queries will skip that word. With exception when $letters contain self::WILDCARD
   * 
   * If $target_length is zero, then queries will search for words with any number of letters.
   * If $target_length > 0, then then queries will search for words with target number of letters.
   * 
   * @global object $wpdb
   * @param string $letters
   * @param integer $target_length
   * @return array
   */
  public static function prepare_scrabble_queries_to_search_with_letters( $letters, $target_length ) {
    
    global $wpdb;
    $table_name = $wpdb->prefix . self::TABLE_WORDS;
    $table_alias = self::$alias;
    
    
    $length = strlen( $letters );
    
    $wildcard_count = substr_count( $letters, self::WILDCARD );

    $queries = array();

    if ( $wildcard_count == 0 ) {
      $variants = self::sort_variants_by_length( self::generate_variants_for_each_length( $letters ), $length );
    }
    elseif ( $wildcard_count == 1 || $wildcard_count == 2 ) {
      
      $base_variants = array_unique( self::generate_variants_with_wildcards( $letters, $wildcard_count ) );
      $mixed_variants = array();

      foreach ( $base_variants as $base_variant ) {
        $mixed_variants = array_merge( $mixed_variants, self::generate_variants_for_each_length( $base_variant ) );
      }

      $variants = self::sort_variants_by_length( $mixed_variants, $length );
    }
    
    foreach ( $variants as $length => $strings ) {
      if ( ( ! $target_length ) || ( $target_length > 0 && $target_length == $length ) )  {          
        
        $table_columns = self::prepare_columns_list();
        
        $choice = "'" . implode( "','" , $strings ) . "'";
        $queries[$length] = "SELECT $table_columns "
          . " FROM `$table_name` AS $table_alias "
          . " WHERE $table_alias.`length` = $length"
          . " AND $table_alias.`sorted_letters` IN (" . $choice . ")";
      }
    }
        
    return $queries;
  }
  
  public static function prepare_wordle_condition_for_sorted_letters( $letters ) {
    
    $table_alias = self::$alias;
    
    // $letters string should have no wildcards "?"
    $sorted_letters_array = str_split( self::sort_letters($letters ) );
    
    $like = '%' . implode('%', $sorted_letters_array ) . '%';
    
    $condition = " $table_alias.`sorted_letters` LIKE \"" . $like  . "\" ";
    
    return $condition;
  }
  
  /**
   * Prepares SQL queries to find words that have ALL specified letters in them (in any order), along with some other letters.
   * 
   * If $target_length is zero, then queries will search for words with any number of letters.
   * If $target_length > 0, then then queries will search for words with target number of letters.
   *
   * @global object $wpdb
   * @param string $letters
   * @param integer $target_length
   * @return array
   */
  public static function prepare_wordle_queries_to_search_with_letters( $letters, $target_length ) {
    
    global $wpdb;
    $table_name = $wpdb->prefix . self::TABLE_WORDS;
    $table_alias = self::$alias;
    $table_columns = self::prepare_columns_list();
    $letters = str_replace( self::WILDCARD, '',  $letters );
    
    
    if ( strlen( $letters ) > 7 ) { // limit max number of letters to 7 
      $letters = substr( $letters, 0, 7 );
    }
    

    $sorted_letter_condition = self::prepare_wordle_condition_for_sorted_letters( $letters );
    
    $letters = str_split( $letters );
    
    $queries = array();
    $clauses = array();    
    $permutations = self::generate_letter_permutations( $letters );
    
    foreach ( $permutations as $letter_array ) {
      $clauses[] = ' '. $table_alias. '.`word` LIKE "%' . implode( '%', $letter_array ). '%" '; 
    }
    
    $clauses = array_unique( $clauses );
    
    
    $all_word_clauses = implode( "OR" , $clauses );
    
    if ( $target_length == 0 ) {
      $queries[] = "SELECT $table_columns FROM `{$table_name}` AS $table_alias WHERE ( $sorted_letter_condition ) AND ( $all_word_clauses )";
    }
    else {
      $queries[] = "SELECT $table_columns FROM `{$table_name}` AS $table_alias WHERE ( $sorted_letter_condition ) AND $table_alias.`length` = $target_length AND ( $all_word_clauses )";
    }
    
    return $queries;
  }
  
  
  public static function generate_variants_with_wildcards( $letters, $wildcard_count ) {
    
    $variants = array();
    $base_letters = str_replace( self::WILDCARD, '', $letters);
    
    if ( $wildcard_count == 1 ) {
      foreach ( self::$alphabet as $letter ) {
        $variants[] = self::sort_letters( $base_letters . $letter );
      }  
    }
    else if ( $wildcard_count == 2 ) {
      foreach ( self::$alphabet as $letter_1 ) {
        foreach ( self::$alphabet as $letter_2 ) {
          $variants[] = self::sort_letters( $base_letters . $letter_1 . $letter_2 );
        }
      }
    }
    
    return $variants;
  }
  
  public static function sort_variants_by_length( $all_variants, $length ) {
    
    $variants_by_length = array();
    
    for ( $i = $length; $i > 1; $i-- ) {
      
      $variants_by_length[$i] = array();
      
      foreach ( $all_variants as $variant ) {
        if ( strlen( $variant ) == $i ) {
          $variants_by_length[$i][] = $variant;
        }
      }
      
      $variants_by_length[$i] = array_unique( $variants_by_length[$i] );
    }
    
    return $variants_by_length;
  }
  
  
  public static function group_words_by_length( $all_words ) {
    
    $words_by_length = array();
    
    foreach( $all_words as $word ) {
      
      $length = strlen($word['w']);
      
      if ( ! isset( $words_by_length[ $length ] ) ) {
        $words_by_length[ $length ] = array();
      }
      
      $words_by_length[ $length ][] = $word;
      
    }
    
    krsort($words_by_length);
    
    return $words_by_length;
  }
  
  /**
   * From the given letters, generates all possible strings that have all of given letters
   * 
   * E.g. for letters ABCD it will generate:
   * 
   * ABCD, BCDA, BACD, BDAC, CADB, DBAC, DBCA, ADCB, and so on.
   * 
   * For the ABCD, input must be array('A','B','C','D');
   * 
   * @param array $letters
   * @return array
   */
  public static function generate_letter_permutations( array $letters ) {
    
    if ( count( $letters ) < 2 ) { // no possible permutations
      return array( $letters );
    }
    
    $variants = array();
    
    if ( count( $letters ) == 2 ) { 
      
      // only two possible permutations, we can return them at once
      return array(
          array( $letters[0], $letters[1] ),
          array( $letters[1], $letters[0] )
      );
    }
    
    foreach ( $letters as $letter ) {
      
      //echo('REMOVE:<pre>' . print_r( $letter, 1) . '</pre>' );
      $sub_array = self::remove_single_letter( $letters, $letter ); // get the full set of letters but without the current letter
      
      ///echo('SUB1:<pre>' . print_r($sub_array, 1) . '</pre>' );
      $sub_variants = self::generate_letter_permutations( $sub_array );
      
      //echo('$sub_variants:<pre>' . print_r($sub_variants, 1) . '</pre>' );
      
      foreach ( $sub_variants as $variant_without_1letter ) {
        $variants[] = array_merge( array($letter), $variant_without_1letter );
      }
    }
    
    return $variants;
  }
  
  /**
   * Removes from array a single value if it is equal to the specified letter
   * 
   * @param array $arr
   * @param string $letter
   * @return array
   */
  public static function remove_single_letter( array $arr, $letter ) {
  
    foreach ( $arr as $key => $value ) {
      if ( $value === $letter ) {
        
        unset( $arr[$key]);
        
        return array_values($arr); // make sure array keys start from 0
      }
    }
    
    return $arr;
  }
  
  /**
   * From the given letters, generates all possible strings that have some subset of those letters
   * 
   * E.g. for letters ABCD it will generate:
   * 
   * ABCD, ABC, BCD, ACD, ABD, AB, AC, AD, BC, BD, A, B, C, D. 
   * 
   * @param string $letters
   * @return array
   */
  public static function generate_variants_for_each_length( $letters ) {
    
    $length = strlen( $letters );
    $sorted_letters = self::sort_letters( $letters );
    
    $all_variants = array(
      $sorted_letters // this is the only available variant for the full length.
    );
    
    // to generate variants for (length-1), we create all variations of $sorted_letters with one letter removed.
    // to generate variants for (length-2), we create all variations of $sorted_letters with two letters removed.
    // and so on.
    
    for ( $i = $length - 1; $i > 1; $i-- ) {     
      $all_variants = array_merge( $all_variants, self::generate_variants_for_given_length( $all_variants, $i) );
    }
  
    return $all_variants;
  }
  
  public static function sort_letters( $letters, $remove_wildcards = true ) {
    
    if ( ! $letters ) {
      return '';
    }
    
    if ( $remove_wildcards ) {
      $str_array = str_split( strtoupper( str_replace( '?', '', $letters ) ) );
    }
    else {
      $str_array = str_split( strtoupper( $letters ) );
    }
    
    sort($str_array);
    
    $sorted_letters = implode( '', $str_array);
    
    return $sorted_letters;
  }
  
  
  public static function generate_variants_for_given_length( $variants, $target_length ) {
    $results = array();
    foreach ( $variants as $variant ) {
      if ( strlen($variant) == $target_length + 1 ) {
        $results = array_unique( array_merge( $results, self::generate_variants_without_one_letter($variant) ) );
      }
    }
    
    return $results;
  }
  
  public static function generate_variants_without_one_letter( $variant ) {
    $results = array();
    $length = strlen( $variant );
    for ( $i = 0; $i < $length; $i++ ) {
      $results[] = self::remove_nth_letter($variant, $i);
    }
    
    return $results;
  }
  
  public static function remove_nth_letter( $string, $position ) {
  
    $start = ( $position > 0 ) ? substr( $string, 0, $position ) : '';

    $end = substr( $string, $position + 1 );

    return $start . $end;
  }
  
}

