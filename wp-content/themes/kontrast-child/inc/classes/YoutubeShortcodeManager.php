<?php

declare(strict_types=1);

class YoutubeShortcodeManager extends AsyncShortcodeManager {
	
    private const string API_KEY = 'AIzaSyBkXTtJZAB35sxY2ud6TQWSYCEO5o_L-zQ';
    
    private const string PLAYLIST_ID = 'PLQgLM9IcKeDrWkaTiFQGkElleNr22QO58';

    public function __construct()
    {
        parent::__construct('youtube', '/youtube', 3);
        $this->loadingMessage = 'Cargando último video...';
    }

    /**
     * Obtiene el contenido desde YouTube API o caché
     */
    public function getContent(): WP_REST_Response
    {
        $cachedContent = $this->getCachedContent();
        if ($cachedContent !== null) {
            return $this->returnHtml($cachedContent);
        }

        $html = $this->fetchYoutubeContent();
        $this->setCachedContent($html);

        return $this->returnHtml($html);
    }

    /**
     * Obtiene el último video de la playlist de YouTube
     */
    private function fetchYoutubeContent(): string
    {
        $videoData = $this->requestPlaylistVideo();

        if ($videoData === null) {
            return $this->getErrorHtml('No se encontraron videos.');
        }

        return $this->buildVideoHtml($videoData['videoId'], $videoData['title']);
    }

    /**
     * Realiza la petición a la API de YouTube
     */
    private function requestPlaylistVideo(): ?array
    {
        $queryParams = [
            'key' => self::API_KEY,
            'playlistId' => self::PLAYLIST_ID,
            'part' => 'snippet',
            'maxResults' => 1,
        ];

        $url = 'https://www.googleapis.com/youtube/v3/playlistItems?' . http_build_query($queryParams);
        $response = wp_remote_get($url);

        if (is_wp_error($response)) {
            return null;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (empty($body['items'])) {
            return null;
        }

        $item = $body['items'][0];

        return [
            'videoId' => $item['snippet']['resourceId']['videoId'],
            'title' => $item['snippet']['title']
        ];
    }

    /**
     * Construye el HTML del video embebido
     */
    private function buildVideoHtml(string $videoId, string $title): string
    {
        $styles = $this->getVideoStyles();
        $titleHtml = $this->buildTitleHtml($title);
        $iframeHtml = $this->buildIframeHtml($videoId);

        return $styles . $titleHtml . $iframeHtml;
    }

    /**
     * Construye el HTML del título del video
     */
    private function buildTitleHtml(string $title): string
    {
        return sprintf(
            '<h3 class="group yt-title"><span class="yt-title">%s</span></h3>',
            esc_html($title)
        );
    }

    /**
     * Construye el iframe de YouTube
     */
    private function buildIframeHtml(string $videoId): string
    {
        return sprintf(
            '<iframe width="100%%" height="auto" src="https://www.youtube.com/embed/%s" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>',
            esc_attr($videoId)
        );
    }

    /**
     * Retorna los estilos CSS del video
     */
    private function getVideoStyles(): string
    {
        return '<style>
            .fluid-width-video-wrapper { padding-top: 56.25% !important; }
            h3.yt-title { border-bottom: 2px solid #e94e1b !important; margin-bottom: 1em; font-size: 14px; text-transform: uppercase; color: #fff; }
            span.yt-title { background: #e94e1b; padding: 2px 10px 0; float: left; }
        </style>';
    }
}