<?php 
$query = '
query ($id: Int) {

    Media (id: $id) {
      id
      startDate {
      year
      month
      day
    }
      format
      source
      bannerImage
      coverImage {
    	  extraLarge
    	  large
    	  medium
    	  color
    	}
      title {
      	native
        romaji
        english
      }
      characters{
      edges {
        role          
        voiceActors {
          name {
            first
            last
            full
            native
          }
        }
        node {
          description
          id
          image {
            large
            medium
          }
          name {
            first
            last
            full
            native
          }
        }        
      }
    }
      seasonYear
      episodes
      season
      averageScore
      description
      externalLinks {      
      site
      url
    }
    staff{
      edges {
        id
        role
        node {
          language
          id
          siteUrl
          name {
            first
            last
            full
            native
          }
        }        
      }
    }
    genres
    trailer {
  	  id
      site
      thumbnail
  	}
  	tags {
      name      
    }
    studios (isMain:true){
      edges {
        node{
          name
        }
        id
        isMain
      }
    }
    }
  }
';





$anime_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$variables = [
    "id" => $anime_id             
];

$http = new GuzzleHttp\Client;
$response = $http->post('https://graphql.anilist.co', [
    'json' => [
        'query' => $query,
        'variables' => $variables,
    ]
]);
$data = $response->getBody();

$data = json_decode($data)->data;

if($anime_id && $data) :  

$media = $data->Media;
$animeID = $media->id;
$title = $media->title;
$romaji = $title->romaji;
$native = $title->native;
$english = $title->english;
$date = $media->startDate;
$day = ($date)?$date->day:'1';
$year = ($date)?$date->year:'01';
$month = ($date)?$date->month:'1';



switch ($month) {
	case 1:
		$month = 'Januari';
		break;
	case 2:
		$month = 'Februari';
		break;
	case 3:
		$month = 'Maret';
		break;
	case 4:
		$month = 'April';
		break;
	case 5:
		$month = 'Mei';
		break;
	case 6:
		$month = 'Juni';
		break;
	case 7:
		$month = 'Juli';
		break;
	case 8:
		$month = 'Agustus';
		break;
	case 9:
		$month = 'September';
		break;
	case 10:
		$month = 'Oktober';
		break;
	case 11:
		$month = 'November';
		break;
	case 12:
		$month = 'Desember';
		break;
	
	default:
		$month = 'Januari';
		break;
}
$startDate = $day.' '.$month.' '.$year;
$bannerImage = $media->bannerImage;
$source = $media->source;
$coverImage = $media->coverImage->extraLarge;
$colorImage = ($media->coverImage->color)?$media->coverImage->color:'#000';
$episode = ($media->episodes)?$media->episodes:'-';	
$year = $media->seasonYear;	
$format_media = $media->format;
switch ($format_media) {
	case 'TV':
		$format = 'TV Show';
		break;
	case 'TV_SHORT':
		$format = 'TV Short';
		break;
	case 'MOVIE':
		$format = 'Movie';
		break;
	case 'ONA':
		$format = 'ONA';
		break;
	case 'OVA':
		$format = 'OVA';
		break;
	case 'SPECIAL':
		$format = 'Special';
		break;
	case 'MUSIC':
		$format = 'Music';
		break;
	case 'ONE_SHOT':
		$format = 'One Shot';
		break;
	case 'MANGA':
		$format = 'Manga';
		break;
	case 'NOVEL':
		$format = 'Novel';
		break;
	default:
		$format = 'TV Show';
		break;
}
$rating = round(intval($media->averageScore)/10);	
$description = $media->description;
$studio = ucfirst($media->studios->edges[0]->node->name);
$links = $media->externalLinks;
$staffs = $media->staff->edges;
$director =  array_map(function($staff){
	if($staff->role == 'Director'){
		$director = $staff->node->name->last.' '.$staff->node->name->first;
		return $director;
	}
	else
		return;	
},$staffs);
$director = reset(array_filter($director));
$director = ($director)?$director:'-';
$trailer = ($media->trailer->id)?$media->trailer->id:'-';
$tags = $media->tags;
$tag = substr(array_reduce($tags, function($a,$b){
    return $a.','.$b->name;
}),1);
$genres = implode(',',$media->genres);
$all_staff =  substr(array_reduce($staffs,function($c,$staff){
		
		$name = $staff->node->name->last.' '.$staff->node->name->first;
		$role = $staff->role;
		return $c.'|'.$role.':'.$name;	
}),1);

$_character = [];
$characters = $media->characters->edges;
foreach ($characters as $key => $character) {	
	$character_name = $character->node->name->last.' '.$character->node->name->first;
	$character_actor = $character->voiceActors[0]->name->last.' '.$character->voiceActors[0]->name->first;
	$character_image = $character->node->image->large;
	$character_description = preg_replace('/_/i', '', $character->node->description);

	$_character[$key]['name'] = $character_name;	
	$_character[$key]['seiyuu'] = $character_actor;
	$_character[$key]['image'] = $character_image;
}

switch ($media->season) {
	case 'SPRING':
		$season = 'Musim Semi';
		break;
	case 'SUMMER':
		$season = 'Musim Panas';
		break;
	case 'FALL':
		$season = 'Musim Gugur';
		break;
	case 'WINTER':
		$season = 'Musim Dingin';
		break;
	default:
		$season = 'Musim Semi';
		break;
}
$trueLinks = [];
foreach ($links as $l => $link) {
	$trueLinks[$l]['site'] = $link->site;	
	$trueLinks[$l]['url'] = $link->url;	
}

?>

<div class="autonime">
	<div class="autonime-wrapper wrap">
		<h1 style="color:<?=$colorImage?>">ID: <?=$anime_id?> (<?=$romaji?>)</h1>
		<form action="?page=import_anime&method=import_anime" method="POST">
			<div class="autonime-singlepage">
				<div class="autonime-input">
					<label for="image_cover">Image Cover</label>
					<div class="img-wrapper-single">
					<img width="200" src="<?=$coverImage?>" alt="">
				</div>
					<input type="hidden" value="<?=$coverImage?>" name="image_cover" readonly="">
				</div>
				<div class="autonime-input">
					<label for="image_banner">Image Banner</label>
					<div class="img-wrapper-single">
					<img width="500" style="max-width: 100%" src="<?=$bannerImage?>" alt="">
					</div>
					<input name="image_banner" type="hidden" value="<?=$bannerImage?>" readonly="">
				</div>
				<div class="autonime-input">
					<label for="romaji">Title Romaji</label>
					<input type="text" name="romaji" value="<?=$romaji?>" readonly="">
				</div>
				<div class="autonime-input">
					<label for="native">Title Japanese</label>
					<input type="text" name="native" value="<?=$native?>" readonly="">
				</div>	
				<div class="autonime-input">
					<label for="native">Title English</label>
					<input type="text" name="english" value="<?=$english?>" readonly="">
				</div>	
				<div class="autonime-input">
					<label for="source">Karya Asli</label>
					<input type="text" name="source" value="<?=$source?>" readonly="">
				</div>	
				<div class="autonime-input">
					<label for="startDate">Start Date</label>
					<input type="text" name="startDate" value="<?=$startDate?>" readonly="">
				</div>
				<div class="autonime-input">
					<label for="episode">Episode</label>
					<input type="text" name="episode" value="<?=$episode?>" readonly="">
				</div>
				<div class="autonime-input">
					<label for="year">Tahun</label>
					<input type="text" name="year" value="<?=$year?>" readonly="">
				</div>	
				<div class="autonime-input">
					<label for="format">Format</label>
					<input type="text" name="format" value="<?=$format?>" readonly="">
				</div>				
				<div class="autonime-input">
					<label for="season">Season</label>
					<input type="text" name="season" value="<?=$season?>" readonly="">
				</div>		
				<div class="autonime-input">
					<label for="rating">Rating</label>
					<input type="text" name="rating" value="<?=$rating?>" readonly="">
				</div>
				<div class="autonime-input">
					<label for="description">Sinopsis</label><br>
					<textarea style="width:500px;height: 100px;" size="10" name="description" readonly=""><?=$description?></textarea>
				</div>	
				<div class="autonime-input">
					<label for="studio">Studio</label>
					<input type="text" name="studio" value="<?=$studio?>" readonly="">
				</div>
				<div class="autonime-input">
					<label for="director">Director</label>
					<input type="text" name="director" value="<?=$director?>" readonly="">
				</div>
				<div class="autonime-input">
					<label for="trailer">Trailer</label>
					<?php if($trailer <> '-') : ?>
					<div class="autonime-video">
						<iframe width="500" height="300" src="https://www.youtube.com/embed/<?=$trailer?>" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen="true"></iframe>
					</div>
					<?php else: ?>
						<input type="text" name="trailer_mode" value="<?=$trailer?>" readonly="">
				<?php endif; ?>
					<input type="hidden" name="trailer" value="<?=$trailer?>" readonly="">
				</div>	
				<div class="autonime-input">
					<label for="tags">Tags</label>
					<input type="text" name="tags" value="<?=$tag?>" readonly="">
				</div>	
				<div class="autonime-input">
					<label for="genres">Genre</label>
					<input type="text" name="genres" value="<?=$genres?>" readonly="">
				</div>	
				<div class="autonime-input">
					<label for="staffs">Staffs</label><br>
					<textarea style="width:500px;height: 100px;" size="10" name="all_staff" readonly=""><?=$all_staff?></textarea>
				</div>	
				<div class="autonime-input">
					<label for="character">Character</label><br>
					<div class="character">
						<?php foreach ($_character as $key => $char) : ?>
							<div class="charater">
								<h3><?=$char['name'].':'.$char['seiyuu']?> </h3>
								<div class="char_img">
									<img width="100" src="<?=$char['image']?> " alt="<?=$char['name']?>">
								</div>								
							</div>	
						<?php endforeach; ?>	
					</div>
					<textarea style="display: none" name="character"><?=json_encode($_character)?></textarea>
				</div>	

			</div>
			<div style="margin-top:35px"></div>
			<button type="submit" class="import_data au-btn au-btn-xm button button-primary">Import Data</button>
			<input type="hidden" name="testID" value="<?=$anime_id?>">
			<input type="hidden" name="animeID" value="<?=$animeID?>">
			<textarea style="display: none" name="animeLink"><?=json_encode($trueLinks)?></textarea>
			<input class="import_data_nonce" type="hidden" data-nonce="<?=wp_create_nonce("_token");?>"/>
			<input type="hidden" name="referer" value="<?=admin_url().'admin.php?page=autonime_list_anime'?>">
	</form> <!-- end form -->
		
	</div> <!-- end wrap -->
</div>

<?php else : ?>
	nothing here
<?php endif; ?>