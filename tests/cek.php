<?php
/**
 * Jalankan: php tests/cek.php (tidak butuh WordPress). Dipakai juga oleh GitHub Actions sebelum rilis.
 */
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
require __DIR__ . '/../src/Application/MentionScanner.php';

$gagal = array();

$same = new ReflectionMethod( 'PXA\Application\MentionScanner', 'same_title' );
$same->setAccessible( true );
$cases = array(
	// judul di artikel, judul di AniList, harus dianggap sama?
	array( 'Jujutsu Kaisen', 'JUJUTSU KAISEN', true ),
	array( 'Youkoso Jitsuryoku Shijou Shugi no Kyoushitsu e TV', 'Youkoso Jitsuryoku Shijou Shugi no Kyoushitsu e', true ),
	array( 'Kaguya-sama wa Kokurasetai S1', 'Kaguya-sama wa Kokurasetai', true ),
	array( 'Jujutsu Kaisen 2', 'Jujutsu Kaisen', false ),
	array( 'Jujutsu Kaisen', 'Jujutsu Kaisen 2', false ),
	array( 'Sousou no Frieren II', 'Sousou no Frieren', false ),
	array( 'Kaguya-sama wa Kokurasetai S2', 'Kaguya-sama wa Kokurasetai', false ),
	array( 'Mushoku Tensei: Isekai Ittara Honki Dasu Part 2', 'Mushoku Tensei: Isekai Ittara Honki Dasu', false ),
	array( 'Youkoso Jitsuryoku Shijou Shugi no Kyoushitsu e Season 3', 'Youkoso Jitsuryoku Shijou Shugi no Kyoushitsu e', false ),
	array( 'Overlord Movie III', 'Overlord Movie II', false ),
	array( '転生したらスライムだった件 第2期', '転生したらスライムだった件', false ),
);
foreach ( $cases as $c ) {
	$n = array( PXA\Application\MentionScanner::norm( $c[0] ), PXA\Application\MentionScanner::norm( $c[1] ) );
	if ( $same->invoke( null, $n[0], $n[1] ) !== $c[2] ) {
		$gagal[] = sprintf( 'Judul "%s" vs "%s" harus %s. Perbaiki MentionScanner::same_title().', $c[0], $c[1], $c[2] ? 'SAMA' : 'BEDA' );
	}
}

// Input browser di halaman admin lama wajib dibersihkan di baris yang sama.
foreach ( glob( __DIR__ . '/../src/fields/*.php' ) as $f ) {
	foreach ( file( $f ) as $i => $line ) {
		if ( preg_match( '/\$_(GET|POST|REQUEST)\[/', $line ) && ! preg_match( '/sanitize_\w+\(|absint\(|\(int\)/', $line ) ) {
			$gagal[] = sprintf( '%s:%d memakai input browser mentah. Bungkus dengan sanitize_text_field( wp_unslash( ... ) ) atau absint().', basename( $f ), $i + 1 );
		}
	}
}

echo $gagal ? "GAGAL\n- " . implode( "\n- ", $gagal ) . "\n" : "LULUS\n";
exit( $gagal ? 1 : 0 );
