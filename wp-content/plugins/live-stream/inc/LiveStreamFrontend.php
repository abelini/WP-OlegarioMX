<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Carga el loader del reproductor en el front-end.
 *
 * Solo se encola un script pequeño que consulta el endpoint REST. La hoja de
 * estilos y hls.js se cargan dinámicamente únicamente cuando hay un evento activo.
 */
final class LiveStreamFrontend
{
    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(): void
    {
        if (is_admin() || is_feed()) {
            return;
        }

        wp_enqueue_script(
            'live-stream',
            LIVE_STREAM_URL . 'assets/live-stream.js',
            [],
            LIVE_STREAM_VERSION,
            [
                'in_footer' => true,
                'strategy'  => 'defer',
            ]
        );

        wp_localize_script('live-stream', 'LiveStreamConfig', [
            'endpoint'     => esc_url_raw(rest_url(LiveStreamRest::NAMESPACE . LiveStreamRest::ROUTE)),
            'assets'       => esc_url_raw(LIVE_STREAM_URL . 'assets/'),
            'version'      => LIVE_STREAM_VERSION,
            'pollInterval' => 60000,
            'strings'      => [
                'live'       => __('EN VIVO', 'live-stream'),
                'default'    => __('Transmisión en vivo', 'live-stream'),
                'loading'    => __('Cargando transmisión…', 'live-stream'),
                'error'      => __('No se pudo cargar la transmisión.', 'live-stream'),
                'retry'      => __('Reintentar', 'live-stream'),
                'unmute'     => __('Activar sonido', 'live-stream'),
                'minimize'   => __('Minimizar', 'live-stream'),
                'expand'     => __('Ampliar', 'live-stream'),
                'close'      => __('Cerrar', 'live-stream'),
                'dialog'     => __('Transmisión en vivo', 'live-stream'),
                'endsAt'     => __('Termina a las %s', 'live-stream'),
            ],
        ]);
    }
}
