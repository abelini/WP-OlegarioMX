<?php
declare(strict_types=1);


class LaPlebonaScheduleEndpoint extends RestAPIEndpoint
{
    public function __construct()
    {
        parent::__construct(namespace: 'api/v1', route: '/la-plebona/current_show', cacheDurationSeconds: 0);
    }

    /**
     * Retorna el schedule completo de La Plebona directamente, sin caché
     */
    public function getContent(): WP_REST_Response
    {
        return $this->returnResponse($this->getScheduleData());
    }

    /**
     * Define los bloques horarios de programación de La Plebona
     */
    private function getScheduleData(): array
    {
        $baseUri = get_stylesheet_directory_uri();

        return [
            [
                'title'     => 'Noticiero Olegario Quintero y los influencers de la noticia',
                'startTime' => '07:30:00',
                'endTime'   => '08:20:00',
                'cover'     => "{$baseUri}/img/la-plebona/influencers.jpg",
            ],
            [
                'title'     => 'Olegario Quintero Informa',
                'startTime' => '08:20:00',
                'endTime'   => '09:00:00',
                'cover'     => "{$baseUri}/img/la-plebona/olegario.jpg",
            ],
            [
                'title'     => 'La plebona de la Prax y la Fresita',
                'startTime' => '09:00:00',
                'endTime'   => '13:00:00',
                'cover'     => "{$baseUri}/img/la-plebona/prax.jpg",
            ],
			[
                'title'     => 'El show de Don Hilario',
                'startTime' => '13:00:00',
                'endTime'   => '14:00:00',
                'cover'     => "{$baseUri}/img/la-plebona/bola.jpg",
            ],
            [
                'title'     => 'Factos, con Maraly Franco',
                'startTime' => '14:00:00',
                'endTime'   => '15:00:00',
                'cover'     => "{$baseUri}/img/la-plebona/bola.jpg",
            ],
            [
                'title'     => 'Isaac y la banduka',
                'startTime' => '15:00:00',
                'endTime'   => '17:00:00',
                'cover'     => "{$baseUri}/img/la-plebona/bola.jpg",
            ],
        ];
    }
}