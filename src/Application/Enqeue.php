<?php 
	namespace PXA\Application;

	class Enqeue{
		public function initialize(){
			add_action('admin_enqueue_scripts',function(){
				    wp_enqueue_style( 'autonime-style', PXA_PLUGIN_URL . '/src/autonime.css' );
				    wp_enqueue_script( 'autonime-script', PXA_PLUGIN_URL . '/src/autonime.js' );
				    wp_localize_script( 'autonime-script', 'myAjax', array( 'ajaxurl' => admin_url( 'admin-ajax.php' )));  
			});

			add_action('wp_enqueue_scripts',function(){
				    wp_enqueue_style( 'autonime-front', PXA_PLUGIN_URL . '/src/fields/autonime_front.css' );				    
			});
		}
	}