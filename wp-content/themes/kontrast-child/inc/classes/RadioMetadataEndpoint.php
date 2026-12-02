<?php
declare(strict_types=1);


class RadioMetadataEndpoint extends RestAPIEndpoint
{
    private const string IHEART_METADATA_URL = 'https://mx.api.iheart.com/api/v3/live-meta/stream/10747/currentTrackMeta';
    
    public function __construct()
    {
        parent::__construct('api/v1', '/radio/metadata', 2 * MINUTE_IN_SECONDS);
    }

    /**
     * Obtiene metadatos de la radio con fallback al schedule local
     */
    public function getContent(): WP_REST_Response
    {
        $cachedContent = $this->getCachedContent();
        if ($cachedContent !== null) {
            return $this->returnResponse(json_decode($cachedContent, true));
        }

        $metadata = $this->fetchMetadata();
        $this->setCachedContent(json_encode($metadata));

        return $this->returnResponse($metadata);
    }

    /**
     * Intenta obtener metadatos de iHeart; usa fallback al schedule si falla
     */
    private function fetchMetadata(): array
    {
        return $this->fetchIheartMetadata() ?? $this->fetchScheduleFallback();
    }

    /**
     * Obtiene metadatos desde la API de iHeart Radio
     * Estructura real: { title, artist, album, trackDuration, status, ... }
     */
    private function fetchIheartMetadata(): ?array
    {
        $response = wp_remote_get(self::IHEART_METADATA_URL, [
            'headers' => [
                'Accept'          => 'application/json',
                'Accept-Encoding' => 'identity',
                'User-Agent'      => 'Mozilla/5.0',
            ],
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $statusCode = wp_remote_retrieve_response_code($response);

        // 204 = sin contenido activo (cortes, silencio), caer al fallback
        if ($statusCode !== 200) {
            return null;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        // Los datos vienen en la raiz, validar con "title" que siempre existe
        if (empty($body['title'])) {
            return null;
        }

        return [
            'source'      => 'iheart',
            'trackName'   => $body['title'],
            'artistName'  => $body['artist'] ?? null,
            'albumArtUrl' => $body['imagePath'] ?? null,
            'timestamp'   => time(),
        ];
    }

    /**
     * Fallback: determina el programa actual segun el horario local de Mazatlan
     */
    private function fetchScheduleFallback(): array
    {
        $now         = new DateTimeImmutable('now', wp_timezone());
        $currentTime = $now->format('H:i:s');

        $scheduleData = $this->getLocalSchedule();

        if (empty($scheduleData)) {
            return $this->buildFallbackResponse('En directo', 'La Plebona');
        }

        foreach ($scheduleData as $program) {
            if ($this->isTimeInRange($currentTime, $program['startTime'], $program['endTime'])) {
                return [
                    'source'      => 'schedule',
                    'trackName'   => $program['title'] ?? 'Programa',
                    'artistName'  => sprintf(
                        '%s <i class="fa-solid fa-arrow-right"></i> %s',
                        $this->formatScheduleTime($program['startTime']),
                        $this->formatScheduleTime($program['endTime'])
                    ),
                    'albumArtUrl' => null,
                    'timestamp'   => time(),
                ];
            }
        }

        return $this->buildFallbackResponse('La Plebona 100.9 FM', 'EN VIVO');
    }

    /**
     * Construye el array de respuesta de fallback generico
     */
    private function buildFallbackResponse(string $trackName, string $artistName): array
    {
        return [
            'source'      => 'fallback',
            'trackName'   => $trackName,
            'artistName'  => $artistName,
            'albumArtUrl' => null,
            'timestamp'   => time(),
        ];
    }

    /**
     * Obtiene el schedule desde LaPlebonaScheduleEndpoint
     */
    private function getLocalSchedule(): array
    {
        if (!class_exists('LaPlebonaScheduleEndpoint')) {
            return [];
        }

        try {
            $endpoint = new LaPlebonaScheduleEndpoint();
            $response = $endpoint->getContent();

            if (!($response instanceof WP_REST_Response)) {
                return [];
            }

            $data = $response->get_data();
            return is_array($data) ? $data : [];
        } catch (Exception) {
            return [];
        }
    }

    /**
     * Convierte HH:MM:SS a formato "3 PM" o "7:30 AM" sin minutos si son :00
     */
    private function formatScheduleTime(string $time): string
    {
        $dt = DateTimeImmutable::createFromFormat('H:i:s', $time, wp_timezone());
        return $dt->format($dt->format('i') === '00' ? 'g A' : 'g:i A');
    }

    /**
     * Verifica si una hora HH:MM:SS cae dentro del rango [startTime, endTime)
     */
    private function isTimeInRange(string $time, string $startTime, string $endTime): bool
    {
        if ($endTime <= $startTime) {
            return $time >= $startTime || $time < $endTime;
        }

        return $time >= $startTime && $time < $endTime;
    }
}