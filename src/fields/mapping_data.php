<?php 	
   
   	$post_type = (get_option('ani_post_type'))?get_option('ani_post_type'):'';
	$anime_genre = (get_option('anime_genre'))?get_option('anime_genre'):'';
	$anime_tag = (get_option('anime_tag'))?get_option('anime_tag'):'';
	$anime_season = (get_option('anime_season'))?get_option('anime_season'):'';
	$anime_year = (get_option('anime_year'))?get_option('anime_year'):'';
	$anime_format = (get_option('anime_format'))?get_option('anime_format'):'';
	$anime_studio = (get_option('anime_studio'))?get_option('anime_studio'):'';
	$staff = (get_option('staff'))?get_option('staff'):'';
	$character = (get_option('character'))?get_option('character'):'';
	$banner = (get_option('banner'))?get_option('banner'):'';
	$romaji = (get_option('romaji'))?get_option('romaji'):'';
	$japanese = (get_option('japanese'))?get_option('japanese'):'';
	$karya_asli = (get_option('karya_asli'))?get_option('karya_asli'):'';	
    $sinopsis = (get_option('sinopsis'))?get_option('sinopsis'):''; 
    $episode = (get_option('episode'))?get_option('episode'):''; 
    $sutradara = (get_option('sutradara'))?get_option('sutradara'):''; 
    $streaming = (get_option('streaming'))?get_option('streaming'):''; 
    // $situs_web = (get_option('situs_web'))?get_option('situs_web'):''; 
    $video_trailer = (get_option('video_trailer'))?get_option('video_trailer'):''; 
    $rating = (get_option('rating'))?get_option('rating'):''; 
    $start_date = (get_option('start_date'))?get_option('start_date'):''; 
    $english = (get_option('english'))?get_option('english'):''; 
    $ex_links = (get_option('ex_links'))?get_option('ex_links'):''; 

 ?>

<div class="autonime">	
	<div class="autonime-wrapper wrap">
		<h1>Mapping Data</h1>
		<form action="options.php" method="POST">
			<?php settings_fields( 'ani_options' ); ?>
					<?php do_settings_sections( 'ani_options' ); ?>
		<div class="autonime-singlepage">
				<h3>Post Type and Taxonomy</h3>
				<hr>
				<div class="autonime-input">
					<label for="ani_post_type">Post Type</label>
					<input type="text" name="ani_post_type" value="<?=$post_type?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Anime Genre</label>
					<input type="text" name="anime_genre" value="<?=$anime_genre?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Anime Year</label>
					<input type="text" name="anime_year" value="<?=$anime_year?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Anime Tag</label>
					<input type="text" name="anime_tag" value="<?=$anime_tag?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Season</label>
					<input type="text" name="anime_season" value="<?=$anime_season?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Format</label>
					<input type="text" name="anime_format" value="<?=$anime_format?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Studio</label>
					<input type="text" name="anime_studio" value="<?=$anime_studio ?>">
				</div>
				<h3>Post Meta</h3>
				<hr>
				<div class="autonime-input">
					<label for="romaji">Staff</label>
					<input type="text" name="staff" value="<?=$staff?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Character</label>
					<input type="text" name="character" value="<?=$character?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Banner</label>
					<input type="text" name="banner" value="<?=$banner?>">
				</div>
				<div class="autonime-input">
					<label for="romaji">Title Romaji</label>
					<input type="text" name="romaji" value="<?=$romaji?>">
				</div>
				<div class="autonime-input">
					<label for="japanese">Title Japanese</label>
					<input type="text" name="japanese" value="<?=$japanese?>">
				</div>
				<div class="autonime-input">
					<label for="english">Title English</label>
					<input type="text" name="english" value="<?=$english?>">
				</div>
				<div class="autonime-input">
					<label for="karya_asli">Karya Asli</label>
					<input type="text" name="karya_asli" value="<?=$karya_asli?>">
				</div>
				<div class="autonime-input">
					<label for="start_date">Start Date</label>
					<input type="text" name="start_date" value="<?=$start_date?>">
				</div>
				<div class="autonime-input">
					<label for="sinopsis">Sinopsis</label>
					<input type="text" name="sinopsis" value="<?=$sinopsis?>">
				</div>
				<div class="autonime-input">
					<label for="episode">Episode</label>
					<input type="text" name="episode" value="<?=$episode?>">
				</div>
				<div class="autonime-input">
					<label for="sutradara">Sutradara</label>
					<input type="text" name="sutradara" value="<?=$sutradara?>">
				</div>
				<div class="autonime-input">
					<label for="streaming">Streaming</label>
					<input type="text" name="streaming" value="<?=$streaming?>">
				</div>
				<!-- <div class="autonime-input">
					<label for="situs_web">Situs Web</label>
					<input type="text" name="situs_web" value="">
				</div> -->
				<div class="autonime-input">
					<label for="video_trailer">Video Trailer</label>
					<input type="text" name="video_trailer" value="<?=$video_trailer ?>">
				</div>
				<div class="autonime-input">
					<label for="rating">Rating</label>
					<input type="text" name="rating" value="<?=$rating?>">
				</div>
				<div class="autonime-input">
					<label for="ex_links">Any External Link</label>
					<input type="text" name="ex_links" value="<?=$ex_links?>">
				</div>				
				<div style="margin-top:35px"></div>				
				<?php submit_button(); ?>							
		</div>
		
		</form> <!-- end form -->
	</div> <!-- end wrap -->
</div>