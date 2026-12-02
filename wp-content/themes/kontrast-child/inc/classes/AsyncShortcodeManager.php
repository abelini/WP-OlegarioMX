<?php
declare(strict_types=1);


abstract class AsyncShortcodeManager
{
    protected string $shortcodeName;

    protected string $endpoint;

    protected string $cacheKey;

    protected int $cacheDuration;

    protected string $loadingMessage = 'Cargando contenido...';

    protected DateTimeZone $timezone;

    public function __construct(string $shortcodeName, string $endpoint, int $cacheDurationHours = 3)
    {
        $this->shortcodeName  = $shortcodeName;
        $this->endpoint       = $endpoint;
        $this->cacheKey       = "async_shortcode_{$shortcodeName}_cache";
        $this->cacheDuration  = $cacheDurationHours * HOUR_IN_SECONDS;
        $this->timezone       = new DateTimeZone('America/Mazatlan');
    }

    /**
     * Registra el shortcode en WordPress
     */
    public function register(): void
    {
        add_shortcode($this->shortcodeName, [$this, 'renderShortcode']);
    }

    /**
     * Registra la ruta REST API
     */
    public function registerRestRoute(): void
    {
        add_action('rest_api_init', [$this, 'registerRoute']);
    }

    /**
     * Renderiza el contenedor del shortcode que cargará contenido de forma asincrónica
     */
    public function renderShortcode(): string
    {
        return sprintf(
            '<div class="shortcode-async-pro" data-endpoint="/wp-json/api/v1%s">
                <div style="text-align:center; padding: 20px; color: #666;">
                    <p>%s</p>
                </div>
            </div>',
            esc_attr($this->endpoint),
            esc_html($this->loadingMessage)
        );
    }

    /**
     * Registra la ruta en el API REST de WordPress
     */
    public function registerRoute(): void
    {
        register_rest_route('api/v1', $this->endpoint, [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'getContent'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Obtiene el contenido (implementar en subclases)
     */
    abstract public function getContent(): WP_REST_Response;

    /**
     * Obtiene contenido del caché o null si no existe
     */
    protected function getCachedContent(): ?string
    {
        $cached = get_transient($this->cacheKey);
        return $cached !== false ? $cached : null;
    }

    /**
     * Guarda contenido en caché
     */
    protected function setCachedContent(string $content): void
    {
        set_transient($this->cacheKey, $content, $this->cacheDuration);
    }

    /**
     * Invalida el caché
     */
    public function invalidateCache(): void
    {
        delete_transient($this->cacheKey);
    }

    /**
     * Retorna respuesta REST formateada
     */
    protected function returnHtml(string $html): WP_REST_Response
    {
        return rest_ensure_response(['html' => $html]);
    }

    /**
     * Retorna HTML de error
     */
    protected function getErrorHtml(string $message): string
    {
        return sprintf('<p style="color: #666; text-align: center;">%s</p>', esc_html($message));
    }
}