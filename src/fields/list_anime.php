<?php 

$years = [];
$y = 0;
while($y < 20){
	$years[(date('Y')+1)-$y]=(date('Y')+1)-$y;
	$y++;
}

$search        = isset( $_POST['search_anime'] ) ? sanitize_text_field( wp_unslash( $_POST['search_anime'] ) ) : '';
$filter_season =  isset( $_POST['filter_season'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_season'] ) ) : '';
$filter_format =  isset( $_POST['filter_format'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_format'] ) ) : '';
$filter_year =  isset( $_POST['filter_year'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_year'] ) ) : '';

	$anime_query = array(
		'post_type'=>(get_option('ani_post_type'))?get_option('ani_post_type'):'anime',
		'posts_per_page'=>$this->page,				
		'paged'=>(int)$_GET['paged']
	);

	if($search){
		$anime_query['s']=$search;
	}


	if($filter_format){
		$anime_query['tax_query'][] = array(
            'taxonomy' => (get_option('anime_format'))?get_option('anime_format'):'format',
            'terms'=>$filter_format
		);
	}
	if($filter_season){
		$anime_query['tax_query'][] = array(
            'taxonomy' => (get_option('anime_season'))?get_option('anime_season'):'musim',
            'terms'=>$filter_season
		);
	}
	if($filter_year){
		$anime_query['tax_query'][] = array(			
            'taxonomy' => (get_option('anime_year'))?get_option('anime_year'):'anime_year',
            'field'=>'slug',
            'terms'=>$filter_year
		);
	}
	$animes = new WP_Query($anime_query);	
?>


<div class="autonime">
	<div class="autonime-wrapper wrap">
		<h1>List Imported Anime</h1>
	</div> <!-- end wrap -->
	<form action="" method="POST">
		<div class="autonime-filter">
			<div class="autonime-search">
				<label for="search">Search</label>
				<input type="text" name="search_anime" placeholder="search anime..." value="<?=esc_attr( $search )?>">
			</div>			
				<div class="fld-filter filtering">
					<label for="filter_format">Format</label>
					<select name="filter_format" id="filter_format">
						<option value="">- Pilih Format -</option>
						<?php foreach ($this->format as $key => $format) : ?>
							<option value="<?=$format->term_id?>" <?=($filter_format == $format->term_id?'selected':'')?> ><?=$format->name?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="fld-filter filtering">
					<label for="filter_season">Season</label>
					<select name="filter_season" id="filter_season">
						<option value="">- Pilih Season -</option>
						<?php foreach ($this->season as $key => $season) : ?>
							<option value="<?=$season->term_id?>" <?=($filter_season == $season->term_id?'selected':'')?> ><?=$season->name?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="fld-filter filtering">
					<label for="filter_year">Year</label>
					<select name="filter_year" id="filter_year">
						<option value="">- Pilih Year -</option>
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
			<?php if($animes->have_posts()) :  
				while($animes->have_posts()) : $animes->the_post();  
					$id = get_the_ID();		
					$title = get_the_title();
					$anime_id = get_post_meta($id,'animeID',true);													
			?>
			<div class="autonime-list">
					<div class="autonime-box">
						<div class="img-wrapper">
						<a href="admin.php?page=import_anime&id=<?=$anime_id?>" title="go to import page">
							<?php the_post_thumbnail('medium'); ?>
						</a>
						</div>
						<div class="title"><h3><a style="color:<?=$color?>;text-decoration: none;" href="admin.php?page=import_anime&id=<?=$anime_id?>" title="go to import page"><?=$title?></a></h3></div>
					</div>				
			</div>
		<?php endwhile; ?>
			 <?php else : ?>
			 	<div class="no-found-data">
			 		Your data not found
			 	</div>
			 <?php endif ; ?>
		</div>
	</div>
	<div class="pagination">
    <?php 
        echo paginate_links( array(
            'base'         => str_replace( 999999999, '%#%', esc_url( get_pagenum_link( 999999999 ) ) ),
            'total'        => $animes->max_num_pages,
            'current'      => max( 1, (int)$_GET['paged'] ),
            'format'       => '?paged=%#%'            
        ) );
    ?>
</div>
</div>