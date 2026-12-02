<?php
declare(strict_types=1);

class WeatherShortcodeManager extends AsyncShortcodeManager
{
    private const string OPEN_WEATHER_API_KEY = 'b04abd1c10ef5054bd89490f2e5dd1f3';

    private string $pluginsDir;

    public function __construct()
    {
        parent::__construct('weather', '/weather', 1);
        $this->pluginsDir     = plugins_url('weather-icons');
        $this->loadingMessage = 'Cargando clima local...';
    }

    /**
     * Obtiene el contenido del clima desde API o caché por IP del cliente
     */
    public function getContent(): WP_REST_Response
    {
        $clientIp        = $this->getClientIpAddress();
        $ipCacheKey      = "async_shortcode_weather_{$clientIp}_cache";
        $cachedContent   = get_transient($ipCacheKey);

        if ($cachedContent !== false) {
            return $this->returnHtml($cachedContent);
        }

        $html = $this->fetchWeatherContent($clientIp);
        set_transient($ipCacheKey, $html, $this->cacheDuration);

        return $this->returnHtml($html);
    }

    /**
     * Obtiene los datos del clima para la IP dada
     */
    private function fetchWeatherContent(string $clientIp): string
    {
        $location = $this->fetchGeoLocation($clientIp);

        if ($location === null) {
            return $this->getErrorHtml('No se pudo detectar tu ciudad.');
        }

        $weather = $this->fetchWeatherData($location);

        if ($weather === null) {
            return $this->getErrorHtml('Información no disponible.');
        }

        return $this->buildWeatherHtml($location, $weather);
    }

    /**
     * Obtiene la IP pública del cliente revisando headers de proxies conocidos
     */
    private function getClientIpAddress(): string
    {
        $headers = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR',
        ];

        foreach ($headers as $key) {
            if (!array_key_exists($key, $_SERVER)) {
                continue;
            }

            foreach (explode(',', $_SERVER[$key]) as $ip) {
                $ip      = trim($ip);
                $isValid = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
                if ($isValid) {
                    return $ip;
                }
            }
        }

        return $_SERVER['REMOTE_ADDR'] ?? '1.1.1.1';
    }

    /**
     * Obtiene la geolocalización basada en IP, con caché de 24h por IP
     */
    private function fetchGeoLocation(string $clientIp): ?object
    {
        $ipCacheKey     = 'geo_' . md5($clientIp);
        $cachedLocation = get_transient($ipCacheKey);

        if ($cachedLocation !== false) {
            return $cachedLocation;
        }

        $location = $this->fetchGeoLocationFromIpinfo($clientIp) ?? $this->fetchGeoLocationFromIpApi($clientIp);

        if ($location === null) {
            return null;
        }

        set_transient($ipCacheKey, $location, 24 * HOUR_IN_SECONDS);

        return $location;
    }

    /**
     * Obtiene geolocalización desde ipinfo.io
     */
    private function fetchGeoLocationFromIpinfo(string $clientIp): ?object
    {
        $response = wp_remote_get("https://ipinfo.io/{$clientIp}/json");

        if (is_wp_error($response)) {
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response));

        if ($data === null || empty($data->country)) {
            return null;
        }

        $location             = new stdClass();
        $location->countryCode = $data->country;
        $location->city       = $data->city ?? 'Unknown';
        $location->regionName = $data->region ?? '';
        $location->lat        = $data->loc ? explode(',', $data->loc)[0] : 0;
        $location->lon        = $data->loc ? explode(',', $data->loc)[1] : 0;
        $location->timezone   = $data->timezone ?? null;

        return $location;
    }

    /**
     * Obtiene geolocalización desde ip-api.com (fallback)
     */
    private function fetchGeoLocationFromIpApi(string $clientIp): ?object
    {
        $response = wp_remote_get("http://ip-api.com/json/{$clientIp}?fields=status,message,countryCode,regionName,city,lat,lon,timezone");

        if (is_wp_error($response)) {
            return null;
        }

        $location = json_decode(wp_remote_retrieve_body($response));

        if ($location === null || $location->status !== 'success') {
            return null;
        }

        return $location;
    }

    /**
     * Obtiene los datos del clima desde OpenWeather, con caché de 1h por ciudad
     */
    private function fetchWeatherData(object $location): ?object
    {
        $citySlug       = sanitize_title($location->city . '_' . $location->countryCode);
        $weatherCacheKey = 'weather_' . $citySlug;
        $cachedWeather  = get_transient($weatherCacheKey);

        if ($cachedWeather !== false) {
            return is_string($cachedWeather) ? json_decode($cachedWeather) : $cachedWeather;
        }

        $url = sprintf(
            'https://api.openweathermap.org/data/2.5/weather?q=%s,%s,%s&units=metric&lang=es&appid=%s',
            urlencode($location->city),
            urlencode($location->regionName),
            $location->countryCode,
            self::OPEN_WEATHER_API_KEY
        );

        $response = wp_remote_get($url);

        if (is_wp_error($response)) {
            return null;
        }

        $weather = json_decode(wp_remote_retrieve_body($response));

        if (!isset($weather->main)) {
            return null;
        }

        set_transient($weatherCacheKey, json_encode($weather), HOUR_IN_SECONDS);

        return $weather;
    }

    /**
     * Construye el HTML del widget de clima
     */
    private function buildWeatherHtml(object $location, object $weather): string
    {
        $timezone = $this->resolveTimezone($location->timezone ?? null);
        $sunTimes = $this->getSunriseSunsetTimes($weather->sys, $timezone);

        return sprintf(
            '<h4 class="weather-city">%s</h4>
            <p class="weather-current">
                <img src="%s" class="weather-icon"/>%d°C <br/>
                <span>%s</span>
            </p>
            <p class="weather-minmax">Sensación térmica: %d°C</p>
            <p class="weather-sun">
                <img src="%s" class="weather-sun-x"> %s
                &nbsp;&nbsp; <img src="%s" class="weather-sun-x"> %s
            </p>',
            esc_html("{$location->city}, {$location->regionName}"),
            esc_url("{$this->pluginsDir}/svg/{$weather->weather[0]->icon}.svg"),
            (int) round($weather->main->temp),
            esc_html($weather->weather[0]->description),
            (int) round($weather->main->feels_like),
            esc_url("{$this->pluginsDir}/sunrise.png"),
            $sunTimes['sunrise'],
            esc_url("{$this->pluginsDir}/sunset.png"),
            $sunTimes['sunset']
        );
    }

    /**
     * Resuelve la zona horaria del usuario o devuelve la del sitio como fallback
     */
    private function resolveTimezone(?string $timezoneString): DateTimeZone
    {
        if (!empty($timezoneString)) {
            try {
                return new DateTimeZone($timezoneString);
            } catch (DateInvalidTimeZoneException) {
                return $this->timezone;
            }
        }

        return $this->timezone;
    }

    /**
     * Obtiene los tiempos de salida y puesta de sol formateados
     */
    private function getSunriseSunsetTimes(object $sysData, DateTimeZone $timezone): array
    {
        $sunrise = (new DateTime('now', $timezone))->setTimestamp($sysData->sunrise);
        $sunset  = (new DateTime('now', $timezone))->setTimestamp($sysData->sunset);

        return [
            'sunrise' => $sunrise->format('g:i A'),
            'sunset'  => $sunset->format('g:i A'),
        ];
    }
}