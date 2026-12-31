<?php 
$formats = [
	'TV'	=>'TV Show',
	'MOVIE'		=>'Movie',
	'TV_SHORT'	=>'TV Short',
	'SPECIAL'	=>'Special',
	'OVA'		=>'OVA',
	'ONA'		=>'ONA',
	'MUSIC' 	=>'Music'

];

$seasons = [
	'WINTER'=>'Winter',
	'SPRING'=>'Spring',
	'SUMMER'=>'Summer',
	'FALL'=>'Fall',
];
$years = [];
$y = 0;
while($y < 20){
	$years[(date('Y')+1)-$y]=(date('Y')+1)-$y;
	$y++;
}
$search        = isset( $_POST['search_anime'] ) ? sanitize_text_field( wp_unslash( $_POST['search_anime'] ) ) : '';
$filter_season = isset( $_POST['filter_season'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_season'] ) ) : '';
$filter_format = isset( $_POST['filter_format'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_format'] ) ) : '';
$filter_year   = isset( $_POST['filter_year'] ) ? absint( $_POST['filter_year'] ) : 0;
$method        = isset( $_GET['method'] ) ? sanitize_key( $_GET['method'] ) : '';
$additional    = '';

$data ='';

if ( 'import_anime' === $method ) {
$variables = [];
	if ( isset( $formats[ $filter_format ] ) ) {		
		$additional .= ',format:'.$filter_format; 		
	}
	if ( isset( $seasons[ $filter_season ] ) ) {
		$additional .= ',season:'.$filter_season; 		
	}
	if ( $filter_year ) {
		$additional .= ',seasonYear:'.$filter_year; 		
	}
	$query = '
query ($page: Int, $perPage: Int, $search: String) {
  Page (page: $page, perPage: $perPage) {
    pageInfo {
      total
      currentPage
      lastPage
      hasNextPage
      perPage
    }
    media (search: $search,sort:SEARCH_MATCH, type:ANIME '.$additional.') {
      id
      coverImage {
    	  extraLarge
    	  large
    	  medium
    	  color
    	}
      title {
        romaji
      }
    }
  }
}
';

$variables = [
    "search" => $search,           
    "page" => 1,
    "perPage" => 30
];

// Make the HTTP Api request
$http = new GuzzleHttp\Client;
$response = $http->post('https://graphql.anilist.co', [
    'json' => [
        'query' => $query,
        'variables' => $variables,
    ]
]);
$data = $response->getBody();
$data = json_decode($data)->data;
}

// end code here
 ?>

<div class="autonime">
	<div class="autonime-wrapper wrap">
		<h1>View Anime</h1>
		<form action="?page=view_anime&method=import_anime" method="POST">
		<div class="autonime-filter">
			<div class="autonime-search">
				<label for="search">Search</label>
				<input type="text" name="search_anime" placeholder="search anime..." value="<?=esc_attr( $search )?>">
			</div>			
				<div class="fld-filter filtering">
					<label for="filter_format">Format</label>
					<select name="filter_format" id="filter_format">
						<option value="-">- Pilih Format -</option>
						<?php foreach ($formats as $key => $format) : ?>
							<option value="<?=$key?>" <?=($filter_format === $key?'selected':'')?> ><?=$format?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="fld-filter filtering">
					<label for="filter_season">Season</label>
					<select name="filter_season" id="filter_season">
						<option value="-">- Pilih Season -</option>
						<?php foreach ($seasons as $key => $season) : ?>
							<option value="<?=$key?>" <?=($filter_season === $key?'selected':'')?> ><?=$season?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="fld-filter filtering">
					<label for="filter_year">Year</label>
					<select name="filter_year" id="filter_year">
						<option value="-">- Pilih Year -</option>
						<?php foreach ($years as $key => $year) : ?>
							<option value="<?=$key?>" <?=($filter_year == $key?'selected':'')?>><?=$year?></option>
						<?php endforeach; ?>
					</select>
				</div>			
				<div class="autonime-button">
			<button type="submit" class="au-btn au-btn-xm button button-primary">Find</button>
		</div>
		</div>
		
	</form> <!-- end form -->
	<div class="autonime-pagination">
		<div class="autonime-pagination-wrapper">
			<?php if ( ! empty( $data->Page->media ) ) :  
				foreach($data->Page->media as $key => $media) : 
					$id = $media->id;	
					$title = $media->title->romaji;	
					$image = $media->coverImage->large;										
					$color = $media->coverImage->color;										
			?>
			<div class="autonime-list">
					<div class="autonime-box">
						<div class="img-wrapper">
						<a href="admin.php?page=import_anime&id=<?=$id?>" title="go to import page">
							<img width="200" src="<?=$image?>" alt="<?=$title?>">
						</a>
						</div>
						<div class="title"><h3><a style="color:<?=$color?>;text-decoration: none;" href="admin.php?page=import_anime&method=import_name&id=<?=$id?>" title="go to import page"><?=$title?></a></h3></div>
					</div>				
			</div>
		<?php endforeach; ?>
			 <?php else : ?>
			 	<div class="no-found-data">
			 		Your data not found
			 	</div>
			 <?php endif ; ?>
		</div>
	</div>
	</div> <!-- end wrap -->
</div>