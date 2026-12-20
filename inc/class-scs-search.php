<?php

if ( ! defined( 'ABSPATH' ) ) {
  exit; // no direct access
}


class Scs_Search_Factory {
  
  const SORT_AZ = 'A_Z';
  const SORT_ZA = 'Z_A';
  const SORT_POINTS = 'P';
  
  private $letters;
  private $ends_with;
  private $starts_with;
  private $contains;
  private $exclude;
  private $length;
  private $search_mode;
  private $last_word;
  private $sort = self::SORT_AZ;
  
  private $results;
  
  private $costs = array(
    'a' => 1,
    'b' => 3,
    'c' => 3,
    'd' => 2,
    'e' => 1,
    'f' => 4,
    'g' => 2,
    'h' => 4,
    'i' => 1,
    'j' => 8,
    'k' => 5,
    'l' => 1,
    'm' => 3,
    'n' => 1,
    'o' => 1,
    'p' => 3,
    'q' => 10,
    'r' => 1,
    's' => 1,
    't' => 1,
    'u' => 1,
    'v' => 4,
    'w' => 4,
    'x' => 8,
    'y' => 4,
    'z' => 10,
  );
  
  public function __construct () {
    
  }
  
  public function set_letters( $letters ) {
    $this->letters = $letters;
  }
  
  public function set_ends_with( $end ) {
    
    $this->add_letters_if_missing( $end );
    $this->ends_with = $end;
  }
  
  public function set_starts_with( $start ) {
    $this->add_letters_if_missing( $start );
    $this->starts_with = $start;
  }
  
  public function set_length( $length ) {
    $this->length = intval($length);
  }
  
  public function set_contains( $contains ) {
    $this->add_letters( $contains );
    $this->contains = $contains;
  }
  
  public function set_exclude( $exclude) {
    $this->exclude = $exclude;
  }
  
  public function set_sort( $order ) {
    $this->sort = $order;
  }
  
  public function set_mode( $mode ) {
    $this->search_mode = $mode; // scrabble, wordle, or both
  }
  
  public function set_last_word( $word ) {
    $this->last_word = $word;
  }
  
  public function add_letters_if_missing( $extra ) {
    if ( $this->letters != '' ) {
      $available_letters = array_unique( str_split( $this->letters ));
      
      $extra_letters = str_split( $extra );

      foreach ( $extra_letters as $letter ) {
        $found_key = array_search($letter, $available_letters );       

        if ( $found_key ) {
          unset($available_letters[$found_key]);
        }
        else {
          $this->letters .= $letter;
        }
      }
    }
  }
  
  public function add_letters( $extra ) {
    if ( $this->letters != '' ) {
      $this->letters .= $extra;
    }
  }
  
  public function run_search_with_cache() {
    
    $sorted_letters = Scs_Solver::sort_letters( $this->letters, false );
    
    
    // this is disabled until we fix the cache
    $word_list = false; //Scs_Cache::search( $sorted_letters, $this->starts_with, $this->ends_with, $this->contains, $this->exclude, $this->length ); 
    
    if ( $word_list !== false ) {
      usort( $word_list, 'scrabble_sort_a_z' );
      $this->results = $this->prepare_blocks( $word_list ); 
    }
    else {
      
      $this->results = Scs_Solver::search( $this->letters, $this->starts_with, $this->ends_with, $this->contains, $this->exclude, $this->length, $this->search_mode);

      if ( ! is_array( $this->results ) ) { 
        $this->results = array();
      }
      
      /* TODO: fix the cache
      Scs_Cache::save( 
        $this->results, 
        $sorted_letters,
        $this->starts_with,
        $this->ends_with,
        $this->contains,
        $this->exclude,
        $this->length
      ); */
    }
  }
  
  /**
   * Sorts a heap of words into separate "blocks" of words. 
   * 
   * Each block contains words of a specific length.
   * 
   * Returns array of blocks: array( $word_length => $block )
   * 
   * @param array $words
   * @return array
   */
  public function prepare_blocks( $words ) {
    
    
    $blocks = array();
    
    foreach ( $words as $word ) {
      $length = strlen( $word['w'] );
      if ( ! isset( $blocks[$length] ) ) {
        $blocks[$length] = array();
      }
      $blocks[$length][] = $word;
    }
    
    krsort($blocks);
    
    return $blocks;
  }
  
  public function has_results() {
    return is_array( $this->results ) && count( $this->results );
  }
  
  public function get_results() {
    return $this->results;
  }
  
  public function get_found_words_count() {
    return $this->count;
  }
  
  private function calculate_points( $words ) {
    
    $results = array();
    
    foreach ( $words as $word ) {
      
      $points = $this->calculate_single_word($word);
      
      $results[ $word ] = $points;
    }
    
    return $results;
  }
  
  public function calculate_single_word( $word ) {
    
    $length = strlen( $word );
    
    for ($i = 0; $i < $length; $i++){
      
      $letter = strtolower($word[$i]);
      
      $amount = $this->costs[ $letter ] ?? 0;
      
      $points += $amount;
      
    }
    
    return $points;
  }
  /*
  private function runSort() {
    switch ($this->sort) {
      case self::SORT_POINTS:
        $this->results;
      break;
      case self::SORT_ZA:
        
      break;
      case self::SORT_AZ:
      default:
      
    }
  }
   * 
   */
}