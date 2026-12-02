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
        add_action('admin_bar_menu', [$this, 'addNode'], 90);
    }

    public function addNode(WP_Admin_Bar $bar): void
    {
        if (!is_admin_bar_showing() || !current_user_can('manage_options')) {
            return;
        }

        if (!$this->state->isActive()) {
            return;
        }

        $bar->add_node([
            'id'    => 'live-stream-stop',
            'title' => sprintf(
                '<span class="live-stream-ab-dot" style="color:#e94e1b;margin-right:4px;">&#9679;</span> %s (%s)',
                'Detener transmisión',
                LiveStreamState::humanize($this->state->remainingSeconds())
            ),
            'href'  => wp_nonce_url(
                admin_url('admin-post.php?action=' . LiveStreamSettings::ACTION),
                LiveStreamSettings::ACTION
            ),
            'meta'  => [
                'title' => 'Cortar la transmisión en vivo para todos los visitantes',
            ],
        ]);
    }
}
