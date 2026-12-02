<?php
namespace PXA\Application;

/**
 * Helper untuk mengambil data dari AniList GraphQL API.
 * Bentuk data hasil build_import_data() sama persis dengan yang dikirim
 * halaman "Import Anime" (autonime.js), supaya hasil import otomatis
 * identik dengan import manual.
 */
class Anilist {

	const ENDPOINT = 'https://graphql.anilist.co';

	/** Error terakhir (string) */
	public static $last_error = '';

	/** true kalau terkena rate limit (HTTP 429) */
	public static $rate_limited = false;

	const DETAIL_QUERY = '
query ($id: Int) {
  Media (id: $id) {
    id
    idMal
    startDate { year month day }
    format
    source
    bannerImage
    coverImage { extraLarge large medium color }
    title { native romaji english }
    characters {
      edges {
        role
        voiceActors { name { first last full native } }
        node {
          id
          image { large medium }
          name { first last full native }
        }
      }
    }
    seasonYear
    episodes
    season
    averageScore
    description
    externalLinks { site url }
    staff {
      edges {
        id
        role
        node { id name { first last full native } }
      }
    }
    genres
    trailer { id site thumbnail }
    tags { name }
    studios (isMain:true) { edges { node { name } id isMain } }
  }
}';

	const LIST_QUERY = '
query ($page: Int, $perPage: Int, $season: MediaSeason, $seasonYear: Int, $status: MediaStatus, $formats: [MediaFormat], $sort: [MediaSort], $isAdult: Boolean) {
  Page (page: $page, perPage: $perPage) {
    pageInfo { hasNextPage }
    media (type: ANIME, season: $season, seasonYear: $seasonYear, status: $status, format_in: $formats, sort: $sort, isAdult: $isAdult) {
      id
      title { romaji }
    }
  }
}';

	/**
	 * Kirim request GraphQL. Return object "data" atau null kalau gagal.
	 */
	public static function request( $query, $variables ) {
		self::$last_error = '';
		self::$rate_limited = false;

		$response = wp_remote_post( self::ENDPOINT, array(
			'timeout' => 30,
			'headers' => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body' => wp_json_encode( array( 'query' => $query, 'variables' => $variables ) ),
		) );

		if ( is_wp_error( $response ) ) {
			self::$last_error = $response->get_error_message();
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			self::$rate_limited = true;
			self::$last_error = 'AniList rate limit (429), dicoba lagi di jadwal berikutnya';
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ) );
		if ( 200 !== $code || ! $body || empty( $body->data ) ) {
			$msg = ( $body && ! empty( $body->errors[0]->message ) ) ? $body->errors[0]->message : 'HTTP ' . $code;
			self::$last_error = 'AniList error: ' . $msg;
			return null;
		}

		return $body->data;
	}

	/**
	 * Musim AniList saat ini. AniList: WINTER = Des-Feb (Desember masuk tahun berikutnya),
	 * SPRING = Mar-Mei, SUMMER = Jun-Agu, FALL = Sep-Nov.
	 * $offset 0 = musim ini, 1 = musim depan.
	 */
	public static function season( $offset = 0 ) {
		$month = (int) current_time( 'n' );
		$year  = (int) current_time( 'Y' );

		if ( 12 === $month ) { $idx = 0; $year++; }
		elseif ( $month <= 2 ) { $idx = 0; }
		elseif ( $month <= 5 ) { $idx = 1; }
		elseif ( $month <= 8 ) { $idx = 2; }
		else { $idx = 3; }

		$idx += (int) $offset;
		while ( $idx > 3 ) { $idx -= 4; $year++; }

		$names = array( 'WINTER', 'SPRING', 'SUMMER', 'FALL' );
		return array( 'season' => $names[ $idx ], 'year' => $year );
	}

	/**
	 * Ambil daftar anime (id + judul romaji) untuk satu sumber.
	 */
	public static function list_media( $source, $formats, $page = 1, $per_page = 50, $exclude_adult = true, $season = '', $year = 0 ) {
		$vars = array(
			'page'    => (int) $page,
			'perPage' => (int) $per_page,
			'sort'    => array( 'POPULARITY_DESC' ),
		);
		if ( ! empty( $formats ) ) {
			$vars['formats'] = array_values( $formats );
		}
		if ( $exclude_adult ) {
			$vars['isAdult'] = false;
		}

		switch ( $source ) {
			case 'current_season':
				$s = self::season( 0 );
				$vars['season'] = $s['season'];
				$vars['seasonYear'] = $s['year'];
				break;
			case 'next_season':
				$s = self::season( 1 );
				$vars['season'] = $s['season'];
				$vars['seasonYear'] = $s['year'];
				break;
			case 'airing':
				$vars['status'] = 'RELEASING';
				break;
			case 'custom':
				if ( ! $season || ! $year ) {
					return null;
				}
				$vars['season'] = $season;
				$vars['seasonYear'] = (int) $year;
				break;
			case 'trending':
				$vars['sort'] = array( 'TRENDING_DESC' );
				break;
			default:
				return null;
		}

		$data = self::request( self::LIST_QUERY, $vars );
		if ( ! $data ) {
			return null;
		}
		return array(
			'media'    => (array) $data->Page->media,
			'has_next' => ! empty( $data->Page->pageInfo->hasNextPage ),
		);
	}

	/**
	 * Ambil detail satu anime lalu ubah ke format data import.
	 */
	public static function get_import_data( $anime_id ) {
		$data = self::request( self::DETAIL_QUERY, array( 'id' => (int) $anime_id ) );
		if ( ! $data || empty( $data->Media ) ) {
			return null;
		}
		return self::build_import_data( $data->Media );
	}

	private static function person_name( $name ) {
		if ( ! $name ) {
			return '';
		}
		return trim( $name->last . ' ' . $name->first );
	}

	/**
	 * Port dari logika fields/import_anime.php + autonime.js.
	 */
	public static function build_import_data( $media ) {
		$months = array( 1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember' );
		$date  = $media->startDate;
		$day   = ( $date && $date->day ) ? $date->day : '1';
		$month = ( $date && $date->month && isset( $months[ (int) $date->month ] ) ) ? $months[ (int) $date->month ] : 'Januari';
		$y     = ( $date && $date->year ) ? $date->year : '01';
		$start_date = $day . ' ' . $month . ' ' . $y;

		$formats = array(
			'TV' => 'TV Show', 'TV_SHORT' => 'TV Short', 'MOVIE' => 'Movie', 'ONA' => 'ONA',
			'OVA' => 'OVA', 'SPECIAL' => 'Special', 'MUSIC' => 'Music', 'ONE_SHOT' => 'One Shot',
			'MANGA' => 'Manga', 'NOVEL' => 'Novel',
		);
		$format = isset( $formats[ $media->format ] ) ? $formats[ $media->format ] : 'TV Show';

		$seasons = array( 'SPRING' => 'Musim Semi', 'SUMMER' => 'Musim Panas', 'FALL' => 'Musim Gugur', 'WINTER' => 'Musim Dingin' );
		$season  = isset( $seasons[ $media->season ] ) ? $seasons[ $media->season ] : 'Musim Semi';

		$staffs   = ( $media->staff && $media->staff->edges ) ? $media->staff->edges : array();
		$director = '-';
		$all_staff = array();
		foreach ( $staffs as $staff ) {
			$name = self::person_name( $staff->node ? $staff->node->name : null );
			if ( '-' === $director && 'Director' === $staff->role && $name ) {
				$director = $name;
			}
			$all_staff[] = $staff->role . ':' . $name;
		}

		$characters = array();
		$edges = ( $media->characters && $media->characters->edges ) ? $media->characters->edges : array();
		foreach ( $edges as $edge ) {
			$va = ! empty( $edge->voiceActors[0] ) ? $edge->voiceActors[0]->name : null;
			$characters[] = array(
				'name'   => self::person_name( $edge->node ? $edge->node->name : null ),
				'seiyuu' => self::person_name( $va ),
				'image'  => ( $edge->node && $edge->node->image ) ? $edge->node->image->large : '',
			);
		}

		$links = array();
		foreach ( (array) $media->externalLinks as $link ) {
			$links[] = array( 'site' => $link->site, 'url' => $link->url );
		}

		$tags = array();
		foreach ( (array) $media->tags as $tag ) {
			$tags[] = $tag->name;
		}

		$studio = '';
		if ( $media->studios && ! empty( $media->studios->edges[0]->node->name ) ) {
			$studio = ucfirst( $media->studios->edges[0]->node->name );
		}

		$trailer = '';
		if ( $media->trailer && ! empty( $media->trailer->id ) ) {
			$trailer = 'https://www.youtube.com/embed/' . $media->trailer->id;
		}

		return array(
			'animeID'        => $media->id,
			'idMal'          => isset( $media->idMal ) ? (int) $media->idMal : 0,
			'imageCover'     => $media->coverImage ? (string) $media->coverImage->extraLarge : '',
			'imageBanner'    => (string) $media->bannerImage,
			'romaji'         => (string) $media->title->romaji,
			'native'         => (string) $media->title->native,
			'english'        => (string) $media->title->english,
			'startDate'      => $start_date,
			'karya'          => (string) $media->source,
			'episode'        => $media->episodes ? $media->episodes : '-',
			'year'           => (string) $media->seasonYear,
			'format'         => $format,
			'season'         => $season,
			'rating'         => round( intval( $media->averageScore ) / 10 ),
			'sinopsis'       => (string) $media->description,
			'sutradara'      => $director,
			'studio'         => $studio,
			'eksternal_link' => $links,
			'trailer'        => $trailer,
			'tags'           => implode( ',', $tags ),
			'genres'         => implode( ',', (array) $media->genres ),
			'staff'          => implode( '|', $all_staff ),
			'character'      => $characters,
		);
	}
}
