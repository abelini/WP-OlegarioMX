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
     * Indica si una fecha local del sitio tiene un formato válido.
     */
    public static function canParseDatetime(string $value): bool
    {
        try {
            self::parseDatetime($value);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Convierte una fecha local del sitio (formato datetime-local) a DateTimeImmutable.
     *
     * @throws InvalidArgumentException Cuando el valor no es válido.
     */
    public static function parseDatetime(string $value): DateTimeImmutable
    {
        $value    = trim($value);
        $timezone = wp_timezone();

        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $timezone);

            if ($date instanceof DateTimeImmutable && $date->format($format) === $value) {
                return $date;
            }
        }

        throw new InvalidArgumentException('Invalid datetime value.');
    }

    /** @return array{title:string,start_local:string,stream_url:string,enabled:bool,stopped_for_start:string} */
    public function settings(): array
    {
        return self::stored();
    }

    public function hasStart(): bool
    {
        return self::canParseDatetime((string) $this->settings()['start_local']);
    }

    public function start(): DateTimeImmutable
    {
        $startLocal = (string) $this->settings()['start_local'];

        if (!self::canParseDatetime($startLocal)) {
            return new DateTimeImmutable('@0', wp_timezone());
        }

        return self::parseDatetime($startLocal);
    }

    public function end(): DateTimeImmutable
    {
        return $this->start()->modify('+' . self::WINDOW . ' seconds');
    }

    public function startTimestamp(): int
    {
        return $this->hasStart() ? $this->start()->getTimestamp() : 0;
    }

    public function endTimestamp(): int
    {
        return $this->hasStart() ? $this->end()->getTimestamp() : 0;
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

        if (!$this->hasStart() || $settings['stream_url'] === '') {
            return LiveStreamStatus::Inactive;
        }

        $start = $this->startTimestamp();
        $now   = time();

        if ($now < $start) {
            return LiveStreamStatus::Scheduled;
        }

        if ($now >= $start + self::WINDOW) {
            return LiveStreamStatus::Expired;
        }

        return LiveStreamStatus::Active;
    }

    public function isActive(): bool
    {
        return $this->status() === LiveStreamStatus::Active;
    }

    /**
     * Identificador del evento actual. Cambia al cambiar la fecha de inicio o la URL,
     * lo que reinicia el estado guardado del visitante (minimizado/descartado).
     */
    public function eventKey(): string
    {
        $settings = $this->settings();

        return substr(md5($settings['start_local'] . '|' . $settings['stream_url']), 0, 12);
    }

    /** Segundos restantes de la ventana en vivo (0 si ya terminó o no aplica). */
    public function remainingSeconds(): int
    {
        return max(0, $this->endTimestamp() - time());
    }

    /** Segundos restantes hasta el inicio (0 si ya comenzó o no aplica). */
    public function untilStartSeconds(): int
    {
        return max(0, $this->startTimestamp() - time());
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

        if (!$this->hasStart()) {
            return [
                'active' => false,
                'status' => LiveStreamStatus::Inactive->value,
            ];
        }

        $settings = $this->settings();
        $title    = trim((string) $settings['title']);
        $src      = (string) $settings['stream_url'];
        $start    = $this->startTimestamp();

        return [
            'active'    => true,
            'status'    => $status->value,
            'eventKey'  => $this->eventKey(),
            'title'     => $title !== '' ? $title : __('Transmisión en vivo', 'live-stream'),
            'src'       => LiveStreamProxy::publicUrl($src),
            'source'    => $src,
            'startsAt'  => $start * 1000,
            'endsAt'    => ($start + self::WINDOW) * 1000,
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
