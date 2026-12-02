<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Estado posible de una transmisión.
 */
enum LiveStreamStatus: string
{
    case Inactive  = 'inactive';
    case Scheduled = 'scheduled';
    case Active    = 'active';
    case Stopped   = 'stopped';
    case Expired   = 'expired';

    /** Etiqueta legible para el panel de administración. */
    public function label(): string
    {
        return match ($this) {
            self::Inactive  => __('Desactivada', 'live-stream'),
            self::Scheduled => __('Programada', 'live-stream'),
            self::Active    => __('En vivo', 'live-stream'),
            self::Stopped   => __('Detenida manualmente', 'live-stream'),
            self::Expired   => __('Expirada', 'live-stream'),
        };
    }

    /** Color del indicador en el panel. */
    public function color(): string
    {
        return match ($this) {
            self::Active    => '#e94e1b',
            self::Scheduled => '#2271b1',
            self::Stopped   => '#b32d2e',
            self::Expired   => '#787c82',
            self::Inactive  => '#787c82',
        };
    }
}
