<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Proxy same-origin para streams HLS HTTP.
 *
 * Evita mixed content cuando el sitio se sirve por HTTPS pero el stream es HTTP.
 * Solo permite proxear URLs cuyo origen coincide con el stream configurado.
 */
final class LiveStreamProxy
{
    public const string NAMESPACE = 'api/v1';
    public const string ROUTE     = '/live-stream/proxy';

    public function __construct(private readonly LiveStreamState $state)
    {
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'register_route']);
    }

    public function register_route(): void
    {
        register_rest_route(self::NAMESPACE, self::ROUTE, [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'handle'],
            'permission_callback' => '__return_true',
            'args'                => [
                'u' => [
                    'type'     => 'string',
                    'required' => true,
                ],
                's' => [
                    'type'     => 'string',
                    'required' => true,
                ],
            ],
        ]);
    }

    public function handle(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $url = (string) $request->get_param('u');
        $sig = (string) $request->get_param('s');

        if (!self::verify_signature($url, $sig)) {
            return new WP_Error('live_stream_proxy_forbidden', 'Firma inválida.', ['status' => 403]);
        }

        if (!$this->is_allowed($url)) {
            return new WP_Error('live_stream_proxy_forbidden', 'URL no permitida.', ['status' => 403]);
        }

        $remote = wp_remote_get($url, [
            'timeout'     => 15,
            'redirection' => 0,
            'sslverify'   => false,
            'headers'     => [
                'Accept' => '*/*',
            ],
        ]);

        if (is_wp_error($remote)) {
            return new WP_Error('live_stream_proxy_upstream', 'No se pudo obtener el recurso.', ['status' => 502]);
        }

        $code = (int) wp_remote_retrieve_response_code($remote);
        $body = (string) wp_remote_retrieve_body($remote);

        if ($code < 200 || $code >= 300) {
            return new WP_Error('live_stream_proxy_upstream', 'Respuesta inválida del origen.', [
                'status' => $code >= 400 ? $code : 502,
            ]);
        }

        $content_type = (string) wp_remote_retrieve_header($remote, 'content-type');
        $is_playlist  = self::is_playlist($url, $content_type);

        if ($is_playlist) {
            $body         = $this->rewrite_playlist($body, $url);
            $content_type = 'application/vnd.apple.mpegurl; charset=utf-8';
        }

        if ($content_type === '') {
            $content_type = self::content_type_for($url);
        }

        nocache_headers();

        if ($is_playlist) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        } else {
            header('Cache-Control: no-store, max-age=0');
        }

        header('Content-Type: ' . $content_type);
        header('Content-Length: ' . (string) strlen($body));
        header('X-Live-Stream-Proxy: 1');

        echo $body;
        exit;
    }

    /**
     * Genera una URL de proxy firmada para un recurso remoto.
     */
    public static function proxy_url(string $url): string
    {
        return add_query_arg(
            [
                'u' => $url,
                's' => self::signature($url),
            ],
            rest_url(self::NAMESPACE . self::ROUTE)
        );
    }

    /**
     * Devuelve la URL que debe usar el frontend. Los streams HTTP se sirven
     * por el proxy same-origin para evitar bloqueos de mixed content en HTTPS.
     */
    public static function public_url(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return '';
        }

        $parts  = wp_parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if ($scheme === 'http') {
            return self::proxy_url($url);
        }

        return $url;
    }

    private static function signature(string $url): string
    {
        return hash_hmac('sha256', $url, wp_salt('auth') . '|live_stream_proxy');
    }

    private static function verify_signature(string $url, string $sig): bool
    {
        if ($url === '' || $sig === '') {
            return false;
        }

        return hash_equals(self::signature($url), $sig);
    }

    private function is_allowed(string $url): bool
    {
        $settings = $this->state->settings();
        $base     = trim((string) $settings['stream_url']);

        if ($base === '') {
            return false;
        }

        $base_parts   = wp_parse_url($base);
        $target_parts = wp_parse_url($url);

        if (!is_array($base_parts) || !is_array($target_parts)) {
            return false;
        }

        $base_scheme   = strtolower((string) ($base_parts['scheme'] ?? ''));
        $target_scheme = strtolower((string) ($target_parts['scheme'] ?? ''));
        $base_host     = strtolower((string) ($base_parts['host'] ?? ''));
        $target_host   = strtolower((string) ($target_parts['host'] ?? ''));
        $base_port     = (int) ($base_parts['port'] ?? ($base_scheme === 'https' ? 443 : 80));
        $target_port   = (int) ($target_parts['port'] ?? ($target_scheme === 'https' ? 443 : 80));

        if (!in_array($target_scheme, ['http', 'https'], true)) {
            return false;
        }

        if ($base_host === '' || $base_host !== $target_host || $base_port !== $target_port) {
            return false;
        }

        // Limita al directorio del stream configurado para evitar open proxy.
        $base_path   = (string) ($base_parts['path'] ?? '/');
        $target_path = (string) ($target_parts['path'] ?? '/');
        $base_dir    = trailingslashit(substr($base_path, 0, (int) strrpos($base_path, '/')));

        return str_starts_with($target_path, $base_dir);
    }

    private static function is_playlist(string $url, string $content_type): bool
    {
        $path = (string) (wp_parse_url($url, PHP_URL_PATH) ?? '');

        if (preg_match('/\.m3u8(?:$|\?)/i', $path) === 1) {
            return true;
        }

        return str_contains(strtolower($content_type), 'mpegurl');
    }

    private static function content_type_for(string $url): string
    {
        $path = strtolower((string) (wp_parse_url($url, PHP_URL_PATH) ?? ''));

        return match (true) {
            str_ends_with($path, '.m3u8') => 'application/vnd.apple.mpegurl; charset=utf-8',
            str_ends_with($path, '.ts')   => 'video/mp2t',
            str_ends_with($path, '.m4s')  => 'video/iso.segment',
            str_ends_with($path, '.mp4')  => 'video/mp4',
            str_ends_with($path, '.aac')  => 'audio/aac',
            str_ends_with($path, '.vtt')  => 'text/vtt; charset=utf-8',
            str_ends_with($path, '.key')  => 'application/octet-stream',
            default                       => 'application/octet-stream',
        };
    }

    private function rewrite_playlist(string $body, string $manifest_url): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $body);

        if (!is_array($lines)) {
            return $body;
        }

        $out = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                $out[] = $line;
                continue;
            }

            if (str_starts_with($trimmed, '#')) {
                $out[] = preg_replace_callback(
                    '/URI="([^"]+)"/',
                    function (array $matches) use ($manifest_url): string {
                        $resolved = self::resolve_url($matches[1], $manifest_url);

                        return 'URI="' . self::proxy_url($resolved) . '"';
                    },
                    $line
                ) ?? $line;
                continue;
            }

            $resolved = self::resolve_url($trimmed, $manifest_url);
            $out[]    = self::proxy_url($resolved);
        }

        return implode("\n", $out);
    }

    private static function resolve_url(string $reference, string $base): string
    {
        $reference = trim($reference);

        if ($reference === '') {
            return $base;
        }

        if (preg_match('#^https?://#i', $reference) === 1) {
            return $reference;
        }

        $base_parts = wp_parse_url($base);

        if (!is_array($base_parts)) {
            return $reference;
        }

        $scheme = (string) ($base_parts['scheme'] ?? 'http');
        $host   = (string) ($base_parts['host'] ?? '');
        $port   = isset($base_parts['port']) ? ':' . (int) $base_parts['port'] : '';
        $user   = (string) ($base_parts['user'] ?? '');
        $pass   = isset($base_parts['pass']) ? ':' . $base_parts['pass'] : '';
        $auth   = $user !== '' ? $user . $pass . '@' : '';

        if (str_starts_with($reference, '//')) {
            return $scheme . ':' . $reference;
        }

        $base_path = (string) ($base_parts['path'] ?? '/');
        $base_dir  = substr($base_path, 0, (int) strrpos($base_path, '/')) . '/';

        if (str_starts_with($reference, '/')) {
            $path = $reference;
        } else {
            $path = $base_dir . $reference;
        }

        $path = self::normalize_path($path);

        return $scheme . '://' . $auth . $host . $port . $path;
    }

    private static function normalize_path(string $path): string
    {
        $query    = '';
        $fragment = '';
        $qpos     = strpos($path, '?');
        $hpos     = strpos($path, '#');

        if ($qpos !== false) {
            $query = substr($path, $qpos);
            $path  = substr($path, 0, $qpos);
        } elseif ($hpos !== false) {
            $fragment = substr($path, $hpos);
            $path     = substr($path, 0, $hpos);
        }

        $segments = explode('/', $path);
        $out      = [];

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($out);
                continue;
            }

            $out[] = $segment;
        }

        $normalized = '/' . implode('/', $out);

        if ($path !== '' && str_ends_with($path, '/') && !str_ends_with($normalized, '/')) {
            $normalized .= '/';
        }

        return $normalized . $query . $fragment;
    }
}
