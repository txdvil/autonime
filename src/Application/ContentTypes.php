<?php
namespace PXA\Application;

/**
 * Pendaftaran CPT "anime" + taksonominya, supaya JetEngine bisa dilepas.
 *
 * - Selama JetEngine aktif: plugin menyalin (snapshot) pengaturan CPT & taksonomi
 *   persis seperti yang didaftarkan JetEngine (slug URL, label, dll).
 * - Saat JetEngine mati: plugin mendaftarkan ulang dari snapshot itu, jadi URL
 *   /anime/judul/ tetap sama. Rewrite rules di-flush otomatis sekali.
 */
class ContentTypes {

	const OPT_SNAPSHOT = 'autonime_cpt_snapshot';
	const OPT_RULES    = 'autonime_cpt_rules_hash';

	public static $registered_by_us = false;

	public function initialize() {
		add_action( 'init', array( $this, 'register' ), 5 );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
		add_action( 'wp_loaded', array( $this, 'maybe_snapshot' ) );
	}

	public static function jet_engine_active() {
		return class_exists( 'Jet_Engine' ) || function_exists( 'jet_engine' );
	}

	public static function post_type() {
		$pt = get_option( 'ani_post_type' );
		return $pt ? $pt : 'anime';
	}

	private static function tax_names() {
		$map = array(
			'anime_genre'  => 'anime_genres',
			'anime_tag'    => 'anime_tags',
			'anime_format' => 'format',
			'anime_season' => 'musim',
			'anime_year'   => 'anime_year',
			'anime_studio' => 'studi_animasi',
		);
		$out = array();
		foreach ( $map as $opt => $default ) {
			$v = get_option( $opt );
			$out[] = $v ? $v : $default;
		}
		return array_values( array_unique( $out ) );
	}

	/* ---------- snapshot dari JetEngine ---------- */

	public function maybe_snapshot() {
		if ( ! is_admin() || ! self::jet_engine_active() ) {
			return;
		}
		self::take_snapshot();
	}

	public static function take_snapshot( $force = false ) {
		$pt = self::post_type();
		$obj = get_post_type_object( $pt );
		if ( ! $obj ) {
			return false;
		}
		$keep = array( 'public', 'publicly_queryable', 'show_ui', 'show_in_menu', 'show_in_nav_menus', 'show_in_rest', 'has_archive', 'hierarchical', 'exclude_from_search', 'menu_icon', 'menu_position', 'rewrite', 'query_var', 'capability_type', 'map_meta_cap' );
		$args = array();
		foreach ( $keep as $k ) {
			if ( isset( $obj->$k ) ) {
				$args[ $k ] = $obj->$k;
			}
		}
		$args['labels']   = (array) get_post_type_labels( $obj );
		$args['supports'] = array_keys( get_all_post_type_supports( $pt ) );
		$args['label']    = $obj->label;

		$taxes = array();
		foreach ( get_object_taxonomies( $pt, 'objects' ) as $tax ) {
			if ( in_array( $tax->name, array( 'post_tag', 'category' ), true ) ) {
				$taxes[ $tax->name ] = array( 'builtin' => true );
				continue;
			}
			$t = array();
			foreach ( array( 'public', 'publicly_queryable', 'show_ui', 'show_in_menu', 'show_in_nav_menus', 'show_in_rest', 'show_admin_column', 'show_tagcloud', 'hierarchical', 'rewrite', 'query_var' ) as $k ) {
				if ( isset( $tax->$k ) ) {
					$t[ $k ] = $tax->$k;
				}
			}
			$t['labels']   = (array) get_taxonomy_labels( $tax );
			$t['label']    = $tax->label;
			$t['post_types'] = (array) $tax->object_type;
			$taxes[ $tax->name ] = $t;
		}

		$snap = array( 'post_type' => $pt, 'args' => $args, 'taxonomies' => $taxes, 'taken' => current_time( 'mysql' ) );
		$old  = get_option( self::OPT_SNAPSHOT );
		$cmp  = function ( $s ) { if ( is_array( $s ) ) { unset( $s['taken'] ); } return md5( wp_json_encode( $s ) ); };
		if ( $force || ! $old || $cmp( $old ) !== $cmp( $snap ) ) {
			update_option( self::OPT_SNAPSHOT, $snap, true );
		}
		return true;
	}

	/* ---------- pendaftaran saat JetEngine tidak aktif ---------- */

	private static function default_snapshot() {
		$pt = self::post_type();
		$taxes = array();
		foreach ( self::tax_names() as $name ) {
			$label = ucwords( str_replace( array( '_', '-' ), ' ', $name ) );
			$taxes[ $name ] = array(
				'public' => true, 'show_ui' => true, 'show_in_rest' => true, 'show_admin_column' => false,
				'hierarchical' => true, 'rewrite' => array( 'slug' => $name, 'with_front' => true ),
				'labels' => array( 'name' => $label, 'singular_name' => $label ), 'label' => $label,
				'post_types' => array( $pt ),
			);
		}
		return array(
			'post_type' => $pt,
			'args' => array(
				'label' => 'Anime', 'labels' => array( 'name' => 'Anime', 'singular_name' => 'Anime', 'add_new_item' => 'Tambah Anime', 'edit_item' => 'Edit Anime' ),
				'public' => true, 'show_ui' => true, 'show_in_rest' => true, 'has_archive' => false,
				'rewrite' => array( 'slug' => $pt, 'with_front' => true ), 'menu_icon' => 'dashicons-format-video',
				'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'author', 'elementor' ),
			),
			'taxonomies' => $taxes,
			'taken' => '',
		);
	}

	public static function snapshot() {
		$s = get_option( self::OPT_SNAPSHOT );
		return ( is_array( $s ) && ! empty( $s['args'] ) ) ? $s : null;
	}

	public function register() {
		if ( self::jet_engine_active() ) {
			return;
		}
		$snap = self::snapshot();
		if ( ! $snap ) {
			$snap = self::default_snapshot();
		}
		$pt = $snap['post_type'];

		foreach ( $snap['taxonomies'] as $name => $t ) {
			if ( ! empty( $t['builtin'] ) ) {
				register_taxonomy_for_object_type( $name, $pt );
				continue;
			}
			if ( taxonomy_exists( $name ) ) {
				register_taxonomy_for_object_type( $name, $pt );
				continue;
			}
			$types = ! empty( $t['post_types'] ) ? $t['post_types'] : array( $pt );
			unset( $t['post_types'] );
			register_taxonomy( $name, $types, $t );
		}

		if ( ! post_type_exists( $pt ) ) {
			$args = $snap['args'];
			$args['taxonomies'] = array_keys( $snap['taxonomies'] );
			register_post_type( $pt, $args );
			self::$registered_by_us = true;
		}
	}

	public function maybe_flush() {
		$snap = self::snapshot();
		$hash = md5( ( self::jet_engine_active() ? 'jet' : 'autonime' ) . wp_json_encode( $snap ? array( $snap['args']['rewrite'] ?? '', array_keys( $snap['taxonomies'] ) ) : 'default' ) );
		if ( get_option( self::OPT_RULES ) !== $hash ) {
			update_option( self::OPT_RULES, $hash, true );
			flush_rewrite_rules( false );
		}
	}
}
