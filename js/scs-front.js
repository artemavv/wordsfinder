
jQuery( function() {
	
  /* Run search on click */
  jQuery('#magnifier-icon').on('click', function() {
    jQuery('.scrabble-solver .submit-container input').click();
  });
  
  /* Clear field contents on click */
  jQuery('.scrabble-solver .input-container a.clear-input').on('click', function( e ) {
    e.preventDefault();
    jQuery(this).parent().find("input").val('');
    return false;
  });
  
  /* Clear all fields on click */
  jQuery('.scrabble-solver-clear-all').on('click', function( e ) {
    e.preventDefault();
    jQuery(this).next('form').find(".input-container input").val('');
    return false;
  });

  /* Show all words, or only common words */
  jQuery('.scrabble-button').on('click', function() {
      
    $btn = jQuery(this);
    
    $btn.siblings().removeClass('active');
    $btn.addClass('active');
    
    var buttonId = $btn.attr('id');
    
    if ( buttonId === 'commonWords' ) {
      showOnlyWords($btn, '.single-word.common-word');
    } 
    else if( buttonId === 'allWords' ) {
      showOnlyWords($btn, '.single-word');
    }
  });

  function showOnlyWords( $btn, classToShow ) {
    
    var $wordsList = $btn.parent().parent();
    var $allWords = $wordsList.find('.single-word');
    var $matchingWords = $wordsList.find( classToShow );
    
    $allWords.hide();
    $matchingWords.show();
  }
  
  /* Change sorting order for found words */
  jQuery('.scrabble-solver .sort-switcher input').on('change', function() {
    var selectedSort = jQuery(this).val();

    switch (selectedSort) {
      case 'A_Z':
        var sortingFunction = function(a, b) {
          const textA = jQuery(a).text();
          const textB = jQuery(b).text();
          return textA === textB ? 0 : textA > textB ? 1 : -1 ; 
          
        }
        break;
      case 'Z_A':        
        var sortingFunction = function(a, b) {
          const textA = jQuery(a).text();
          const textB = jQuery(b).text();
          return textA === textB ? 0 : textA < textB ? 1 : -1 ; 
        }
        break;
      case 'P':
        var sortingFunction = function(a, b) {
          const pointsA = parseInt(jQuery(a).find('.word-points').text());
          const pointsB = parseInt(jQuery(b).find('.word-points').text());
          return pointsB - pointsA; 
        }
        break;
      default:
      case 'F':
        var sortingFunction = function(a, b) {
          const pointsA = parseInt(jQuery(a).data('frequency'));
          const pointsB = parseInt(jQuery(b).data('frequency'));
          return pointsB - pointsA; 
        }
        break;
    }
    
    // We may have words grouped by length. 
    // For that case, sort words in each group separately
    jQuery('.word-results .words-list-content').each( function() {
      var $list = jQuery(this);
      var $words = $list.find('.single-word');
      
      $words.sort(sortingFunction);
      $words.detach().appendTo($list);
    });
    
    // Special case for ungrouped words list: sort everything inside at once
    jQuery('#scrabble-ungrouped-words .words-list-content').each( function() {
      var $list = jQuery(this);
      var $words = $list.find('.single-word');
      
      $words.sort(sortingFunction);
      $words.detach().appendTo($list);
    });
  });
  
  jQuery('#scrabble-group-on').click(function(){
    console.log('ON');
    jQuery('#scrabble-grouped-words').show();
    jQuery('#scrabble-ungrouped-words').hide();
  });
  
  jQuery('#scrabble-group-off').click(function(){
    console.log('OFF');
    jQuery('#scrabble-grouped-words').hide();
    jQuery('#scrabble-ungrouped-words').show();
  });
});

