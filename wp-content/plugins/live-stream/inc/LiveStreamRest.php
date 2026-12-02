<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Endpoint público de solo lectura con el estado actual de la transmisión.
 */
final class LiveStreamRest
{
    public const string NAMESPACE = 'api/v1';
    public const string ROUTE     = '/live-stream';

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
        ]);
    }

    public function handle(): WP_REST_Response
    {
        $response = rest_ensure_response($this->state->payload());

        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma', 'no-cache');
        $response->header('X-Live-Stream', '1');

        return $response;
    }
}
