<?php
declare(strict_types=1);

abstract class RestAPIEndpoint {
	
    protected string $namespace;
    
    protected string $route;
    
    protected int $cacheDuration;
    
    protected string $cacheKey;

    public function __construct(string $namespace, string $route, int $cacheDurationSeconds = 0)
    {
        $this->namespace     = $namespace;
        $this->route         = $route;
        $this->cacheDuration = $cacheDurationSeconds;
        $this->cacheKey      = "rest_endpoint_" . md5($namespace . $route) . "_cache";
    }

    /**
     * Registra la ruta REST API
     */
    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoute']);
    }

    /**
     * Registra la ruta en el API REST de WordPress
     */
    public function registerRoute(): void
    {
        register_rest_route($this->namespace, $this->route, [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'getContent'],
            'permission_callback' => '__return_true'
        ]);
    }

    /**
     * Obtiene el contenido (implementar en subclases)
     */
    abstract public function getContent(): WP_REST_Response;

    /**
     * Obtiene contenido del caché o null si no existe
     */
    protected function getCachedContent(): mixed
    {
        if ($this->cacheDuration === 0) {
            return null;
        }

        $cached = get_transient($this->cacheKey);
        return $cached !== false ? $cached : null;
    }

    /**
     * Guarda contenido en caché
     */
    protected function setCachedContent(mixed $content): void
    {
        if ($this->cacheDuration > 0) {
            set_transient($this->cacheKey, $content, $this->cacheDuration);
        }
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
    protected function returnResponse(mixed $data): WP_REST_Response
    {
        return rest_ensure_response($data);
    }

    /**
     * Retorna error REST
     */
    protected function returnError(string $message, int $statusCode = 400): WP_REST_Response
    {
        return rest_ensure_response([
            'error' => true,
            'message' => $message
        ], $statusCode);
    }
}