<?php 
namespace PXA;

class Bootstrap{
	public static function get_services(){
		return [
			Application\ViewPage::class,
			Application\Enqeue::class,
			Application\AutoImport::class,
			Application\ArchivePage::class,
			Application\ContentTypes::class,
			Application\AnimeFields::class,
			Application\SinglePage::class,
			Application\Translator::class,
			Application\ArticleCards::class,
			Application\InlineCards::class,
			Application\Completeness::class,
			Application\MentionScanner::class,
			Application\GithubUpdater::class
		];
	}

	public static function execute(){
		foreach (self::get_services() as $class) {
			$service = self::intantiate($class);
			if(method_exists($service, 'initialize')){
				$service->initialize();
			}
		}
	}

	public static function intantiate($class){
		return new $class();
	}
}