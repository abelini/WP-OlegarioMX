<?php
/**
 * Plugin Name:       Live Stream
 * Plugin URI:        https://olegario.mx
 * Description:       Overlay de transmisión en vivo para eventos especiales con reproductor minimizable.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      8.3
 * Author:            Ing. Abel Bottello
 * Text Domain:       live-stream
 * Domain Path:       /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('LIVE_STREAM_VERSION', '1.0.0');
define('LIVE_STREAM_FILE', __FILE__);
define('LIVE_STREAM_DIR', plugin_dir_path(__FILE__));
define('LIVE_STREAM_URL', plugin_dir_url(__FILE__));

require_once LIVE_STREAM_DIR . 'inc/LiveStreamStatus.php';
require_once LIVE_STREAM_DIR . 'inc/LiveStreamState.php';
require_once LIVE_STREAM_DIR . 'inc/LiveStreamProxy.php';
require_once LIVE_STREAM_DIR . 'inc/LiveStreamSettings.php';
require_once LIVE_STREAM_DIR . 'inc/LiveStreamRest.php';
require_once LIVE_STREAM_DIR . 'inc/LiveStreamAdminBar.php';
require_once LIVE_STREAM_DIR . 'inc/LiveStreamFrontend.php';

add_action('plugins_loaded', static function (): void {
    $state = new LiveStreamState();

    (new LiveStreamProxy($state))->register();
    (new LiveStreamSettings($state))->register();
    (new LiveStreamRest($state))->register();
    (new LiveStreamAdminBar($state))->register();
    (new LiveStreamFrontend())->register();
});
