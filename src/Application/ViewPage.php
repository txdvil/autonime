<?php 

	namespace PXA\Application;

	use PXA\Contract\PageContract;
  use \Google\Cloud\Translate\TranslateClient;

	class ViewPage implements PageContract{
		public $pages = array();
		public $subpages = array();
    private $page = 24;
    private $format = [];    
    private $season = [];        

		public function initialize(){
			add_action('admin_menu',array($this,'add_admin_menu'));

			$this->pages = array(
			array(
				'page_title'=>'View Anime',
				'menu_title'=>'Anime API',
				'capability'=>'manage_options',
				'menu_slug'=>'view_anime',
				'callback'=>array($this,'view_anime_page') ,
				'icon_url'=>'dashicons-store',
				'position'=>110
			)
		);			

			$this->subpages = array(
			array(
				'parent_slug'=>'pexadesgin_admin',
				'page_title'=>'Import Anime',
				'menu_title'=>'Import Anime',
				'capability'=>'manage_options',
				'menu_slug'=>'import_anime',
				'callback'=>array($this,'import_anime_page')				
			),array(
            'parent_slug'=>'view_anime',
            'page_title'=>'List Anime',
            'menu_title'=>'List Anime',
            'capability'=>'manage_options',
            'menu_slug'=>'autonime_list_anime',
            'callback'=>array($this,'list_anime_page')          
         ),array(
            'parent_slug'=>'view_anime',
            'page_title'=>'Mapping Data',
            'menu_title'=>'Mapping Data',
            'capability'=>'manage_options',
            'menu_slug'=>'mapping_data',
            'callback'=>array($this,'mapping_data_page')          
         ),array(
            'parent_slug'=>'view_anime',
            'page_title'=>'Setting API',
            'menu_title'=>'Setting API',
            'capability'=>'manage_options',
            'menu_slug'=>'autonime_setting_api',
            'callback'=>array($this,'setting_api_page')          
         ));

			
			add_action("wp_ajax_import_anime", array($this,"import_anime"));
			add_shortcode('external_streaming',array($this,'custom_shortcode')); 

      $this->settings();

		
		}



		public function settings(){
      add_action( 'admin_init', array($this,'register_anime_mapping' ));
      
		}

    public function register_anime_mapping(){

      $this->format = get_terms(
          array(
            'taxonomy'=>(get_option('anime_format'))?get_option('anime_format'):'format',
            'hide_empty'=>false)
      );      

      $this->season = get_terms(
        array(
          'taxonomy'=>(get_option('anime_season'))?get_option('anime_season'):'musim',
          'hide_empty'=>false)
      );      

      // register option

      register_setting( 'ani_options', 'ani_post_type' );
      register_setting( 'ani_options', 'anime_genre' );
      register_setting( 'ani_options', 'anime_year' );      
      register_setting( 'ani_options', 'anime_tag' );      
      register_setting( 'ani_options', 'anime_season' );      
      register_setting( 'ani_options', 'anime_format' );      
      register_setting( 'ani_options', 'anime_studio' );      
      register_setting( 'ani_options', 'staff' );      
      register_setting( 'ani_options', 'character');      
      register_setting( 'ani_options', 'banner');      
      register_setting( 'ani_options', 'romaji');      
      register_setting( 'ani_options', 'japanese');      
      register_setting( 'ani_options', 'english');      
      register_setting( 'ani_options', 'karya_asli');      
      register_setting( 'ani_options', 'start_date');      
      register_setting( 'ani_options', 'sinopsis');      
      register_setting( 'ani_options', 'episode');      
      register_setting( 'ani_options', 'sutradara');      
      register_setting( 'ani_options', 'streaming');      
      register_setting( 'ani_options', 'situs_web');      
      register_setting( 'ani_options', 'video_trailer');      
      register_setting( 'ani_options', 'rating');      
      register_setting( 'ani_options', 'ex_links');

      //register 
      register_setting('ani_api','translator_key');
      register_setting('ani_api','d_feature');
      register_setting('ani_api','d_banner');
    }

    public function custom_shortcode($attr){

      $a = shortcode_atts( array(
        'id' => '',
      ), $attr );                     
      $links = explode(',',esc_html(get_post_meta($a['id'],'streaming',true)));            
      $html = '<ul class="external_link__List">';
      foreach ($links as $link) { 
        $linkin = explode('|',$link);  
        $html .= sprintf('<li><a target="_blank" rel="nofollow noreferrer" href="%s">%s</a></li>',str_replace('&lt;/p&gt;','',$linkin[1]),str_replace('&lt;p&gt;','',(string)$linkin[0]));
      }
      $html .= '</ul>';      

      return $html;

    }

		public function add_admin_menu(){
			foreach ($this->pages as $page) {			
			add_menu_page($page['page_title'],$page['menu_title'],$page['capability'],$page['menu_slug'],$page['callback'],$page['icon_url'],$page['position']);
		}
		foreach ($this->subpages as $page) {			
			add_submenu_page($page['parent_slug'],$page['page_title'],$page['menu_title'],$page['capability'],$page['menu_slug'],$page['callback']);
		}
		}

		public function view_anime_page(){			
			require_once dirname(__FILE__).'/../fields/view_anime.php';
		}

    public function list_anime_page(){     
      require_once dirname(__FILE__).'/../fields/list_anime.php';
    }

		public function import_anime_page(){			
			require_once dirname(__FILE__).'/../fields/import_anime.php';
		}

      public function mapping_data_page(){         
         require_once dirname(__FILE__).'/../fields/mapping_data.php';
      }

      public function setting_api_page(){         
         require_once dirname(__FILE__).'/../fields/setting_api.php';
      }

		public function import_anime(){
			if ( !isset($_REQUEST['nonce']) || !wp_verify_nonce( $_REQUEST['nonce'], "_token") || !current_user_can('manage_options') ) {
      			exit("not authorized");
   			}
        $result = $this->do_import( (array) $_POST['data'] );
        echo json_encode($result);
        die;
		}

    /**
     * Proses import satu anime. Dipakai oleh import manual (AJAX) dan Auto Import (cron).
     * $data harus dalam bentuk "slashed" (seperti $_POST), $opts:
     *   - author : ID user penulis (default: user yang sedang login)
     *   - status : status post baru (default: draft)
     *   - auto   : true kalau berasal dari Auto Import
     * @return array ['message'=>..., 'code'=>'200', 'id'=>post_id]
     */
    public function do_import( $data, $opts = array() ){
        // fungsi admin yang tidak otomatis dimuat saat WP-Cron
        require_once ABSPATH . 'wp-admin/includes/post.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        // post type & taxonomy
        $post_type = (get_option('ani_post_type'))?get_option('ani_post_type'):'anime';
        $anime_tags = (get_option('anime_tag'))?get_option('anime_tag'):'anime_tags';      
        $anime_genre = (get_option('anime_genre'))?get_option('anime_genre'):'anime_genres';      
        $anime_format = (get_option('anime_format'))?get_option('anime_format'):'format';     
        $anime_season = (get_option('anime_season'))?get_option('anime_season'):'musim';      
        $anime_year = (get_option('anime_year'))?get_option('anime_year'):'anime_year';      
        $anime_studio = (get_option('anime_studio'))?get_option('anime_studio'):'studi_animasi';    
        // post meta
        $meta_staff = (get_option('staff'))?get_option('staff'):'staff';
        $meta_character = (get_option('character'))?get_option('character'):'karakter';
        $meta_banner = (get_option('banner'))?get_option('banner'):'header';
        $meta_romaji = (get_option('romaji'))?get_option('romaji'):'romaji';
        $meta_japanese = (get_option('japanese'))?get_option('japanese'):'japanese';
        $meta_karya_asli = (get_option('karya_asli'))?get_option('karya_asli'):'karya_asli';
        $meta_sinopsis = (get_option('sinopsis'))?get_option('sinopsis'):'sinopsis';
        $meta_episode = (get_option('episode'))?get_option('episode'):'episode';
        $meta_sutradara = (get_option('sutradara'))?get_option('sutradara'):'sutradara';
        $meta_streaming = (get_option('streaming'))?get_option('streaming'):'streaming';
        $meta_situs_web = (get_option('situs_web'))?get_option('situs_web'):'situs_web';
        $meta_video_trailer = (get_option('video_trailer'))?get_option('video_trailer'):'video_trailer';
        $meta_rating = (get_option('rating'))?get_option('rating'):'rating';
        $meta_english = (get_option('english'))?get_option('english'):'english';
        $meta_start_date = (get_option('start_date'))?get_option('start_date'):'start_date';
        $meta_ex_links = (get_option('ex_links'))?get_option('ex_links'):'any_external_link';
            


   			// fill data
   			$slug_tag = [];
   			$tags = explode(',',$data['tags']);
   			foreach ($tags as $tag) {
   				array_push($slug_tag, $this->slugify($tag));
   				if(!term_exists($tag,$anime_tags)){
   					$args = ['slug'=>$this->slugify($tag)];
   					wp_insert_term($tag,$anime_tags,$args);
   				}
   			}
   			$genres = explode(',',$data['genres']);   
   			$slug_genre = [];			
   			foreach ($genres as $genre) {
   				array_push($slug_genre, $this->slugify($genre));
   				if(!term_exists($genre,$anime_genre)){   					
   					$args_genre = ['slug'=>$this->slugify($genre)];
   					wp_insert_term($genre,$anime_genre,$args_genre);
   				}
   			}
   			$format = $data['format'];
   			if(!term_exists($format,$anime_format)){
   				$args_format = ['slug'=>$this->slugify($format)];
   				wp_insert_term($format,$anime_format,$args_format);
   			}
   			$season = $data['season'];   			
   			if(!term_exists($season,$anime_season)){
   				$args_season = ['slug'=>$this->slugify($season)];
   				wp_insert_term($season,$anime_season,$args_season);
   			}
            $year = $data['year'];            
            if(!term_exists($year,$anime_year)){
               $args_year = ['slug'=>$this->slugify($year)];
               wp_insert_term($year,$anime_year,$args_year);
            }
   			$studio = $data['studio'];
   			if(!term_exists($studio,$anime_studio)){
   				$args_studio = ['slug'=>$this->slugify($studio)];
   				wp_insert_term($studio,$anime_studio,$args_studio);
   			}

   			//  insert post 
   			$title = $data['romaji'];
   			$native = $data['native'];
        $english = $data['english'];
   			$karya_asli = $data['karya'];
   			$sinopsis = $data['sinopsis'];
   			$episode = $data['episode'];
   			$sutradara = $data['sutradara'];
   			$streaming = $data['eksternal_link'];   		
   			$trailer = $data['trailer'];
   			$rating = $data['rating'];
   			$banner = $data['imageBanner'];
   			$cover = $data['imageCover'];
        $start_date = $data['startDate'];
        $animeID = $data['animeID']; 

        $newStreaming = '';        
        foreach ((array)$streaming as $key => $stream) {
                 $newStreaming .= $stream['site'].'|'.$stream['url'].',';                 
               }                 
        
   			$status = !empty($opts['status']) ? $opts['status'] : 'draft';
   			$user_id = !empty($opts['author']) ? (int) $opts['author'] : get_current_user_id();
   			$staffs = explode('|',$data['staff']);  
   			$staff = array_reduce($staffs, function($a,$b){
   				$eb = explode(':',$b);
   				$role = '<strong>'.$eb[0].'</strong>';
   				$person = '<span>'.(isset($eb[1])?$eb[1]:'').'</span>';
   				$roleperson = '<div>'.$role.'<span class="sepa_rator"> : </span>'.$person.'</div>';
   				$staff = $a.$roleperson;
   				return $staff;
   			});
   			$characters = $data['character'];
   			$char = array_reduce((array)$characters, function($c,$d){   				
   				$name = '<h3>'.$d['seiyuu'].' <span class="sepa_rator">sebagai</span> <span class="seiyuu">'.$d['name'].'</span></h3>';
   				$image = '<img src="'.$d['image'].'" alt="'.$d['name'].'"/>';
   				$nameimage = '<div>'.$name.'</br>'.$image.'</div>';
   				$char = $c.$nameimage;
   				return $char;
   			});

        $target = 'id';
        $source = 'en';
        // Terjemahan sinopsis ke bahasa Indonesia (Claude / Google, lihat menu Terjemahan)
        $result = array( 'text' => wp_slash( Translator::synopsis( wp_unslash( $sinopsis ) ) ) );

               $char = sprintf('<div class="character_anime">%s</div>',$char);
               $staff = sprintf('<div class="staff_anime">%s</div>',$staff);


   			    $meta_input = array(
   					$meta_staff=>$staff,
   					$meta_romaji=>$title,
   					$meta_japanese=>$native,
            $meta_english=>$english,
   					$meta_karya_asli=>$karya_asli,
   					$meta_sinopsis=>$result['text'],
   					$meta_episode=>$episode,
   					$meta_sutradara=>$sutradara,
   					$meta_streaming=>rtrim($newStreaming,','),   					
   					$meta_video_trailer=>$trailer,
   					$meta_rating=>$rating,
   					$meta_character=>$char,   					
            $meta_start_date=>$start_date,            
            'animeID'=>$animeID,
            '_yoast_wpseo_focuskw'=>$title,
   				);

   			$args_post = [
   				'post_author'=>$user_id,
   				'post_title'=>$title,
   				'post_type'=>$post_type,   				
   				'post_status'=>$status,
   				'post_content'=> '',
   				'meta_input'=> $meta_input
   			]; 

   			if(!post_exists( $title,'','',$post_type)){ 
   				$id = wp_insert_post($args_post);
          $shortcode_link = '[external_streaming id="'.$id.'"]';
          add_post_meta($id,$meta_ex_links,$shortcode_link);
          if(!empty($opts['auto'])){
            add_post_meta($id,'_autonime_auto',1);
          }
   				wp_set_object_terms( $id, $slug_genre, $anime_genre );
   				wp_set_object_terms( $id, $this->slugify($format), $anime_format );
   				wp_set_object_terms( $id, $this->slugify($season), $anime_season );
          wp_set_object_terms( $id, $this->slugify($year), $anime_year );
   				wp_set_object_terms( $id, $this->slugify($studio), $anime_studio );
   				wp_set_object_terms( $id, $slug_tag, $anime_tags );
          // tags
          wp_set_post_tags( $id, array(strtolower($title),strtolower($english),strtolower($native)));         

          
   				//insert image
          if($cover){
   				 $attach_id = $this->insertImage($cover,$title,$id);  
          }else{
            set_post_thumbnail($id,get_option('d_feature'));
          }
   				//insert banner
          if($banner){
   				 $banner_id = $this->insertImage($banner,$title,$id,'banner');		
          }else{
            add_post_meta($id, (get_option('banner'))?get_option('banner'):'header', get_option('d_banner'));
          }

   				return ['message'=>'Sukses Input','code'=>'200','id'=>$id];
   			}else{
               // update data  exists title
               $page = get_page_by_title($title,OBJECT,$post_type);
               $id = $page->ID;               
               $shortcode_link = '[external_streaming id="'.$id.'"]';                             
               // update_post_meta($id,$meta_ex_links,$shortcode_link);
               wp_set_object_terms( $id, $slug_genre, $anime_genre );
               wp_set_object_terms( $id, $this->slugify($format), $anime_format );
               wp_set_object_terms( $id, $this->slugify($season), $anime_season );
               wp_set_object_terms( $id, $this->slugify($year), $anime_year );
               wp_set_object_terms( $id, $this->slugify($studio), $anime_studio );
               wp_set_object_terms( $id, $slug_tag, $anime_tags );
               // tags
               wp_set_post_tags( $id, array(strtolower($title),strtolower($english),strtolower($native)));   

               
                if($cover == ''){
                  set_post_thumbnail($id,get_option('d_feature'));        
                }else{

                    $image_data = file_get_contents( $cover);                    
                    $checkext = wp_check_filetype(basename($cover),null);                  
                    $image_name = 'cover-'.sanitize_text_field(strtolower($this->slugify($title))).'.'.$checkext['ext'];                    
                    $thumb_id = get_post_thumbnail_id($id);                    
                    $exists_title = basename(get_attached_file($thumb_id));  

                    if($image_name == $exists_title){
                      set_post_thumbnail($id,$thumb_id);
                    }else{
                      $this->insertImage($cover,$title,$id); 
                    } 
                }

                if($banner == ''){
                    update_post_meta($id, (get_option('banner'))?get_option('banner'):'header', get_option('d_banner'));
                    update_post_meta($id, (get_option('banner'))?'_pods_'.get_option('banner'):'_pods_header', array(get_option('d_banner')));
                }else{
                  $header = (get_option('banner'))?get_option('banner'):'header';
                  $header_pods = (get_option('banner'))?'_pods_'.get_option('banner'):'_pods_header';
                  $banner_data = file_get_contents( $banner);
                  $checkext_banner = wp_check_filetype(basename($banner),null);
                  $banner_name = 'banner-'.sanitize_text_field(strtolower($this->slugify($title))).'.'.$checkext_banner['ext'];
                  $banner_meta = get_post_meta($id,$header,true);
                  $banner_id = $banner_meta['ID'];
                  $exists_b_title = basename(get_attached_file($banner_id));  

                  if($banner_name == $exists_b_title){
                    update_post_meta($id, $header, $banner_id);
                    update_post_meta($id, $header_pods, $banner_id);
                  }else{
                    $this->insertImage($banner,$title,$id,'banner'); 
                  }  
                }  

              unset($meta_input[$meta_sinopsis]);
              unset($meta_input[$meta_streaming]);
              unset($meta_input[$meta_video_trailer]);
                              
              
            $args_post = [
               'ID'=>$id,
               'post_title'=>$title,
               'post_content'=> '',
               'meta_input'=> $meta_input
            ];
               wp_update_post( $args_post);
   				return ['message'=>'Update Data','code'=>'200','id'=>$id];
   			} 
		}

		public function slugify($text){			
  			$text = preg_replace('~[^\pL\d]+~u', '-', $text);
  			$text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
  			$text = preg_replace('~[^-\w]+~', '', $text);
  			$text = trim($text, '-');
  			$text = preg_replace('~-+~', '-', $text);
  			$text = strtolower($text);
  			if (empty($text)) {
    			return 'n-a';
  			}
  			
  			return $text;
		}

		public function insertImage($data,$data_name,$id,$type = 'feature'){			
			$wp_upload_dir = wp_upload_dir();
			$image_data = file_get_contents( $data );
			$checkext = wp_check_filetype(basename($data),null);
			$image_name = ($type == 'feature')?'cover-':'banner-';

			if ( wp_mkdir_p( $wp_upload_dir['path'] ) ) {
			  $file = $wp_upload_dir['path'] . '/' . sanitize_text_field($image_name.strtolower($this->slugify($data_name))) . '.' . $checkext['ext'];
			}
			else {
			  $file = $wp_upload_dir['basedir'] . '/' . sanitize_text_field($image_name.strtolower($this->slugify($data_name))) . '.' . $checkext['ext'];;
			}

			file_put_contents( $file, $image_data );

			$wp_filetype = wp_check_filetype( $file, null );

			$attachment_data = array(
			    'post_mime_type' => $wp_filetype['type'],
			    'post_title' =>  sanitize_text_field('Cover '.ucfirst($data_name)),
			    'post_content' => '',
			    'post_status' => 'inherit',
			    'guid' => $wp_upload_dir['url'].'/'.sanitize_text_field($image_name.strtolower($this->slugify($data_name))).'.'.$wp_filetype['ext'],
			);			

			$attach_id = wp_insert_attachment( $attachment_data, $file, $id );
			require_once( ABSPATH . 'wp-admin/includes/image.php' );
			$attach_data = wp_generate_attachment_metadata( $attach_id, $file );
			wp_update_attachment_metadata( $attach_id, $attach_data );
			if($type == 'feature'){
				set_post_thumbnail( $id, $attach_id );
      }
			else{
				update_post_meta($id, (get_option('banner'))?get_option('banner'):'header', $attach_id);
        update_post_meta($id, (get_option('banner'))?'_pods_'.get_option('banner'):'_pods_header', array($attach_id));
      }

			return $attach_id;
		}
	}