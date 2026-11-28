<?php 
class Anime_Link_Relationship{
		public static $posts = array();
		public static $link_tags = array();

		public function __construct() {

		// Auto link tags
		add_filter( 'the_posts', array( __CLASS__, 'the_posts' ), 10 );
		
		add_filter( 'the_content', array( __CLASS__, 'the_content' ), 12 );

		
	}

		public static function post_type() {
		$pt = get_option( 'ani_post_type' );
		return $pt ? $pt : 'anime';
	}

	/** Baca pengaturan lama TaxoPress/PublishPress kalau masih aktif, selain itu pakai default. */
	public static function option( $key, $default ) {
		if ( class_exists( 'SimpleTags_Plugin' ) && method_exists( 'SimpleTags_Plugin', 'get_option_value' ) ) {
			$v = SimpleTags_Plugin::get_option_value( $key );
			if ( null !== $v && '' !== $v && false !== $v ) {
				return $v;
			}
		}
		return $default;
	}

	public static function the_posts( $posts ) {
		if ( ! empty( $posts ) && is_array( $posts ) ) {
			foreach ( (array) $posts as $post ) {
				self::$posts[] = (int) $post->ID;
			}

			self::$posts = array_unique( self::$posts );
		}

		return $posts;
	}

	public static function get_anime_link_from_current_posts() {
		if ( is_array( self::$posts ) && count( self::$posts ) > 0 ) {
			// Generate SQL from post id
			$postlist = implode( "', '", self::$posts );

			// Generate key cache
			$key = md5( maybe_serialize( $postlist ) );

			$results = array();			

			// Get cache if exist
			// wp_cache_delete('generate_anime_keywords', 'simple_anime' );
			$cache = wp_cache_get( 'generate_anime_keywords', 'simple_anime' );

					
			if ( false === $cache ) {
				foreach ( self::$posts as $object_id ) {
					
					$links = (string) get_post_meta( $object_id, 'simple_link', true );
					$links = array_filter( array_map( 'trim', explode( ',', $links ) ) );

					foreach ($links as $link) {
						$found = get_posts( array( 'post_type' => self::post_type(), 'title' => $link, 'post_status' => 'publish', 'numberposts' => 1 ) );
						if ( $found ) {
							$results[] = $found[0];
						}
					}	

				}

				$cache[ $key ] = $results;
				wp_cache_set( 'generate_anime_keywords', $cache, 'simple_anime' );
			} else {
				if ( isset( $cache[ $key ] ) ) {
					return $cache[ $key ];
				}
			}

			return $results;
		}

		return array();
	}

	public static function prepare_auto_link_tags() {
		$auto_link_min = 0;
		if ( 0 === $auto_link_min ) {
			$auto_link_min = 1;
		}

		foreach ( self::get_anime_link_from_current_posts() as $term ) {
			if ( $term && ! empty( $term->ID ) ) {
				self::$link_tags[$term->ID] = esc_url( get_the_permalink($term->ID) );
			}
		}		

		return true;
	}

	public static function the_content( $content = '' ) {
		global $post;


		// Hanya di halaman tunggal (artikel/halaman), sama seperti pengaturan lama
		if ( ! is_singular() || ! $post ) {
			return $content;
		}

		// user preference for this post ?
		$meta_value = get_post_meta( $post->ID, '_exclude_autolinks', true );
		if ( ! empty( $meta_value ) ) {
			return $content;
		}

		// Get currents tags if no exists
		self::prepare_auto_link_tags();		

		// Acak urutan (dulu memakai SimpleTags_Client::random_array)
		$keys = array_keys( self::$link_tags );
		shuffle( $keys );
		$shuffled = array();
		foreach ( $keys as $k ) { $shuffled[ $k ] = self::$link_tags[ $k ]; }
		self::$link_tags = $shuffled;


		// only continue if the database actually returned any links
		if ( ! isset( self::$link_tags ) || ! is_array( self::$link_tags ) || empty( self::$link_tags ) ) {
			return $content;
		}

		// Case option ?
		$case       = 'i';
		$strpos_fnc = ( 'i' === $case ) ? 'stripos' : 'strpos';

		foreach ( (array) self::$link_tags as $term_name => $term_link ) {
			// Force string for tags "number"

			$term_name = (string) get_the_title($term_name);

			// Make a first test with PHP function, economize CPU with regexp
			if ( false === $strpos_fnc( $content, $term_name ) ) {
				continue;
			}

			self::replace_by_links_regexp( $content, $term_name, $term_link, $case );

		}


		return $content;
	}

		private static function replace_by_links_regexp( &$content, $search = '', $replace = '', $case = '', $rel = '' ) {
		$must_tokenize = true; // will perform basic tokenization
		$tokens        = null; // two kinds of tokens: markup and text

		$j        = 0;
		$filtered = ''; // will filter text token by token


		$match      = '/(\PL|\A)(' . preg_quote( $search, '/' ) . ')(\PL|\Z)/u' . $case;
		$substitute = '$1<a href="' . $replace . '" class="st_tag internal_tag"  title="' . esc_attr( sprintf( self::option( 'auto_link_title', 'Info anime %s' ), $search ) ) . "\">$2</a>$3";

		//$match = "/\b" . preg_quote($search, "/") . "\b/".$case;
		//$substitute = '<a href="'.$replace.'" class="st_tag internal_tag" '.$rel.' title="'. esc_attr( sprintf( __('Posts tagged with %s', 'simpletags'), $search ) )."\">$0</a>";
		// for efficiency only tokenize if forced to do so
		if ( $must_tokenize ) {
			// this regexp is taken from PHP Markdown by Michel Fortin: http://www.michelf.com/projects/php-markdown/
			$comment                = '(?s:<!(?:--.*?--\s*)+>)|';
			$processing_instruction = '(?s:<\?.*?\?>)|';
			$tag                    = '(?:<[/!$]?[-a-zA-Z0-9:]+\b(?>[^"\'>]+|"[^"]*"|\'[^\']*\')*>)';

			$markup        = $comment . $processing_instruction . $tag;
			$flags         = PREG_SPLIT_DELIM_CAPTURE;
			$tokens        = preg_split( "{($markup)}", $content, - 1, $flags );
			$must_tokenize = false;
			// echo "{($markup)}";
		}
		// there should always be at least one token, but check just in case
		$anchor_level = 0;
		if ( isset( $tokens ) && is_array( $tokens ) && count( $tokens ) > 0 ) {
			$i = 0;
			foreach ( $tokens as $token ) {
				if ( ++ $i % 2 && $token !== '' ) { // this token is (non-markup) text
					if ( $anchor_level === 0 ) { // linkify if not inside anchor tags
						if ( preg_match( $match, $token ) ) { // use preg_match for compatibility with PHP 4
							$j ++;

							$max = (int) self::option( 'auto_link_max_by_tag', 1 );
							if ( $j <= $max || 0 === $max ) { // batas jumlah link per judul (default 1)
								$token = preg_replace( $match, $substitute, $token, $max > 0 ? $max : -1 );
							}
							$must_tokenize = true; // re-tokenize next time around
						}
					}
				} else { // this token is markup
					if ( preg_match( "#<\s*a\s+[^>]*>#i", $token ) ) { // found <a ...>
						$anchor_level ++;
					} elseif ( preg_match( "#<\s*/\s*a\s*>#i", $token ) ) { // found </a>
						$anchor_level --;
					}
				}
				$filtered .= $token; // this token has now been filtered
			}
			$content = $filtered; // filtering completed for this link
		}
	}


	}

new Anime_Link_Relationship();


