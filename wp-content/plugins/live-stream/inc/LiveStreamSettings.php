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
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_init', [$this, 'registerSetting']);
        add_action('admin_post_' . self::ACTION, [$this, 'handleStop']);
        add_filter('plugin_action_links_' . plugin_basename(LIVE_STREAM_FILE), [$this, 'actionLinks']);
    }

    public function addMenu(): void
    {
        add_options_page(
            __('Transmisión en vivo', 'live-stream'),
            __('Transmisión en vivo', 'live-stream'),
            'manage_options',
            self::PAGE,
            [$this, 'render']
        );
    }

    public function registerSetting(): void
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

        if ($raw_url !== '' && !self::isValidStreamUrl($raw_url)) {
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

        if ($start !== '' && !LiveStreamState::canParseDatetime($start)) {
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
    private static function isValidStreamUrl(string $url): bool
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
    public function handleStop(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                'No tienes permisos para realizar esta acción.',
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
    public function actionLinks(array $links): array
    {
        $links[] = sprintf(
            '<a href="%s">%s</a>',
            admin_url('options-general.php?page=' . self::PAGE),
            'Ajustes'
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
        $hasStart = $this->state->hasStart();
        $format   = 'd/m/Y H:i';

        $start_label = $hasStart ? $this->state->start()->format($format) : '—';
        $end_label   = $hasStart ? $this->state->end()->format($format) : '—';
        ?>
        <div class="wrap">
            <h1>Transmisión en vivo</h1>

            <?php if (isset($_GET['live_stream_msg']) && is_string($_GET['live_stream_msg']) && sanitize_key(wp_unslash($_GET['live_stream_msg'])) === 'stopped') : ?>
                <div class="notice notice-success is-dismissible">
                    <p>La transmisión se detuvo para todos los visitantes.</p>
                </div>
            <?php endif; ?>

            <?php settings_errors(); ?>

            <div class="live-stream-status" style="border-left-color:<?php echo $status->color(); ?>;">
                <p style="margin:0 0 6px;">
                    <strong style="color:<?php echo $status->color(); ?>;">
                        <?php echo $status->label(); ?>
                    </strong>
                </p>
                <p style="margin:0 0 4px;">
                    <?php
                    printf(
                        'Ventana en vivo: %1$s a %2$s (3 horas).',
                        $start_label,
                        $end_label
                    );
                    ?>
                </p>
                <p style="margin:0;">
                    <?php echo $this->describeStatus($status); ?>
                </p>
                <p style="margin:8px 0 0;color:#646970;">
                    <?php
                    printf(
                        'Hora actual del sitio: %1$s (%2$s).',
                        wp_date($format),
                        wp_timezone_string()
                    );
                    ?>
                </p>
            </div>

            <form method="post" action="<?php echo admin_url('options.php'); ?>">
                <?php settings_fields(self::GROUP); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">
                            <label for="live-stream-title">Título de la transmisión</label>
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
                            <p class="description">Se muestra arriba del reproductor.</p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="live-stream-start">Fecha y hora</label>
                        </th>
                        <td>
                            <input
                                type="datetime-local"
                                id="live-stream-start"
                                name="live_stream[start_local]"
                                value="<?php echo esc_attr($settings['start_local']); ?>"
                            >
                            <p class="description">
                                <?php printf('Hora de inicio en la zona horaria (%s).', wp_timezone_string()); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="live-stream-url">URL del stream</label>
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
                            <p class="description">URI de stream en formato HLS (.m3u8). Si usas HTTP, el plugin lo proxeará por HTTPS automáticamente para evitar contenido mixto.</p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">Activación</th>
                        <td>
                            <label for="live-stream-enabled">
                                <input
                                    type="checkbox"
                                    id="live-stream-enabled"
                                    name="live_stream[enabled]"
                                    value="1"
                                    <?php checked($settings['enabled']); ?>
                                >
                                Activar la transmisión
                            </label>
                            <p class="description">Al guardar se reactiva el evento y se borra cualquier detención manual anterior.</p>
                        </td>
                    </tr>
                </table>

                <?php submit_button('Guardar cambios'); ?>
            </form>

            <?php if ($status === LiveStreamStatus::Active) : ?>
                <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="margin-top:4px;">
                    <input type="hidden" name="action" value="<?php echo self::ACTION; ?>">
                    <?php wp_nonce_field(self::ACTION); ?>
                    <button type="submit" class="button button-secondary" style="color:#b32d2e;border-color:#b32d2e;">
                        Detener ahora
                    </button>
                    <p class="description">Corta la transmisión de inmediato para todos los visitantes (la configuración se conserva).</p>
                </form>
            <?php endif; ?>

            <hr>

            <h2>Estado del endpoint</h2>
            <p>
                <a href="<?php echo rest_url('api/v1/live-stream'); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo rest_url('api/v1/live-stream'); ?>
                </a>
            </p>
            <p class="description">El endpoint solo devuelve la URL del stream mientras la transmisión está activa.</p>
        </div>
        <?php
    }

    private function describeStatus(LiveStreamStatus $status): string
    {
        return match ($status) {
            LiveStreamStatus::Active => sprintf(
                'En vivo. Termina en %s.',
                LiveStreamState::humanize($this->state->remainingSeconds())
            ),
            LiveStreamStatus::Scheduled => sprintf(
                'Programada. Comienza en %s.',
                LiveStreamState::humanize($this->state->untilStartSeconds())
            ),
            LiveStreamStatus::Expired => sprintf(
                'La ventana de 3 horas terminó hace %s.',
                LiveStreamState::humanize(time() - $this->state->endTimestamp())
            ),
            LiveStreamStatus::Stopped => 'Detenida manualmente. Marca «Activar la transmisión» y guarda para reanudarla.',
            LiveStreamStatus::Inactive => 'Sin transmisión activa.',
        };
    }
}
