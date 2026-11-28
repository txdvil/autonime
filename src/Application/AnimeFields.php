<?php
namespace PXA\Application;

/**
 * Kolom isian anime di layar edit, pengganti meta box JetEngine.
 * Hanya tampil kalau JetEngine tidak aktif (supaya tidak dobel).
 * Memakai nama meta yang sama dengan Mapping Data plugin.
 */
class AnimeFields {

	public function initialize() {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public static function key( $opt, $default ) {
		$v = get_option( $opt );
		return $v ? $v : $default;
	}

	/** daftar kolom: meta key => [label, tipe, keterangan] */
	public static function fields() {
		return array(
			self::key( 'banner', 'header' )         => array( 'Banner (gambar latar)', 'image', 'Gambar lebar di bagian atas halaman.' ),
			self::key( 'japanese', 'japanese' )     => array( 'Judul Jepang', 'text', '' ),
			self::key( 'english', 'english' )       => array( 'Judul Inggris', 'text', '' ),
			self::key( 'karya_asli', 'karya_asli' ) => array( 'Karya asli', 'text', 'Mis. MANGA, LIGHT_NOVEL, ORIGINAL.' ),
			self::key( 'start_date', 'start_date' ) => array( 'Mulai tayang', 'text', 'Mis. 4 Oktober 2026' ),
			self::key( 'episode', 'episode' )       => array( 'Jumlah episode', 'text', '' ),
			self::key( 'sutradara', 'sutradara' )   => array( 'Sutradara', 'text', '' ),
			self::key( 'rating', 'rating' )         => array( 'Skor (0–10)', 'text', '' ),
			self::key( 'video_trailer', 'video_trailer' ) => array( 'URL trailer YouTube', 'text', 'Format https://www.youtube.com/embed/ID atau link YouTube biasa.' ),
			self::key( 'streaming', 'streaming' )   => array( 'Link resmi & streaming', 'links', 'Satu link per baris: Nama Situs|https://url' ),
			self::key( 'sinopsis', 'sinopsis' )     => array( 'Sinopsis', 'textarea', '' ),
			'copyright'                             => array( 'Copyright', 'text', 'Mis. ©Nama Pengarang/Penerbit・Komite Produksi. Tampil di paling bawah halaman.' ),
			self::key( 'staff', 'staff' )           => array( 'Staf (HTML hasil import)', 'code', 'Diisi otomatis oleh importer.' ),
			self::key( 'character', 'karakter' )    => array( 'Karakter (HTML hasil import)', 'code', 'Diisi otomatis oleh importer.' ),
		);
	}

	public function add_box() {
		if ( ContentTypes::jet_engine_active() ) {
			return;
		}
		add_meta_box( 'autonime_fields', 'Data Anime', array( $this, 'render' ), ContentTypes::post_type(), 'normal', 'high' );
	}

	public function assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ContentTypes::jet_engine_active() ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ContentTypes::post_type() !== $screen->post_type ) {
			return;
		}
		wp_enqueue_media();
		wp_add_inline_script( 'jquery-core', "jQuery(function($){\$(document).on('click','.autonime-pick',function(e){e.preventDefault();var b=\$(this),f=wp.media({title:'Pilih gambar',multiple:false,library:{type:'image'}});f.on('select',function(){var a=f.state().get('selection').first().toJSON();b.siblings('input').val(a.id);b.siblings('.autonime-prev').html('<img src=\"'+(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url)+'\" style=\"max-width:240px;height:auto;border-radius:6px\">');});f.open();});\$(document).on('click','.autonime-clear',function(e){e.preventDefault();\$(this).siblings('input').val('');\$(this).siblings('.autonime-prev').empty();});});" );
	}

	public function render( $post ) {
		wp_nonce_field( 'autonime_fields', 'autonime_fields_nonce' );
		$aid = get_post_meta( $post->ID, 'animeID', true );
		echo '<table class="form-table" role="presentation">';
		if ( $aid ) {
			echo '<tr><th>ID AniList</th><td><a href="https://anilist.co/anime/' . (int) $aid . '" target="_blank" rel="noopener">' . (int) $aid . '</a></td></tr>';
		}
		foreach ( self::fields() as $key => $f ) {
			$val = get_post_meta( $post->ID, $key, true );
			$id  = 'autonime_' . sanitize_key( $key );
			echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $f[0] ) . '</label></th><td>';
			switch ( $f[1] ) {
				case 'image':
					$prev = ( $val && is_numeric( $val ) ) ? wp_get_attachment_image( (int) $val, 'medium', false, array( 'style' => 'max-width:240px;height:auto;border-radius:6px' ) ) : '';
					echo '<div class="autonime-prev">' . $prev . '</div>';
					echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="autonime[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '">';
					echo '<button class="button autonime-pick">Pilih gambar</button> <button class="button-link autonime-clear">Hapus</button>';
					break;
				case 'textarea':
					echo '<textarea id="' . esc_attr( $id ) . '" class="large-text" rows="6" name="autonime[' . esc_attr( $key ) . ']">' . esc_textarea( $val ) . '</textarea>';
					break;
				case 'code':
					echo '<textarea id="' . esc_attr( $id ) . '" class="large-text code" rows="4" name="autonime[' . esc_attr( $key ) . ']">' . esc_textarea( $val ) . '</textarea>';
					break;
				case 'links':
					$lines = array_filter( array_map( 'trim', explode( ',', (string) $val ) ) );
					echo '<textarea id="' . esc_attr( $id ) . '" class="large-text code" rows="5" name="autonime[' . esc_attr( $key ) . ']">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea>';
					break;
				default:
					echo '<input type="text" id="' . esc_attr( $id ) . '" class="regular-text" style="width:100%;max-width:520px" name="autonime[' . esc_attr( $key ) . ']" value="' . esc_attr( $val ) . '">';
			}
			if ( $f[2] ) {
				echo '<p class="description">' . esc_html( $f[2] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
	}

	public function save( $post_id, $post ) {
		if ( ContentTypes::jet_engine_active() || ContentTypes::post_type() !== $post->post_type ) {
			return;
		}
		if ( ! isset( $_POST['autonime_fields_nonce'] ) || ! wp_verify_nonce( $_POST['autonime_fields_nonce'], 'autonime_fields' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['autonime'] ) ? wp_unslash( (array) $_POST['autonime'] ) : array();
		foreach ( self::fields() as $key => $f ) {
			if ( ! array_key_exists( $key, $in ) ) {
				continue;
			}
			$v = $in[ $key ];
			switch ( $f[1] ) {
				case 'image':
					$v = $v ? absint( $v ) : '';
					break;
				case 'textarea':
				case 'code':
					$v = wp_kses_post( $v );
					break;
				case 'links':
					$rows = array();
					foreach ( preg_split( '/\r\n|\r|\n/', (string) $v ) as $line ) {
						$line = trim( str_replace( ',', ' ', $line ) );
						if ( false !== strpos( $line, '|' ) ) {
							list( $site, $url ) = array_map( 'trim', explode( '|', $line, 2 ) );
							if ( $site && $url ) {
								$rows[] = sanitize_text_field( $site ) . '|' . esc_url_raw( $url );
							}
						}
					}
					$v = implode( ',', $rows );
					break;
				default:
					$v = sanitize_text_field( $v );
			}
			update_post_meta( $post_id, $key, wp_slash( $v ) );
		}
	}
}
