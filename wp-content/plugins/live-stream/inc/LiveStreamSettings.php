<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Página de ajustes y acciones de administración.
 */
final class LiveStreamSettings
{
    public const string PAGE   = 'live-stream';
    public const string GROUP  = 'live_stream_group';
    public const string ACTION = 'live_stream_stop';

    public function __construct(private readonly LiveStreamState $state)
    {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_setting']);
        add_action('admin_post_' . self::ACTION, [$this, 'handle_stop']);
        add_filter('plugin_action_links_' . plugin_basename(LIVE_STREAM_FILE), [$this, 'action_links']);
    }

    public function add_menu(): void
    {
        add_options_page(
            __('Transmisión en vivo', 'live-stream'),
            __('Transmisión en vivo', 'live-stream'),
            'manage_options',
            self::PAGE,
            [$this, 'render']
        );
    }

    public function register_setting(): void
    {
        register_setting(self::GROUP, LiveStreamState::OPTION, [
            'type'              => 'array',
            'sanitize_callback' => [$this, 'sanitize'],
            'default'           => LiveStreamState::defaults(),
        ]);
    }

    /**
     * Valida y normaliza los datos del formulario.
     *
     * @param mixed $input
     * @return array<string,mixed>
     */
    public function sanitize(mixed $input): array
    {
        $current = LiveStreamState::stored();
        $input   = is_array($input) ? $input : [];

        $settings = $current;

        // Guardar los ajustes reactiva el evento: se limpia cualquier "detener" previo.
        $settings['stopped_for_start'] = '';
        $settings['title']             = sanitize_text_field((string) ($input['title'] ?? ''));
        $settings['enabled']           = !empty($input['enabled']);

        $raw_url      = trim((string) ($input['stream_url'] ?? ''));
        $url_rejected = false;

        if ($raw_url !== '' && !self::is_valid_stream_url($raw_url)) {
            add_settings_error(
                'live_stream',
                'live_stream_url',
                __('La URL del stream no es válida. Debe comenzar con http:// o https:// e incluir un dominio.', 'live-stream'),
                'error'
            );
            $raw_url      = (string) $current['stream_url'];
            $url_rejected = true;
        } elseif ($raw_url !== '' && !preg_match('/\.m3u8(?:[?#].*)?$/i', $raw_url)) {
            add_settings_error(
                'live_stream',
                'live_stream_m3u8',
                __('Aviso: la URL no termina en .m3u8. Verifica que apunte a un manifiesto HLS.', 'live-stream'),
                'warning'
            );
        }

        if ($raw_url !== '' && str_starts_with(strtolower($raw_url), 'http://')) {
            add_settings_error(
                'live_stream',
                'live_stream_http_proxy',
                __('La URL usa HTTP. El plugin la servirá mediante un proxy interno HTTPS para evitar bloqueos de contenido mixto en el navegador.', 'live-stream'),
                'warning'
            );
        }

        $settings['stream_url'] = $raw_url !== '' ? esc_url_raw($raw_url) : '';

        $start = trim((string) ($input['start_local'] ?? ''));

        if ($start !== '' && LiveStreamState::parse_datetime($start) === null) {
            add_settings_error(
                'live_stream',
                'live_stream_start',
                __('La fecha y hora no son válidas. Se conservó la anterior.', 'live-stream'),
                'error'
            );
            $start = (string) $current['start_local'];
        }

        $settings['start_local'] = $start;

        if (!$url_rejected && $settings['enabled'] && ($settings['stream_url'] === '' || $settings['start_local'] === '')) {
            add_settings_error(
                'live_stream',
                'live_stream_incomplete',
                __('Para activar la transmisión debes indicar la fecha/hora y la URL del stream.', 'live-stream'),
                'error'
            );
            $settings['enabled'] = false;
        }

        return $settings;
    }

    /**
     * Valida una URL de reproducción (no una petición del servidor).
     *
     * No se usa wp_http_validate_url() porque es el validador anti-SSRF de la
     * HTTP API y rechaza puertos legítimos de streaming (solo permite 80, 443 y 8080).
     */
    private static function is_valid_stream_url(string $url): bool
    {
        $parts = wp_parse_url($url);

        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = (string) ($parts['host'] ?? '');

        return $host !== '' && in_array($scheme, ['http', 'https'], true);
    }

    /**
     * "Detener ahora": desactiva el evento actual sin perder la configuración.
     */
    public function handle_stop(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('No tienes permisos para realizar esta acción.', 'live-stream'),
                '',
                ['response' => 403]
            );
        }

        check_admin_referer(self::ACTION);

        $settings = LiveStreamState::stored();

        // Detener desactiva la transmisión y conserva la configuración.
        $settings['enabled'] = false;

        if ($settings['start_local'] !== '') {
            $settings['stopped_for_start'] = $settings['start_local'];
        }

        LiveStreamState::update($settings);

        $redirect = wp_get_referer();

        if ($redirect === false || $redirect === '') {
            $redirect = admin_url('options-general.php?page=' . self::PAGE);
        }

        wp_safe_redirect(add_query_arg('live_stream_msg', 'stopped', $redirect));
        exit;
    }

    /**
     * @param array<int,string> $links
     * @return array<int,string>
     */
    public function action_links(array $links): array
    {
        $links[] = sprintf(
            '<a href="%s">%s</a>',
            esc_url(admin_url('options-general.php?page=' . self::PAGE)),
            esc_html__('Ajustes', 'live-stream')
        );

        return $links;
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = LiveStreamState::stored();
        $status   = $this->state->status();
        $start    = $this->state->start();
        $end      = $this->state->end();
        $format   = 'd/m/Y H:i';

        $start_label = $start ? $start->format($format) : '—';
        $end_label   = $end ? $end->format($format) : '—';
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Transmisión en vivo', 'live-stream'); ?></h1>

            <?php if (isset($_GET['live_stream_msg']) && is_string($_GET['live_stream_msg']) && sanitize_key(wp_unslash($_GET['live_stream_msg'])) === 'stopped') : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('La transmisión se detuvo para todos los visitantes.', 'live-stream'); ?></p>
                </div>
            <?php endif; ?>

            <?php settings_errors(); ?>

            <div class="live-stream-status" style="border-left-color:<?php echo esc_attr($status->color()); ?>;">
                <p style="margin:0 0 6px;">
                    <strong style="color:<?php echo esc_attr($status->color()); ?>;">
                        <?php echo esc_html($status->label()); ?>
                    </strong>
                </p>
                <p style="margin:0 0 4px;">
                    <?php
                    printf(
                        /* translators: 1: fecha de inicio, 2: fecha de fin */
                        esc_html__('Ventana en vivo: %1$s a %2$s (3 horas).', 'live-stream'),
                        esc_html($start_label),
                        esc_html($end_label)
                    );
                    ?>
                </p>
                <p style="margin:0;">
                    <?php echo esc_html($this->describe_status($status)); ?>
                </p>
                <p style="margin:8px 0 0;color:#646970;">
                    <?php
                    printf(
                        /* translators: 1: hora actual, 2: zona horaria */
                        esc_html__('Hora actual del sitio: %1$s (%2$s).', 'live-stream'),
                        esc_html(wp_date($format)),
                        esc_html(wp_timezone_string())
                    );
                    ?>
                </p>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
                <?php settings_fields(self::GROUP); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">
                            <label for="live-stream-title"><?php esc_html_e('Título de la transmisión', 'live-stream'); ?></label>
                        </th>
                        <td>
                            <input
                                type="text"
                                id="live-stream-title"
                                class="regular-text"
                                name="live_stream[title]"
                                value="<?php echo esc_attr($settings['title']); ?>"
                                maxlength="140"
                                autocomplete="off"
                            >
                            <p class="description">
                                <?php esc_html_e('Se muestra arriba del reproductor.', 'live-stream'); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="live-stream-start"><?php esc_html_e('Fecha y hora', 'live-stream'); ?></label>
                        </th>
                        <td>
                            <input
                                type="datetime-local"
                                id="live-stream-start"
                                name="live_stream[start_local]"
                                value="<?php echo esc_attr($settings['start_local']); ?>"
                            >
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: %s: zona horaria del sitio */
                                    esc_html__('Hora de inicio en la zona horaria (%s).', 'live-stream'),
                                    esc_html(wp_timezone_string())
                                );
                                ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="live-stream-url"><?php esc_html_e('URL del stream', 'live-stream'); ?></label>
                        </th>
                        <td>
                            <input
                                type="url"
                                id="live-stream-url"
                                class="large-text code"
                                name="live_stream[stream_url]"
                                value="<?php echo esc_attr($settings['stream_url']); ?>"
                                placeholder="http://example.com:8080/live/stream.m3u8"
                                autocomplete="off"
                                spellcheck="false"
                            >
                            <p class="description">
                                <?php esc_html_e('URI de stream en formato HLS (.m3u8). Si usas HTTP, el plugin lo proxeará por HTTPS automáticamente para evitar contenido mixto.', 'live-stream'); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><?php esc_html_e('Activación', 'live-stream'); ?></th>
                        <td>
                            <label for="live-stream-enabled">
                                <input
                                    type="checkbox"
                                    id="live-stream-enabled"
                                    name="live_stream[enabled]"
                                    value="1"
                                    <?php checked($settings['enabled']); ?>
                                >
                                <?php esc_html_e('Activar la transmisión', 'live-stream'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Al guardar se reactiva el evento y se borra cualquier detención manual anterior.', 'live-stream'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Guardar cambios', 'live-stream')); ?>
            </form>

            <?php if ($status === LiveStreamStatus::Active) : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:4px;">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                    <?php wp_nonce_field(self::ACTION); ?>
                    <button type="submit" class="button button-secondary" style="color:#b32d2e;border-color:#b32d2e;">
                        <?php esc_html_e('Detener ahora', 'live-stream'); ?>
                    </button>
                    <p class="description">
                        <?php esc_html_e('Corta la transmisión de inmediato para todos los visitantes (la configuración se conserva).', 'live-stream'); ?>
                    </p>
                </form>
            <?php endif; ?>

            <hr>

            <h2><?php esc_html_e('Estado del endpoint', 'live-stream'); ?></h2>
            <p>
                <a href="<?php echo esc_url(rest_url('api/v1/live-stream')); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html(rest_url('api/v1/live-stream')); ?>
                </a>
            </p>
            <p class="description">
                <?php esc_html_e('El endpoint solo devuelve la URL del stream mientras la transmisión está activa.', 'live-stream'); ?>
            </p>
        </div>
        <?php
    }

    private function describe_status(LiveStreamStatus $status): string
    {
        return match ($status) {
            LiveStreamStatus::Active => sprintf(
                /* translators: %s: tiempo restante */
                __('En vivo. Termina en %s.', 'live-stream'),
                LiveStreamState::humanize($this->state->remaining_seconds())
            ),
            LiveStreamStatus::Scheduled => sprintf(
                /* translators: %s: tiempo restante */
                __('Programada. Comienza en %s.', 'live-stream'),
                LiveStreamState::humanize($this->state->until_start_seconds())
            ),
            LiveStreamStatus::Expired => sprintf(
                /* translators: %s: tiempo transcurrido */
                __('La ventana de 3 horas terminó hace %s.', 'live-stream'),
                LiveStreamState::humanize(time() - (int) $this->state->end_timestamp())
            ),
            LiveStreamStatus::Stopped => __('Detenida manualmente. Marca «Activar la transmisión» y guarda para reanudarla.', 'live-stream'),
            LiveStreamStatus::Inactive => __('Sin transmisión activa.', 'live-stream'),
        };
    }
}
