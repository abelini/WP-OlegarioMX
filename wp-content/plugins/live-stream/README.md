# Live Stream

Plugin de WordPress para mostrar una transmisión en vivo **HLS (`.m3u8`)** como overlay a pantalla completa, con reproductor minimizable tipo YouTube.

## Instalación

1. Copiar la carpeta `live-stream` a `wp-content/plugins/`.
2. Activar el plugin en **Plugins**.
3. Ir a **Ajustes → Transmisión en vivo** y configurar:
   - **Título**: se muestra arriba del reproductor.
   - **Fecha y hora**: hora de inicio en la zona horaria del sitio.
   - **URL del stream**: manifiesto HLS (`.m3u8`). Puede ser `https://...` o `http://...`; si es HTTP, el plugin lo sirve por un proxy interno HTTPS para evitar bloqueos de contenido mixto.
   - **Activar la transmisión**.
4. Guardar.

## Funcionamiento

- La ventana en vivo va desde la hora indicada hasta **3 horas después**.
- Al entrar al portal dentro de esa ventana, aparece el overlay oscuro con el reproductor centrado.
- El video intenta reproducirse con sonido; si el navegador bloquea el autoplay, arranca silenciado y muestra el botón **Activar sonido**.
- Cerrar el overlay lo minimiza a la esquina inferior derecha.
- Cerrar el reproductor minimizado lo descarta para el resto de la visita; en la siguiente página vuelve a abrirse **minimizado**, nunca en overlay.
- Al terminar la ventana de 3 horas el reproductor se oculta solo, sin necesidad de wp-cron.

## Panel de administración

- **Detener ahora** en la página de ajustes corta la transmisión de inmediato, desactiva la casilla «Activar» y conserva la configuración.
- Mientras hay una transmisión activa, los administradores ven un botón **Detener transmisión** en la barra de WordPress con el tiempo restante.

## Notas técnicas

- El estado vive en la option `live_stream` y se calcula en tiempo real. **No usa transients**, así que Redis no puede desincronizarlo.
- El front-end siempre carga un loader pequeño; **hls.js y el CSS solo se descargan cuando hay un evento activo**.
- El endpoint público `GET /wp-json/api/v1/live-stream` responde con `Cache-Control: no-store` y, cuando no hay transmisión, no expone la URL del stream.
- Si la URL configurada es HTTP, el plugin la proxea por `GET /wp-json/api/v1/live-stream/proxy` (firmado, restringido al origen/directorio del stream configurado) y reescribe playlists HLS para evitar mixed content en sitios HTTPS.
- Para streams HTTPS directos, el servidor del stream debe enviar cabeceras **CORS** (`Access-Control-Allow-Origin`) para que hls.js funcione en Chrome y Firefox. Safari/iOS usa HLS nativo.
- hls.js está incluido localmente en `assets/hls.min.js` (versión 1.7.4).
- El estado del visitante (minimizado/descartado) se guarda en `localStorage`, por evento (`live_stream_state:<eventKey>`), y se reinicia al cambiar la fecha o la URL.
