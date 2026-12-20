<?php

if ( ! defined( 'ABSPATH' ) ) {
  exit; // no direct access
}


/**
 * Basic class that contains common functions,
 * such as:
 * - installation / deinstallation
 * - meta & options management,
 * - adding pages to menu
 * etc
 */
class Scs_Plugin extends Scs_Core {
	
	const CHECK_RESULT_OK = 'ok';
  
  const EXPECTED_COLUMNS_IN_CSV_FILE = 8;
  
  const SCRABBLE_PAGES_AUTHOR_ID = 2;
  // cases and errors when uploading a CSV file
  
  const NO_FILE_UPLOADED = -1;
  const NO_VALID_UPLOAD = -2;
  const NO_VALID_COLUMN_COUNT = -3;
  const NO_VALID_FILE_CONTENTS = -4;
  const NO_VALID_READ = -5;
  

  private $target;
  private $word_count;
  private $end_of_list;
  private $last_word;
  
	public function __construct( $plugin_root ) {

		$this->plugin_root = $plugin_root;

		add_action( 'plugins_loaded', array( $this, 'initialize'), 10 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_styles_and_scripts' ) );
    
    if (is_admin()) {
      add_action('admin_enqueue_scripts', array($this, 'register_admin_styles_and_scripts'));
    }
    
		add_action( 'admin_menu', array( $this, 'add_page_to_menu' ) );
    
    // add_action( 'wp_ajax_nopriv_solver_get_more_words', array( $this, 'ajax_get_more_words' ) );
    // add_action( 'wp_ajax_solver_get_more_words', array( $this, 'ajax_get_more_words' ) );
	}

	public function add_page_to_menu() {
		add_management_page(
			__( 'Generate WordsFinder pages' ),          // page title.
			__( 'Generate WordsFinder pages' ),          // menu title.
			'manage_options',
			'scs-generate-pages',			                // menu slug.
			array( $this, 'render_generator_page' )   // callback.
		);
    
    add_management_page(
			__( 'Internal linking' ),          // page title.
			__( 'Internal linking' ),          // menu title.
			'manage_options',
			'scs-linking',			                // menu slug.
			array( $this, 'render_linking_page' )   // callback.
		);
	}
  
	public function initialize() {
		$this->register_shortcodes();
		self::load_options();
	}

	/* Add database tables and options on plugin activate */
	public static function install() {
		self::install_database_tables();
		self::install_plugin_options();
	}

	public static function install_database_tables() {
		global $wpdb;
		require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

		$charset_collate = $wpdb->get_charset_collate();

		$tablename_words = $wpdb->prefix . self::TABLE_WORDS;

		$sql_create_table_words = "CREATE TABLE $tablename_words (
			`id` int NOT NULL AUTO_INCREMENT,
      `word` varchar(255) NOT NULL,
      `points` int NOT NULL,
      `length` int NOT NULL,
      `sorted_letters` varchar(255) NOT NULL,
      `frequency` bigint unsigned NOT NULL DEFAULT 0,
      PRIMARY KEY  (id),
      INDEX length_index (length),
      INDEX sorted_letters_index (sorted_letters)
		) $charset_collate;";

		dbDelta( $sql_create_table_words );

    $tablename_cache = $wpdb->prefix . self::TABLE_CACHE;
    
		$sql_create_table_cache = "CREATE TABLE $tablename_cache (
      `id` int NOT NULL AUTO_INCREMENT,
      `sorted_letters` varchar(255) NOT NULL,
      `starts_with` varchar(255) NOT NULL,
      `ends_with` varchar(255) NOT NULL,
      `contains` varchar(255) NOT NULL,
      `exclude` varchar(255) NOT NULL,
      `length` integer NOT NULL,
      `results` LONGTEXT NOT NULL,
      PRIMARY KEY  (id),
      INDEX sorted_letters_index (sorted_letters)
		) $charset_collate;";

		dbDelta( $sql_create_table_cache );
	}
	
	public static function install_plugin_options() {
		add_option( 'scs_options', self::$default_option_values );
	}
	
  public function register_admin_styles_and_scripts() {
    wp_enqueue_style( 'scs-admin', plugins_url('/css/scs-admin.css', $this->plugin_root), array(), SCS_VERSION );
  }
  
	public function register_styles_and_scripts() {
		
		wp_enqueue_script( 'scs-front-js', plugins_url('/js/scs-front.js', $this->plugin_root), array( 'jquery' ), SCS_VERSION, true );
		wp_localize_script( 'scs-front-js', 'scs_settings', array(
			'ajax_url'			=> admin_url( 'admin-ajax.php' ),
		) );
		
		// add file modification time to the version, so browsers do not use outdated cached styles
		$css_version = SCS_VERSION . '.' . filemtime( dirname( $this->plugin_root ) . '/css/scs-front.css' );
		wp_enqueue_style( 'scs-front', plugins_url('/css/scs-front.css', $this->plugin_root), array(), $css_version );

	}
  
  
	
	public function register_shortcodes() {
		add_shortcode( 'scrabble_solver_words_list', array( 'Scs_Frontend', 'render_words_list' ) );
		add_shortcode( 'scrabble_solver_words_form', array( 'Scs_Frontend', 'render_words_form' ) );
    add_shortcode( 'scrabble_solver_links_list', array( 'Scs_Frontend', 'render_links_list' ) );
	}

  public function get_cached_csv_data() {
    return get_option( 'scs_cached_csv_file_parsed', "" );
  }


  public function get_cached_csv_filename() {
    return get_option( 'scs_cached_csv_file_name', "" );
  }
  
  public function cache_csv_data( $csv_data, $file_name ) {
    update_option( 'scs_cached_csv_file_parsed', $csv_data );
    update_option( 'scs_cached_csv_file_name', $file_name );
  }
  
  public function do_action() {
    
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'Sorry, you are not allowed to do this.' ) );
    }
    
    check_admin_referer( 'scs_generate_pages', 'scs_nonce' ); // protection from forged requests
    
    $out = '';
    
    if ( isset($_POST['scs-template'] ) ) {
      $stored_options = get_option( 'scs_options', array() );
      
      $stored_options['default_template'] = $_POST['scs-template'];
      $stored_options['parent_for_generated_pages'] = intval( $_POST['scs-parent-page-id'] ?? 0 );
      $stored_options['author_id_for_generated_pages'] = intval( $_POST['scs-author-user-id'] ?? 0 );
      $stored_options['page_with_search_form'] = intval( $_POST['scs-search-page-id'] ?? 0 );
      $stored_options['page_gp_sidebar'] = sanitize_key( $_POST['scs-sidebar'] ?? '0' );
      
      update_option( 'scs_options', $stored_options );
    }
    
    
    switch ( $_POST['scs-button'] ) {
      case self::ACTION_PREVIEW:
        
        $template = wp_unslash( $_POST['scs-template'] );
        
        $out .= $this->generate_preview( $template );
    
        break;
      case self::ACTION_CALCULATE:
        
        $csv_data = $this->read_uploaded_csv( "scs-csv-file" );
    
        if ( $csv_data === self::NO_FILE_UPLOADED ) {
          $csv_data = $this->get_cached_csv_data();

          if ( $csv_data ) {
            $out .= '<h3 style="color:teal" >Notice: Using the cached version of CSV file </h3>';
          }
          else {
            $out .= '<h3 style="color:red" >Notice: No CSV file uploaded.</h3>';
          }
        }
        
        $out .= $this->calculate_page_results( $csv_data );
        break;
			case self::ACTION_GENERATE :
        
        $template = $_POST['scs-template'];
        
        $csv_data = $this->read_uploaded_csv( "scs-csv-file" );
    
        if ( $csv_data === self::NO_FILE_UPLOADED ) {
          $csv_data = $this->get_cached_csv_data();

          if ( $csv_data ) {
            $out .= '<h3 style="color:teal" >Notice: Using the cached version of CSV file </h3>';
          }
          else {
            $out .= '<h3 style="color:red" >Notice: No CSV file uploaded.</h3>';
          }
        }
        
        $settings = array(
          'parent_page_id'   => intval( $_POST['scs-parent-page-id'] ?? 0 ),
          'amount'        => intval( $_POST['scs-page-amount'] ?? 0 ),
          'author_id'     => intval( $_POST['scs-author-user-id'] ?? 0 ),
          'sidebar'       => sanitize_key( $_POST['scs-sidebar'] ?? '0' )
        );
        
				$out .= $this->generate_actual_pages( $template, $csv_data, $settings );

				break;
			case self::ACTION_DELETE :

        $parent_page_id = intval( $_POST['scs-delete-parent-page-id'] ?? 0 );
				$out .= $this->delete_pages( self::$option_values['author_id_for_generated_pages'], $parent_page_id );

				break;
      case self::ACTION_SAVE_OPTIONS :
        
        $out .= '<h3 style="color:teal" >Settings saved.</h3>';
        break;
		}
    
    return $out;
  }
  
  public function do_linking_action() {
    
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'Sorry, you are not allowed to do this.' ) );
    }
    
    check_admin_referer( 'scs_internal_linking', 'scs_nonce' ); // protection from forged requests
    
    $out = '';
    
    switch ( $_POST['scs-button'] ) {
			case self::ACTION_UPDATE_PAGES :

				break;
      case self::ACTION_SAVE_LINKING:
        $stored_options = get_option( 'scs_options', array() );
        
        $stored_options['tier_1_urls'] = $_POST['tier_1_urls'];
        $stored_options['tier_2_urls'] = $_POST['tier_2_urls'];
        $stored_options['tier_3_urls'] = $_POST['tier_3_urls'];
        
        $stored_options['tier_1_rate'] = intval($_POST['tier_1_rate']);
        $stored_options['tier_2_rate'] = intval($_POST['tier_2_rate']);
        $stored_options['tier_3_rate'] = intval($_POST['tier_3_rate']);
        
        $stored_options['links_in_block']  = intval($_POST['scs-max-links-in-block']);
        
        $stored_options['linking_block_title'] = $_POST['scs-block-title'];
        
        update_option( 'scs_options', $stored_options );
        
        $out .= '<h3 style="color:teal" >Settings saved.</h3>';
        break;
		}
    
    return $out;
  }

  
  private function generate_preview( $template ) {
    
    $out = '';
    
    $csv_data = $this->read_uploaded_csv( "scs-csv-file" );
    
    if ( $csv_data === self::NO_FILE_UPLOADED ) {
      $csv_data = $this->get_cached_csv_data();
      
      if ( $csv_data ) {
        $out .= '<h3 style="color:teal" >Notice: Using the cached version of CSV file </h3>';
      }
      else {
        $out .= '<h3 style="color:red" >Notice: No CSV file uploaded.</h3>';
      }
    }
    else if ( $csv_data === self::NO_VALID_FILE_CONTENTS ) {
      $out .= '<h3 style="color:red" >Notice: Could not parse the uploaded file - malformed CSV contents.</h3>';
    }
    else if ( $csv_data === self::NO_VALID_COLUMN_COUNT ) {
      $out .= '<h3 style="color:red" >Notice: Could not parse the uploaded file - number of columns is less than ' . self::EXPECTED_COLUMNS_IN_CSV_FILE . '</h3>';
    }
    else if ( $csv_data === self::NO_VALID_UPLOAD ) {
      $out .= '<h3 style="color:red" >Notice: Could not upload the CSV file.</h3>';
    }
    else if ( $csv_data === self::NO_VALID_READ ) {
      $out .= '<h3 style="color:red" >Notice: Could not open the CSV file.</h3>';
    }
    
    if ( is_array( $csv_data ) && count( $csv_data ) ) {
      
      if ( $_FILES[ "scs-csv-file" ]['name'] != '' ) {
        $file_name = sanitize_file_name( $_FILES[ "scs-csv-file" ]['name'] );
        $this->cache_csv_data( $csv_data, $file_name );
      }
      
      $out .= $this->render_preview( $csv_data, $template  ); 
    }
    
    return $out;
  }
  
  private function delete_pages( $author_id, $parent_page_id ) {
    
    // zero parent would match all top-level pages of the site
    if ( $parent_page_id <= 0 ) {
      return '<h3 style="color:red" >Parent page is not selected, nothing was deleted.</h3>';
    }
    
    $scrabble_pages = get_pages( array( 
      'authors'     => $author_id,
      'parent'      => $parent_page_id
    ) );
    
    foreach ( $scrabble_pages as $page ) {
      wp_delete_post( $page->ID, true);
    }
    
    $out = '<h3 style="color:red" >Action result: Found and deleted ' . count( $scrabble_pages ) . ' pages </h3>';
    
    return $out;
  }
  
  
  private function render_preview( $page_list, $template ) {
    
    if ( is_array( $page_list ) && count( $page_list ) ) {
      $html = '<h3>First pages from uploaded CSV file:</h3>';

      $html .= '<table class="scs-table">
          <thead><th>Slug</th>
            <th>Page title</th>
            <th>Number of letters</th>
            <th>Starts with</th>
            <th>Ends with</th>
            <th>Contains</th>
            <th>Excluding</th>
            <th>Letters</th>
            <th>Variables</th>
          </thead>';

      $html .= '<tbody>';

      $i = 0;
      
      $skip_first = false;
      
      foreach ( $page_list as $page_params ) {

        if ( strtolower($page_params[0]) == 'slug' ) { 
          $skip_first = true;
          continue; 
        }
        
        // read all columns coming after the "Letters" column if there are any
        if ( isset( $page_params[8] ) ) {
          $variables = self::read_variable_parameters( $page_params );
          $page_variables = '';
          foreach ( $variables as $key => $value ) {
            $page_variables .= '{{v' . $key . '}}: ' . esc_html( $value ) . '; ';
          }
        }
        else {
          $page_variables = '-';
        }

        $i++;

        $html .= '<tr><td>' . esc_html( $page_params[0] ) . '</td>'
          . '<td>' . esc_html( $page_params[1] ) . '</td>'
          . '<td>' . esc_html( $page_params[2] ) . '</td>'
          . '<td>' . esc_html( $page_params[3] ) . '</td>'
          . '<td>' . esc_html( $page_params[4] ) . '</td>'
          . '<td>' . esc_html( $page_params[5] ) . '</td>'
          . '<td>' . esc_html( $page_params[6] ) . '</td>'
          . '<td>' . esc_html( $page_params[7] ) . '</td>'
          . '<td>' . $page_variables . '</td>'
          . '</tr>';

        if ( $i > 9 ) break;
      }
      
      if ( $skip_first ) {
        $page_list = array_slice( $page_list, 1);
      }
      
      $num_lines = count( $page_list );
      
      if ( $num_lines > 10 ) {
        $num_lines = 10;
      }

      $html .= '</tbody></table>';
      
      $html .= "<h3>Content for random $num_lines pages from uploaded CSV file:</h3>";
      
      $rand_keys = array_rand($page_list, $num_lines );
      
      foreach ( $rand_keys as $key ) {
        $page_settings = $page_list[$key];
        $page_title = $page_settings[1];
        
        $page_content = $this->generate_page_content_for_preview( $page_settings, $template );
        
        if ( ! $page_content ) {
          $page_content = 'No matching words found';
        }
        
        $html .= '<div style="border: 1px solid black; margin:10px; padding: 10px;"><h4>Page #' . ( $key + 1) . ': ' . esc_html( $page_title ) . '</h4>';
        
        $html .= '<p>' . wp_kses_post( $page_content ) . '</p></div>';
      }

    }
    
    return $html;
  }
  
  private function generate_page_content_for_preview( $page_settings, $template ) {
    
    $out = '';
    
    $letters = $page_settings['7'];
    $length = $page_settings['2'];
    $starts_with = $page_settings['3'];
    $ends_with = $page_settings['4'];
    $contains = $page_settings['5'];
    $exclude = $page_settings['6'];
    $variable_params = self::read_variable_parameters( $page_settings );
    
    $target = array(
      'length' => $length,
      'starts_with' => $starts_with,
      'ends_with' => $ends_with,
      'contains' => $contains,
      'exclude' => $exclude,
      'letters' => $letters,
      'variable_params' => $variable_params
    );
    
    $word_blocks = Scs_Solver::search( $letters, $starts_with, $ends_with, $contains, $exclude, $length );
    
    if ( is_array( $word_blocks ) ) {
      Scs_Cache::save( $word_blocks, $letters, $starts_with, $ends_with, $contains, $exclude, $length );
      
      $out = Scs_Generator::generate_preview_page_content( $word_blocks, $template, $target );
    }
    else {
      $out = false; // No matching words found
    }
    
    return $out;
  }
  
  
  
  private function calculate_page_results( $page_list ) {
    
    $i = 0;
    
    $full_pages = array();
    $empty_pages = array();
    
    foreach ( $page_list as $number => $page_settings ) {
      
      if ( strtolower($page_settings[0]) == 'slug' ) { // special case for the first row in the CSV doc (containing column headers)
        continue; 
      }
      
      $page_title = $page_settings[1];
      
      
      $target = Scs_Generator::prepare_target( $page_settings );
      
      // set the default sorting order
      $target['sort'] = self::SORT_FREQUENCY;
      
      $word_blocks = Scs_Solver::search( $target['letters'], $target['starts_with'], $target['ends_with'], $target['contains'], $target['excludes'], $target['length'] );
      
      if ( is_array($word_blocks) ) {
        
        $full_pages[$number] = Scs_Generator::calculate_placeholder_values( $word_blocks );
        $full_pages[$number]['title'] = $page_title;
        $i++;
      }
      else {
        $empty_pages[$number] = $target;
      }
    }
      
    $out .= '<h3 style="color:teal" >Action result: Calculated word amount for ' . $i . ' pages</h3>';
    
    if ( count( $empty_pages ) ) {
      $out .= 'Skipped pages with no results: <ul>';
      
      foreach ( $empty_pages as $j => $page_settings ) {
        $out .=  '<li>' . $j . ') start: ' . esc_html( $page_settings['starts_with'] ) 
          . ', end: ' . esc_html( $page_settings['ends_with'] ) . ', cointain: ' . esc_html( $page_settings['contains'] ) 
          . ', exclude: ' . esc_html( $page_settings['excludes'] ) . ', length: ' . esc_html( $page_settings['length'] ) . ', letters: ' . esc_html( $page_settings['letters'] ) . '</li>';
      }
      
      $out .= '</ul>';
      
    }
    
    $out .= '<h4>Statistics:</h4>';
    
    $out .= '<table style="width: 100%;text-align: center;"><thead><th>Page title</th><th>Total</th><th>Longest word</th><th>Shortest</th><th>Most points</th></thead><tbody>';
    
    foreach ( $full_pages as $row ) {
      $out .= '<tr><td>' . esc_html( $row['title'] ) . '</td><td>' . $row['number_of_words'] . '</td><td>' . $row['longest_word'] . '</td>'
        . '<td>' . $row['shortest_word'] . '</td><td>' . $row['word_with_most_points'] . ', ' . $row['most_points_in_word'] . '</tr>';
    }
    
    $out .= '</tbody></table>';
  
    return $out;
    
  }
  /**
   *
   * @param string $template
   * @param array $page_list
   * @param array $settings
   */
  private function generate_actual_pages( $template, $page_list, $settings ) {
    
    // $parent_page, $author_id,
    $out = '';
    $i = 0;
    
    $empty_pages = array();
    
    foreach ( $page_list as $number => $page_settings ) {
      
      if ( strtolower($page_settings[0]) == 'slug' ) { // special case for the first row in the CSV doc (containing column headers)
        continue; 
      }
      
      $page_slug = $page_settings[0];
      $page_title = $page_settings[1];
      
      
      $target = Scs_Generator::prepare_target( $page_settings );
      
      $word_blocks = Scs_Solver::search( $target['letters'], $target['starts_with'], $target['ends_with'], $target['contains'], $target['excludes'], $target['length'] );
      
      if ( is_array($word_blocks) ) {
        $page_content = Scs_Generator::generate_live_page_content( $word_blocks, $template, $target ); 

        $wp_post = array(
          'post_title'    => wp_strip_all_tags( $page_title ),
          'post_name'     => $page_slug,
          'post_type'     => 'page',
          'post_parent'   => $settings['parent_page_id'],
          'post_content'  => $page_content,
          'post_status'   => 'publish',
          'post_author'   => $settings['author_id'],
        );

        $post_id = wp_insert_post( $wp_post );

        if ( $settings['sidebar'] != '0' ) {
          if ( ! is_wp_error( $post_id ) ) {
            add_post_meta( $post_id, '_generate-sidebar-layout-meta', $settings['sidebar'] );
          }
        }

        $i++;
      }
      else {
        $empty_pages[$number] = $target;
      }
      
      if ( $i >= $settings['amount'] ) break;
    }
    
    $out .= '<h3 style="color:teal" >Action result: Generated ' . $i . ' pages</h3>';
    
    if ( count( $empty_pages ) ) {
      $out .= 'Skipped pages with no results: <ul>';
      
      foreach ( $empty_pages as $j => $page_settings ) {
        $out .=  '<li>' . $j . ') start: ' . esc_html( $page_settings['starts_with'] ) 
          . ', end: ' . esc_html( $page_settings['ends_with'] ) . ', cointain: ' . esc_html( $page_settings['contains'] ) 
          . ', exclude: ' . esc_html( $page_settings['excludes'] ) . ', length: ' . esc_html( $page_settings['length'] ) . ', letters: ' . esc_html( $page_settings['letters'] ) . '</li>';
      }
      
      $out .= '</ul>';
      
    }
  
    return $out;
  }
    
  private function read_uploaded_csv( $field_name ) {
    
    if ( $_FILES[$field_name]['name'] == '' ) {
      return self::NO_FILE_UPLOADED;
    } 
    if ( $_FILES[$field_name]["error"] !== 0 ) {
      return self::NO_VALID_UPLOAD;
    }
    
    $target_file = $_FILES[$field_name]["tmp_name"];
    
    if ( ($handle = fopen( $target_file, "r" ) ) !== false ) {
      $lines = array();
      
      while ( ( $data = fgetcsv($handle, 2000, ",") ) !== FALSE) {
        if ( is_array( $data ) && count( $data ) >= self::EXPECTED_COLUMNS_IN_CSV_FILE  ) {
          $lines[] = $data;
        }
        elseif ( is_array( $data ) && count( $data ) < self::EXPECTED_COLUMNS_IN_CSV_FILE  ) {
          return self::NO_VALID_COLUMN_COUNT;
        }
        else {
          return self::NO_VALID_FILE_CONTENTS;
        }
      }
      
      fclose($handle);
      return $lines;
    }
    
    return self::NO_VALID_READ;
  }
  
	public function render_generator_page() {
    
    $action_results = '';
    
    
    ?> 

		<h1><?php esc_html_e('Generate WordsFinder pages', 'scs-solver'); ?></h1>
      
        
    <?php 
    if ( isset( $_POST['scs-button'] ) ) {
			$action_results = $this->do_action();
		}
		
    self::load_options();

    $cached_csv_filename = $this->get_cached_csv_filename();
    echo $action_results;
    
    $default_author = get_user_by( 'id', self::$option_values['author_id_for_generated_pages'] ) ;
    
    if ( $default_author ) {
      $author_name = $default_author->user_login;
    }
    else {
      $author_name = '???';
    }
    
    ?>
    <br/>
    <br/>
    <br/>
    <form method="POST" enctype="multipart/form-data" >
      <?php wp_nonce_field( 'scs_generate_pages', 'scs_nonce' ); ?>
			  
      <h3><?php esc_html_e('CSV file with page list:', 'scs-solver'); ?></h3>
      
      <?php if ( $cached_csv_filename ): ?>
        <h3 style="color: teal">Note: You have saved contents of CSV file in the cache: "<?php echo esc_html( $cached_csv_filename ); ?>"</h3>
        
        <h4> It will be used if there is no file selected for upload.</h4>
      <?php endif; ?>
      
      <input name="scs-csv-file" type="file" />

      <div class="description">
        Expected column order in CSV file:
        <ol>
          <li>Slug</li>
          <li>Page title</li>
          <li>Number of letters</li>
          <li>Starts with</li>
          <li>Ends with</li>
          <li>Contains</li>
          <li>Excluding</li>
          <li>Letters</li>
        </ol>
        Any columns coming after "Letters" column are used as variable columns: <strong>{{v1}}</strong>, <strong>{{v2}}</strong>, <strong>{{v3}}</strong>, etc
      </div>
      <br><br>
      <textarea name="scs-template" rows="20" cols="80"><?php echo esc_textarea( stripslashes( self::$option_values['default_template'] ) ); ?></textarea>
      <p class="description">
        Available placeholders:
        <?php echo Scs_Generator::render_placeholder_list(); ?>
        <br>
        Note: you can use <strong>[no_length_restrictions] ... [/no_length_restrictions]</strong> to enclose part of the template that needs to be shown only when word length is not restricted.
      </p>
      
      <p class="submit">
        <input type="submit" id="scs-button-preview" name="scs-button" class="button button-secondary" value="<?php echo self::ACTION_PREVIEW; ?>" />
      </p>
      
      <h2>Generate statistics for all pages in CSV file</h2>
      
      <p>Will calculate and show the number of found words for each line in CSV file</p>
      
      <p class="submit">  
        <input type="submit" id="scs-button-calculate" name="scs-button" class="button button-secondary" style="background: #57ab4d; color: white; border-color: #30654f;" value="<?php echo self::ACTION_CALCULATE; ?>" />
      </p>
      
      
      <h2>Generate pages</h2>
      
      Number of pages to generate: <input type="text" value="10" name="scs-page-amount" />
      
      <p class="submit">  
        <input type="submit" id="scs-button-generate" name="scs-button" class="button button-primary" value="<?php echo self::ACTION_GENERATE; ?>" />
      </p>
      
      <h2>Delete pages</h2>
      
      <h4>Delete pages that are child of selected page and have "<?php echo esc_html( $author_name ); ?>"  as author:</h4>
      <?php 
      
        $args = [
          'echo'    => 0,
          'depth'   => 2,
          'name'    => 'scs-delete-parent-page-id',
          'selected' => self::$option_values['parent_for_generated_pages']
        ];
      
        echo wp_dropdown_pages( $args );
      ?>
      
      <p class="submit">  
        <input type="submit" id="scs-button-delete" name="scs-button" class="button button-primary" style="color: #fff;border-color: #b12236;background: #b14242;" value="<?php echo self::ACTION_DELETE; ?>" />
      </p>
      
      <h2>Page generation settings</h2>
      
      <h4>The page to use as a parent for generated pages:</h4>
      <?php 
      
        $args = [
          'echo'    => 0,
          'depth'   => 2,
          'name'    => 'scs-parent-page-id',
          'selected' => self::$option_values['parent_for_generated_pages']
        ];
      
        echo wp_dropdown_pages( $args );
      ?>
      
      <h4>Sidebar:</h4>
      
       <?php 
      
        $args = [
          'name'      => 'scs-sidebar',
          'options'   => array(
            '0'             => 'Default',
            'right-sidebar' => 'Right sidebar',
            'left-sidebar'  => 'Left sidebar',
            'no-sidebar'    => 'No sidebars',
            'both-sidebars' => 'Both sidebars'
          ),
          'selected'  => self::$option_values['page_gp_sidebar']
        ];
      
        echo $this->render_dropdown_field( $args );
      ?>
      
      <h4>The page where the search form is located:</h4>
      <?php 
      
        $args = [
          'echo'    => 0,
          'depth'   => 2,
          'name'    => 'scs-search-page-id',
          'selected' => self::$option_values['page_with_search_form']
        ];
      
        echo wp_dropdown_pages( $args );
      ?>
      
      <h4>The user to set as author for generated pages:</h4>
      <?php 
      
        $args = [
          'echo'     => 0,
          'depth'    => 1,
          'name'     => 'scs-author-user-id',
          'selected' => self::$option_values['author_id_for_generated_pages']
        ];
      
        echo wp_dropdown_users( $args );
      ?>
      <p class="submit">  
        <input type="submit" id="scs-button-delete" name="scs-button" class="button button-primary" value="<?php echo self::ACTION_SAVE_OPTIONS; ?>" />
      </p>
      
      
    </form>

    <hr />
    
    <?php
	}
  
  public static function count_nonempty_lines( $text ) {
    
    $count = 0;
    $lines = explode( "\r\n", $text ) ;
    foreach( $lines as $line ) {
      if ( trim( $line ) != '') {
        $count++;
      }
    }
    
    return $count;
  } 
  
	public function render_linking_page() {
    
    $action_results = '';
    
    
    ?> 

		<h1><?php esc_html_e('Internal linking setup', 'scs-solver'); ?></h1>
      
     
    <?php 
    if ( isset( $_POST['scs-button'] ) ) {
			$action_results = $this->do_linking_action();
		}
		
    self::load_options();

    $source_pages = self::get_published_site_pages();
    
    $count_source = count( $source_pages );
    
    echo $action_results;
		
    self::load_options();
    
    $count_tier_1 = self::count_nonempty_lines( self::$option_values['tier_1_urls'] );
    $count_tier_2 = self::count_nonempty_lines( self::$option_values['tier_2_urls'] );
    $count_tier_3 = self::count_nonempty_lines( self::$option_values['tier_3_urls'] );
    
    $home = home_url('/');
    ?>
    <br/>
    <form method="POST">
      <?php wp_nonce_field( 'scs_internal_linking', 'scs_nonce' ); ?>

      <h4> URLs from your site are displayed in the first textarea. Copy URLs and put them into tiers as appropriate</h4>
      <p>Title and URL are separated by double colon. I.e. the format for each line is <strong>[link title] :: [link url]</strong></p>
      
      <p>You can omit link title and write just the slug for site page - in that case link title would be automatically set to the page title.</p>
      <p>If you are adding an extrenal link (which points to some other site), then the title is necessary, and link URL should start with <strong>https://</strong></p>
      <table style="width:100%;">
        <thead>
          <th>Available URLs</th>
          <th>Tier 1 URLs</th>
          <th>Tier 2 URLs</th>
          <th>Tier 3 URLs</th>
        </thead>
        <tbody>
          <tr>
            <td>
              Total: <?php echo $count_source; ?>
              <textarea id="scs-source" name="scs-source" style="width:100%;" rows="20"><?php 
                foreach( $source_pages as $page_id => $page ) {
                  echo esc_textarea( $page[1] . " :: " . self::clean_page_url( $page[0], $home ) )."\r\n";
                } 
                ?></textarea>
            </td>
            <td>
              Total: <?php echo $count_tier_1; ?>
              <textarea id="scs-tier1" name="tier_1_urls" style="width:100%;" rows="20"><?php echo esc_textarea( stripslashes( self::$option_values['tier_1_urls'] ) ); ?></textarea>
            </td>
            <td>
              Total: <?php echo $count_tier_2; ?>
              <textarea id="scs-tier2" name="tier_2_urls" style="width:100%;" rows="20"><?php echo esc_textarea( stripslashes( self::$option_values['tier_2_urls'] ) ); ?></textarea>
            </td>
            <td>
              Total: <?php echo $count_tier_3; ?>
              <textarea id="scs-tier3" name="tier_3_urls" style="width:100%;" rows="20" ><?php echo esc_textarea( stripslashes( self::$option_values['tier_3_urls'] ) ); ?></textarea>
            </td>
          </tr>
        </tbody>
      </table>
           
      
      <h4>Title for the linking block</h4>

      <input type="textr" name="scs-block-title" value="<?php echo esc_attr( stripslashes( self::$option_values['linking_block_title'] ) ); ?>"/><br/>

      
      <h4>Tier rates for the linking block</h4>

      <?php 

      $total = intval(self::$option_values['links_in_block']);

      $t1 = intval( stripslashes( self::$option_values['tier_1_rate'] ) );
      $t2 = intval( stripslashes( self::$option_values['tier_2_rate'] ) );
      $t3 = intval( stripslashes( self::$option_values['tier_3_rate'] ) );
      
      $rate_1_to_2 = $t2 > 0 ? round( $t1 / $t2, 1 ): -1;
      $rate_2_to_3 = $t3 > 0 ? round( $t2 / $t3, 1 ): -1;

      $tier_amounts = self::calculate_tier_amounts( $total, $rate_1_to_2, $rate_2_to_3 );

      ?>

      Tier 1 rate: <input type="number" min="0" name="tier_1_rate" value="<?php echo $t1; ?>" /><br/>
      Tier 2 rate: <input type="number" min="0" name="tier_2_rate" value="<?php echo $t2; ?>" /><br/>
      Tier 3 rate: <input type="number" min="0" name="tier_3_rate" value="<?php echo $t3; ?>" /><br/>

      <br/>
      Every Tier 1 page will have <strong><?php echo $rate_1_to_2; ?></strong>x as many links as a Tier 2 page.<br/>
      Every Tier 2 page will have <strong><?php echo $rate_2_to_3; ?></strong>x as many links as a Tier 3 page.<br/>

      <h4>Target number of links in the linking block (minimum 3)</h4>

      <input type="number" min="3" name="scs-max-links-in-block" value="<?php echo $total; ?>"/><br/>

      <h4>Each linking block will have:</h4>

      <strong><?php echo $tier_amounts[0]; ?></strong> links to pages from Tier 1<br/>
      <strong><?php echo $tier_amounts[1]; ?></strong> links to pages from Tier 2<br/>
      <strong><?php echo $tier_amounts[2]; ?></strong> links to pages from Tier 3<br/>

      <p class="submit">  
        <input type="submit" id="scs-button-save" name="scs-button" class="button button-primary" value="<?php echo self::ACTION_SAVE_LINKING; ?>" />
      </p>

      <?php 
        if ( $count_tier_3 >= $tier_amounts[2] && $count_tier_2 >= $tier_amounts[1] && $count_tier_1 >= $tier_amounts[0] ) {
          $internal_links = self::generate_internal_links( $total, $rate_1_to_2, $rate_2_to_3 );

          ?>

          <h4>Blocks are generated each time a page is shown</h4>

          <h2>Example linking block</h2>
          
          <?php foreach ( $internal_links[1] as $key => $link_url): ?>
            <?php echo $this->show_internal_link( 'Tier 1: ', $link_url ); ?><br/> 
          <?php endforeach; ?>
            
          <?php foreach ( $internal_links[2] as $key => $link_url): ?>
            <?php echo $this->show_internal_link( 'Tier 2: ', $link_url ); ?><br/> 
          <?php endforeach; ?>
            
          <?php foreach ( $internal_links[3] as $key => $link_url): ?>
            <?php echo $this->show_internal_link( 'Tier 3: ', $link_url ); ?><br/> 
          <?php endforeach; ?>
          
          <?php
        }
        else {
          ?>

          <h3 style="color: red">There are not enouch available links to produce linking block with <?php echo $total ?> items </h3>

          <?php
        }
      ?>
     
      
    </form>

    <hr />
    
    <?php
	}
  
  public function show_internal_link( $prefix, $link_data ) {
    
    $link_title = $link_data[0];
    $link_url = $link_data[1];
    
    // Check the case when ULR is a slug for existing page 
    $page = get_page_by_path( $link_url, ARRAY_A );
   
    if ( is_array($page) ) { // this is an existing site page 
      
      if ( ! $link_title ) {
        $link_title = $page['post_title'];
      }
      
      $out = $prefix . '[ <a href="' . self::escape_href( $link_url ) . '">' . esc_html( $link_title ) . '</a> ]';
    }
    else { // this is probably an external link
      
      
      if ( ! $link_title ) {
        $link_title = 'Title unknown; URL = ' . $link_url;
      }
      
      $out = $prefix . '[ <a href="' . self::escape_href( $link_url ) . '">' . esc_html( $link_title ) . '</a> ] - <span style="color: orange">External link? Not found on site</span>';
    }
    
    return $out;
  }
  
	/**
	 * Generates HTML code for select input
   * 
	 * @param array $args
	 */
	public function render_dropdown_field( $args ) {
    
    $selected_value = $args['selected'];
    
		$out = '<select name="' . $args['name'] . '" id="scs_' . $args['name'] . '">';

		foreach ( $args['options'] as $option_value => $option_name ) {
			$selected = ( (string)$selected_value == (string)$option_value) ? 'selected="selected"' : '';
			$out .= '<option '. $selected .' value="' . $option_value . '">' . $option_name .'</option>';
		}
		
		$out .= '</select>';
		return $out;
	}
	
}
