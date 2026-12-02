<?php
declare(strict_types=1);


class IssuuShortcodeManager extends AsyncShortcodeManager
{
    private const string USERNAME = 'afondo.mx';

    public function __construct()
    {
        parent::__construct('issuu', '/issuu', 12);
        $this->loadingMessage = 'Cargando última edición...';
    }

    /**
     * Obtiene el contenido del embed de Issuu o caché
     */
    public function getContent(): WP_REST_Response
    {
        $cachedContent = $this->getCachedContent();
        if ($cachedContent !== null) {
            return $this->returnHtml($cachedContent);
        }

        $html = $this->fetchIssuuContent();
        $this->setCachedContent($html);

        return $this->returnHtml($html);
    }

    /**
     * Obtiene el embed de la revista más reciente disponible
     */
    private function fetchIssuuContent(): string
    {
        $publicationDate = $this->findLatestPublication();

        return $this->buildIssuuEmbed($publicationDate);
    }

    /**
     * Encuentra la publicación más reciente disponible retrocediendo mes a mes
     */
    private function findLatestPublication(): DateTime
    {
        $date       = new DateTime('now', $this->timezone);
        $maxAttempts = 6;

        for ($attempts = 0; $attempts < $maxAttempts; $attempts++) {
            $checkUrl   = 'https://issuu.com/' . self::USERNAME . '/docs/' . $date->format('m-Y');
            $response   = wp_remote_head($checkUrl);
            $statusCode = wp_remote_retrieve_response_code($response);

            if ($statusCode === 200) {
                return $date;
            }

            $date->modify('-1 month');
        }

        return new DateTime('now', $this->timezone);
    }

    /**
     * Construye el embed iframe de Issuu
     */
    private function buildIssuuEmbed(DateTime $publicationDate): string
    {
        $queryParams = [
            'd'                          => $publicationDate->format('m-Y'),
            'u'                          => self::USERNAME,
            'backgroundColor'            => '#e94e1b',
            'backgroundColorFullscreen'  => '#900000',
            'themeSecondaryColor'        => '#440000',
        ];

        $url = 'https://e.issuu.com/embed.html?' . http_build_query($queryParams);

        return sprintf(
            '<div style="position:relative;padding-top:max(60%s,326px);height:0;width:100%s"><iframe allow="clipboard-write" sandbox="allow-top-navigation allow-top-navigation-by-user-activation allow-downloads allow-scripts allow-same-origin allow-popups allow-modals allow-popups-to-escape-sandbox allow-forms" allowfullscreen="true" style="position:absolute;border:none;width:100%s;height:100%s;left:0;right:0;top:0;bottom:0;" src="%s"></iframe></div>',
            '%',
            '%',
            '%',
            '%',
            esc_url($url)
        );
    }
}