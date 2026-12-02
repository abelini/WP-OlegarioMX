<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Configuración y cálculo del estado de la transmisión.
 *
 * No usa transients a propósito: el estado vive en una option y se calcula
 * en tiempo real, de modo que Redis (object cache) no puede desincronizarlo.
 */
final class LiveStreamState
{
    public const string OPTION = 'live_stream';

    /** Duración de la ventana en vivo: 3 horas desde la hora programada. */
    public const int WINDOW = 3 * HOUR_IN_SECONDS;

    /**
     * Valores por defecto de la option.
     *
     * @return array{title:string,start_local:string,stream_url:string,enabled:bool,stopped_for_start:string}
     */
    public static function defaults(): array
    {
        return [
            'title'             => '',
            'start_local'       => '',
            'stream_url'        => '',
            'enabled'           => false,
            'stopped_for_start' => '',
        ];
    }

    /**
     * Lee la configuración guardada, mezclada con los valores por defecto.
     *
     * @return array{title:string,start_local:string,stream_url:string,enabled:bool,stopped_for_start:string}
     */
    public static function stored(): array
    {
        $stored = get_option(self::OPTION, []);

        if (!is_array($stored)) {
            $stored = [];
        }

        /** @var array{title:string,start_local:string,stream_url:string,enabled:bool,stopped_for_start:string} $settings */
        $settings = array_merge(self::defaults(), $stored);

        return $settings;
    }

    /**
     * Guarda la configuración.
     *
     * @param array<string,mixed> $settings
     */
    public static function update(array $settings): void
    {
        update_option(self::OPTION, array_merge(self::defaults(), $settings), false);
    }

    /**
     * Convierte una fecha local del sitio (formato datetime-local) a DateTimeImmutable.
     */
    public static function parse_datetime(string $value): ?DateTimeImmutable
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $timezone = wp_timezone();

        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $timezone);

            if ($date instanceof DateTimeImmutable && $date->format($format) === $value) {
                return $date;
            }
        }

        return null;
    }

    /** @return array{title:string,start_local:string,stream_url:string,enabled:bool,stopped_for_start:string} */
    public function settings(): array
    {
        return self::stored();
    }

    public function start(): ?DateTimeImmutable
    {
        return self::parse_datetime((string) $this->settings()['start_local']);
    }

    public function end(): ?DateTimeImmutable
    {
        $start = $this->start();

        return $start?->modify('+' . self::WINDOW . ' seconds');
    }

    public function start_timestamp(): ?int
    {
        return $this->start()?->getTimestamp();
    }

    public function end_timestamp(): ?int
    {
        return $this->end()?->getTimestamp();
    }

    /**
     * Calcula el estado actual de la transmisión.
     */
    public function status(): LiveStreamStatus
    {
        $settings = $this->settings();

        // Se evalúa antes que "enabled" para conservar la etiqueta de detenida.
        if ($settings['stopped_for_start'] !== '' && $settings['stopped_for_start'] === $settings['start_local']) {
            return LiveStreamStatus::Stopped;
        }

        if (!$settings['enabled']) {
            return LiveStreamStatus::Inactive;
        }

        $start = $this->start();

        if ($start === null || $settings['stream_url'] === '') {
            return LiveStreamStatus::Inactive;
        }

        $now = time();

        if ($now < $start->getTimestamp()) {
            return LiveStreamStatus::Scheduled;
        }

        if ($now >= $start->getTimestamp() + self::WINDOW) {
            return LiveStreamStatus::Expired;
        }

        return LiveStreamStatus::Active;
    }

    public function is_active(): bool
    {
        return $this->status() === LiveStreamStatus::Active;
    }

    /**
     * Identificador del evento actual. Cambia al cambiar la fecha de inicio o la URL,
     * lo que reinicia el estado guardado del visitante (minimizado/descartado).
     */
    public function event_key(): string
    {
        $settings = $this->settings();

        return substr(md5($settings['start_local'] . '|' . $settings['stream_url']), 0, 12);
    }

    /** Segundos restantes de la ventana en vivo (0 si ya terminó o no aplica). */
    public function remaining_seconds(): int
    {
        $end = $this->end_timestamp();

        if ($end === null) {
            return 0;
        }

        return max(0, $end - time());
    }

    /** Segundos restantes hasta el inicio (0 si ya comenzó o no aplica). */
    public function until_start_seconds(): int
    {
        $start = $this->start_timestamp();

        if ($start === null) {
            return 0;
        }

        return max(0, $start - time());
    }

    /**
     * Respuesta pública del endpoint REST.
     *
     * Cuando la transmisión no está activa no se expone la URL del stream.
     *
     * @return array<string,mixed>
     */
    public function payload(): array
    {
        $status = $this->status();

        if ($status !== LiveStreamStatus::Active) {
            return [
                'active' => false,
                'status' => $status->value,
            ];
        }

        $settings = $this->settings();
        $start    = $this->start();

        if ($start === null) {
            return [
                'active' => false,
                'status' => LiveStreamStatus::Inactive->value,
            ];
        }

        $title = trim((string) $settings['title']);

        $src = (string) $settings['stream_url'];

        return [
            'active'    => true,
            'status'    => $status->value,
            'eventKey'  => $this->event_key(),
            'title'     => $title !== '' ? $title : __('Transmisión en vivo', 'live-stream'),
            'src'       => LiveStreamProxy::public_url($src),
            'source'    => $src,
            'startsAt'  => $start->getTimestamp() * 1000,
            'endsAt'    => ($start->getTimestamp() + self::WINDOW) * 1000,
            'serverNow' => time() * 1000,
        ];
    }

    /**
     * Formatea una duración en segundos como "2 h 14 min" / "8 min 30 s".
     */
    public static function humanize(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $hours   = intdiv($seconds, HOUR_IN_SECONDS);
        $minutes = intdiv($seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS);
        $secs    = $seconds % MINUTE_IN_SECONDS;

        if ($hours > 0) {
            return sprintf(
                /* translators: 1: horas, 2: minutos */
                __('%1$d h %2$d min', 'live-stream'),
                $hours,
                $minutes
            );
        }

        if ($minutes > 0) {
            return sprintf(
                /* translators: 1: minutos, 2: segundos */
                __('%1$d min %2$d s', 'live-stream'),
                $minutes,
                $secs
            );
        }

        return sprintf(
            /* translators: %d: segundos */
            __('%d s', 'live-stream'),
            $secs
        );
    }
}
