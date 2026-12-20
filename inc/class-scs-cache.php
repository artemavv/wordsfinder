<?php


class Scs_Cache extends Scs_Core {
  
  
  public static function save( array $results, $sorted_letters = '', $starts_with = '', $ends_with = '', $contains = '', $exclude = '', $length = 0) {
    global $wpdb;
    
    $tablename_cache = $wpdb->prefix . self::TABLE_CACHE;
    
    $list = array_merge( ...$results  ); 
    
    uasort( $list, 'scrabble_sort_a_z' );
    $words = array();
    
    foreach ( $list as $word ) {
      $words[] = array(
        'w' => $word['w'],
        'p' => $word['p']
      );
    }
    
    // make a single string out of all query parameters. This makes cache searches easier and safer.
    $search_query = implode( '||', [ $sorted_letters, $starts_with, $ends_with, $contains, $exclude, $length ] );
    
    // check if this query is already saved in the DB
    $row = self::search($sorted_letters, $starts_with, $ends_with, $contains, $exclude, $length);
    
    // be aware that "results" column contains JSON encoded data.
    $json_words = json_encode( $words );
    
    if ( $row ) { // need to update existing row
      
      $sql = $wpdb->prepare( "UPDATE $tablename_cache SET results = %s WHERE query = %s LIMIT 1", 
        array( $json_words, $search_query )
      ); 
        
      $wpdb->query( $sql );
    }
    else {

      $sql = $wpdb->prepare( "INSERT INTO $tablename_cache "
        . "( id, query, sorted_letters, starts_with,  ends_with, contains, exclude, length, results ) "
        . "VALUES ( NULL, %s, %s, %s, %s, %s, %s, %d, %s )", 
        array( $search_query, $sorted_letters, $starts_with, $ends_with, $contains, $exclude, intval($length), $json_words ) 
      );

      $wpdb->query( $sql );
    }
    
  }
  
  
  public static function search( $sorted_letters, $starts_with = '', $ends_with = '', $contains = '', $exclude = '', $length = 0 ) {
    global $wpdb;
    
    $result = false;
    
    $tablename_cache = $wpdb->prefix . self::TABLE_CACHE;
    
    // see Scs_Cache::save()
    $search_query = implode( '||', [ $sorted_letters, $starts_with, $ends_with, $contains, $exclude, $length ] );
    
    $sql = $wpdb->prepare( "SELECT results FROM $tablename_cache AS c WHERE query = %s  LIMIT 1", array( $search_query ) );
    
    $row = $wpdb->get_row( $sql, ARRAY_A );
    
    if ( $row ) {
      $result = json_decode($row['results'], true );
    }
      
    return $result;
  }
  
  /**
   * Depreacated.
   */
  public static function load_advanced( $letters, $starts_with = '', $ends_with = '', $contains = '', $exclude = '', $length = 0 ) {
    global $wpdb;
    
    $result = false;
    
    $tablename_cache = $wpdb->prefix . self::TABLE_CACHE;
    
    $sql = "SELECT * FROM $tablename_cache AS c WHERE 1";
    
    $letters_clause = ''; 
    $start_clause = '';
    $end_clause = '';
    $contains_clause = '';
    $exclude_clause = '';
    $length_clause = '';
    $limit = ' LIMIT 1 ';
    
    if ( $letters ) {
      $letters_clause = ' AND c.`letters` = "' . $letters . '" ';
    }
    
     if ( $starts_with ) {
      $start_clause = ' AND c.`starts_with` = "' . $starts_with . '" ';
    }
      
    if ( $ends_with ) {
      $end_clause = ' AND c.`ends_with` = "' . $ends_with . '" ';
    }
    
    if ( $contains ) {
      $contains_clause = ' AND c.`contains` = "' . $contains . '" ';
    }
    
    if ( $exclude ) {
      $exclude_clause = ' AND c.`exclude` = "' . $exclude . '" ';
    }
    
    if ( $length ) {
      $length_clause = ' AND c.`length` = "' . $length . '" ';
    }
    
    $additional_clauses = $letters_clause . $start_clause . $end_clause . $contains_clause . $exclude_clause . $length_clause . $limit;
    
    $row = $wpdb->get_row( $sql . $additional_clauses, ARRAY_A );
    
    if ( $row ) {
      $result = json_decode($row['results'], true );
    }
    
    return $result;
  }
  
  public static function load( $letters ) {
    global $wpdb;
    
    $tablename_cache = $wpdb->prefix . self::TABLE_CACHE;
    
    $sql = $wpdb->prepare( "SELECT * FROM $tablename_cache WHERE sorted_letters = %s", array( $letters ) );

    $rows = $wpdb->get_results( $sql, ARRAY_A );
    
    return $rows;
  }
}
