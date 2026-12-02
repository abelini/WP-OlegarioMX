<?php

declare(strict_types=1);

class AsyncShortcodeLoader
{
    /**
     * Registra el script que carga los shortcodes asincronos
     */
    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueueScript']);
    }

    /**
     * Encola el script de carga asincrónica
     */
    public function enqueueScript(): void
    {
        wp_enqueue_script(
            'async-shortcodes',
            get_stylesheet_directory_uri() . '/js/async-shortcodes.js',
            [],
            '1.0',
            true
        );
    }
}