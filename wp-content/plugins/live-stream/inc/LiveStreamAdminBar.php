<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Botón "Detener transmisión" en la barra de administración.
 */
final class LiveStreamAdminBar
{
    public function __construct(private readonly LiveStreamState $state)
    {
    }

    public function register(): void
    {
        add_action('admin_bar_menu', [$this, 'add_node'], 90);
    }

    public function add_node(WP_Admin_Bar $bar): void
    {
        if (!is_admin_bar_showing() || !current_user_can('manage_options')) {
            return;
        }

        if (!$this->state->is_active()) {
            return;
        }

        $bar->add_node([
            'id'    => 'live-stream-stop',
            'title' => sprintf(
                '<span class="live-stream-ab-dot" style="color:#e94e1b;margin-right:4px;">&#9679;</span> %s (%s)',
                esc_html__('Detener transmisión', 'live-stream'),
                esc_html(LiveStreamState::humanize($this->state->remaining_seconds()))
            ),
            'href'  => wp_nonce_url(
                admin_url('admin-post.php?action=' . LiveStreamSettings::ACTION),
                LiveStreamSettings::ACTION
            ),
            'meta'  => [
                'title' => esc_attr__('Cortar la transmisión en vivo para todos los visitantes', 'live-stream'),
            ],
        ]);
    }
}
