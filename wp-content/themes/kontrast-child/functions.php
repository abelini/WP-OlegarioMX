<?php
declare(strict_types=1);

add_filter('widget_text', 'do_shortcode');

add_action('wp_enqueue_scripts', function(){
	wp_enqueue_style('parent-style', get_template_directory_uri() . '/style.css', [],  wp_get_theme()->parent()->get('Version'));
});

require_once get_stylesheet_directory() . '/inc/classes/AsyncShortcodeManager.php';
require_once get_stylesheet_directory() . '/inc/classes/YoutubeShortcodeManager.php';
require_once get_stylesheet_directory() . '/inc/classes/WeatherShortcodeManager.php';
require_once get_stylesheet_directory() . '/inc/classes/IssuuShortcodeManager.php';
require_once get_stylesheet_directory() . '/inc/classes/AsyncShortcodeLoader.php';

require_once get_stylesheet_directory() . '/inc/classes/RestAPIEndpoint.php';
require_once get_stylesheet_directory() . '/inc/classes/LaPlebonaScheduleEndpoint.php';

require_once get_stylesheet_directory() . '/inc/classes/RadioMetadataEndpoint.php';
require_once get_stylesheet_directory() . '/inc/classes/RadioShortcodeManager.php';

add_action('init', function() {
    $youtubeManager = new YoutubeShortcodeManager();
    $youtubeManager->register();
    $youtubeManager->registerRestRoute();

    $weatherManager = new WeatherShortcodeManager();
    $weatherManager->register();
    $weatherManager->registerRestRoute();

    $issuuManager = new IssuuShortcodeManager();
    $issuuManager->register();
    $issuuManager->registerRestRoute();

    $asyncLoader = new AsyncShortcodeLoader();
    $asyncLoader->register();
    
    $laPlebonaEndpoint = new LaPlebonaScheduleEndpoint();
    $laPlebonaEndpoint->register();
	
	$radioManager = new RadioShortcodeManager();
	$radioManager->register();

	$radioMetadataEndpoint = new RadioMetadataEndpoint();
	$radioMetadataEndpoint->register();
});

add_action('login_enqueue_scripts', function() : void {
	print('
	<style type="text/css">
		body.login div#login h1 a{background-image:url(https://olegario.mx/wp-content/uploads/2021/01/sitelogo.png);height:84px;padding-bottom:12px;background-size:contain;margin:0;width:auto;}
		body.login{background:#000;} body.login div#login{padding:8% 0 0;}
		body.login div#login p#nav, body.login div#login p#backtoblog {display:none;}
    </style>
    ');
});