<?php  
$translator_api = (get_option('translator_key'))?get_option('translator_key'):'';
$d_feature = (get_option('d_feature'))?get_option('d_feature'):'';
$d_banner = (get_option('d_banner'))?get_option('d_banner'):'';
?>

<div class="autonime">
	<div class="autonime-wrapper wrap">
		<h1>Setting API</h1>
		<form action="options.php" method="POST">
			<?php settings_fields( 'ani_api' ); ?>
			<?php do_settings_sections( 'ani_api' ); ?>
		<div class="autonime-singlepage">
				<div class="autonime-input">
					<label for="translator_key">Translator API Key</label>
					<input type="text" name="translator_key" value="<?=$translator_api?>">
				</div>
				<div class="autonime-input">
					<label for="d_feature">Default Feature Image</label>
					<input type="text" name="d_feature" value="<?=$d_feature?>">
				</div>
				<div class="autonime-input">
					<label for="d_banner">Default Banner Image</label>
					<input type="text" name="d_banner" value="<?=$d_banner?>">
				</div>
				<div style="margin-top:35px"></div>
				<?php submit_button(); ?>								
		</div>
		
		</form> <!-- end form -->
	</div> <!-- end wrap -->
</div>