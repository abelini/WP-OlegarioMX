<?php
declare(strict_types=1);

/**
 * Maneja el shortcode del reproductor de radio y su ruta REST.
 * No hereda AsyncShortcodeManager porque no usa carga asincrónica;
 * renderiza HTML completo de forma directa.
 */
class RadioShortcodeManager
{
    private const string SHORTCODE_NAME 		= 'radio';
    private const string REST_NAMESPACE 		= 'api/v1';
    private const string REST_ROUTE     		= '/radio';
    private const string STREAM_URL     		= 'https://radios.scannersound.xyz/sinaloa.culiacan/xhcsjq.aac/icecast.audio?clientType=app&terminalid=164&territory=MX&callLetters=XHCSJQ-FM&devicename=web&stationid=10747&subscription_type=free';
    private const string STATION_LOGO   		= '/img/la-plebona/logo.webp';
    private const string METADATA_ENDPOINT 	= '/wp-json/api/v1/radio/metadata';

    private string $stationLogoUri;

    public function __construct()
    {
        $this->stationLogoUri = get_stylesheet_directory_uri() . self::STATION_LOGO;
    }

    /**
     * Registra el shortcode y la ruta REST en WordPress
     */
    public function register(): void
    {
        add_shortcode(self::SHORTCODE_NAME, [$this, 'renderShortcode']);
        add_action('rest_api_init', [$this, 'registerRoute']);
    }

    /**
     * Registra la ruta en el API REST de WordPress
     */
    public function registerRoute(): void
    {
        register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE, [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'getContent'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Renderiza el reproductor de radio completo con diseño oscuro y marquee en textos largos
     */
    public function renderShortcode(): string
    {
        $logoUrl          = esc_url($this->stationLogoUri);
        $metadataEndpoint = home_url(self::METADATA_ENDPOINT);

        return sprintf(
            '<div class="radio-player" data-stream-url="%s" data-metadata-url="%s" data-station-logo="%s" style="max-width:360px;margin:0 auto;">
                <style>
                    .radio-player-card { background:#111; border-radius:12px; overflow:hidden; border:0.5px solid #333; }
                    .radio-top-bar { background:#000; padding:12px 16px; display:flex; align-items:center; justify-content:space-between; }
                    .radio-live-dot { width:7px; height:7px; border-radius:50%%; background:#e94e1b; animation:radioPulse 1.4s infinite; }
                    .radio-live-label { font-size:11px; font-weight:500; letter-spacing:1.5px; color:#e94e1b; text-transform:uppercase; }
                    .radio-fm-label { font-size:11px; color:#444; }
                    .radio-body { background:#000; padding:0 16px 16px; display:flex; gap:14px; align-items:center; }
                    .radio-artwork { width:90px; height:90px; border-radius:10px; border:1px solid #2a2a2a; flex-shrink:0; overflow:hidden; background:#fff; }
                    .radio-artwork img { width:100%%; height:100%%; object-fit:contain; display:block; }
                    .radio-info { flex:1; min-width:0; overflow:hidden; }
                    .radio-marquee { overflow:hidden; white-space:nowrap; margin:0 0 4px; }
                    .radio-marquee-inner { display:inline-block; white-space:nowrap; }
                    .radio-marquee-inner.scrolling { animation:radioMarquee 10s linear infinite; padding-right:60px; }
                    .radio-track-inner { font-size:14px; font-weight:500; color:#fff; line-height:1.6; }
                    .radio-artist-inner { font-size:12px; color:#666; line-height:1.6; }
                    .radio-artist-inner i { color:#e94e1b; }
                    .radio-play-btn { width:100%%; padding:9px; background:#e94e1b; color:#fff; border:none; border-radius:7px; font-size:14px; font-weight:500; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:7px; transition:background .15s; }
                    .radio-play-btn:hover { background:#d63f0f; }
                    .radio-volume-bar { background:#161616; border-top:1px solid #222; padding:12px 16px; display:flex; align-items:center; gap:10px; }
                    .radio-volume-track { flex:1; height:3px; background:#2a2a2a; border-radius:2px; position:relative; }
                    .radio-volume-fill { position:absolute; left:0; top:0; height:100%%; width:0; background:#e94e1b; border-radius:2px; pointer-events:none; }
                    .radio-volume-thumb { position:absolute; top:50%%; transform:translate(-50%%,-50%%); width:11px; height:11px; background:#fff; border-radius:50%%; border:2px solid #e94e1b; pointer-events:none; }
                    .radio-volume-input { position:absolute; left:0; top:0; width:100%%; height:100%%; opacity:0; cursor:pointer; margin:0; }
                    .radio-volume-text { font-size:11px; color:#555; min-width:24px; text-align:right; }
                    @keyframes radioPulse { 0%%,100%%{opacity:1} 50%%{opacity:.25} }
                    @keyframes radioMarquee { 0%%{transform:translateX(0)} 100%%{transform:translateX(-50%%)} }
                </style>

                <div class="radio-player-card">
                    <div class="radio-top-bar">
                        <div style="display:flex;align-items:center;gap:8px;">
                            <div class="radio-live-dot"></div>
                            <span class="radio-live-label">En vivo</span>
                        </div>
                        <span class="radio-fm-label">100.9 FM &middot; Culiacán</span>
                    </div>

                    <div class="radio-body">
                        <div class="radio-artwork">
                            <img id="radio-cover" src="%s" alt="Artwork">
                        </div>
                        <div class="radio-info">
                            <div class="radio-marquee" id="radio-track-wrap">
                                <span class="radio-marquee-inner radio-track-inner" id="radio-track">Cargando...</span>
                            </div>
                            <div class="radio-marquee" id="radio-artist-wrap">
                                <span class="radio-marquee-inner radio-artist-inner" id="radio-artist"></span>
                            </div>
                            <button id="radio-play-btn" class="radio-play-btn">
                                <i class="fa-solid fa-play"></i> Reproducir
                            </button>
                        </div>
                    </div>

                    <div class="radio-volume-bar">
                        <svg width="13" height="13" viewBox="0 0 13 13" fill="none">
                            <path d="M1 4h3.5v5H1zM4.5 6.2l3.5-3.7v7L4.5 6.2" fill="#555"/>
                            <path d="M10 3a4 4 0 010 7" stroke="#555" stroke-width="1.2" stroke-linecap="round" fill="none"/>
                        </svg>
                        <div class="radio-volume-track">
                            <div id="radio-volume-fill" class="radio-volume-fill"></div>
                            <div id="radio-volume-thumb" class="radio-volume-thumb"></div>
                            <input type="range" id="radio-volume" class="radio-volume-input" min="0" max="100" value="70" step="1">
                        </div>
                        <span id="radio-volume-text" class="radio-volume-text"></span>
                    </div>
                </div>
            </div>

			<script>
				(function() {
				    const audio = new Audio();
				    audio.preload = "none";
				    let isPlaying = false;

				    const container = document.querySelector(".radio-player");
				    if (!container) return;

				    const streamUrl   = container.getAttribute("data-stream-url");
				    const metadataUrl = container.getAttribute("data-metadata-url");
				    const stationLogo = container.getAttribute("data-station-logo");

				    const els = {
						playBtn:     document.getElementById("radio-play-btn"),
						volume:      document.getElementById("radio-volume"),
						volumeFill:  document.getElementById("radio-volume-fill"),
						volumeThumb: document.getElementById("radio-volume-thumb"),
						volumeText:  document.getElementById("radio-volume-text"),
						track:       document.getElementById("radio-track"),
						trackWrap:   document.getElementById("radio-track-wrap"),
						artist:      document.getElementById("radio-artist"),
						artistWrap:  document.getElementById("radio-artist-wrap"),
						cover:       document.getElementById("radio-cover"),
				    };

					if (!els.playBtn) return;

					const INITIAL_VOLUME = 0.85;
					audio.volume = INITIAL_VOLUME;
				    const initialPct = Math.round(INITIAL_VOLUME * 100);
				    els.volume.value              = initialPct;
				    els.volumeFill.style.width    = initialPct + "%%";
				    els.volumeThumb.style.left    = initialPct + "%%";
				    els.volumeText.textContent    = initialPct + "%%";

					els.playBtn.addEventListener("click", togglePlay);

					els.volume.addEventListener("input", function() {
						const val = this.value;
						audio.volume = val / 100;
						els.volumeFill.style.width  = val + "%%";
						els.volumeThumb.style.left  = val + "%%";
						els.volumeText.textContent  = val + "%%";
					});

					audio.addEventListener("error", () => {
						isPlaying = false;
						els.playBtn.innerHTML = \'<i class="fa-solid fa-play"></i> Reproducir\';
						els.playBtn.style.background = "#e94e1b";
					});

					function togglePlay() {
						if (isPlaying) {
							audio.pause();
							audio.src = "";
							isPlaying = false;
							els.playBtn.innerHTML = \'<i class="fa-solid fa-play"></i> Reproducir\';
							els.playBtn.style.background = "#e94e1b";
						} else {
							audio.src = streamUrl + "&_t=" + Date.now();
							audio.play().then(() => {
								loadMetadata();
								isPlaying = true;
								els.playBtn.innerHTML = \'<i class="fa-solid fa-pause"></i> Pausar\';
								els.playBtn.style.background = "#d63f0f";
								recordStats();
							}).catch(() => {
								els.playBtn.innerHTML = \'<i class="fa-solid fa-play"></i> Reproducir\';
							});
						}
					}

					function applyMarquee(inner, wrap, html) {
						inner.innerHTML = html;
						inner.classList.remove("scrolling");
						requestAnimationFrame(() => {
							if (inner.scrollWidth > wrap.clientWidth) {
								// Duplicar el texto para el loop continuo
								inner.innerHTML = html + \'<span style="padding-right:60px"></span>\' + html;
								inner.classList.add("scrolling");
							}
						});
					}
					
					function recordStats() {
						fetch("/wp-json/api/v1/la-plebona/stats", {
							method: "POST"
						}).catch(error => console.error(error));
					}

					function updateCover(albumArtUrl) {
						els.cover.src = albumArtUrl || stationLogo;
					}

					function loadMetadata() {
						fetch(metadataUrl)
							.then(r => r.json())
							.then(data => {
								applyMarquee(els.track,  els.trackWrap,  data.trackName  || "En directo");
								applyMarquee(els.artist, els.artistWrap, data.artistName || "");
								updateCover(data.albumArtUrl);
							})
							.catch(() => {
								updateCover(null);
							});
					}

					loadMetadata();
					setInterval(loadMetadata, 90000);
				})();
			</script>',
            self::STREAM_URL,
            $metadataEndpoint,
            $logoUrl,
            $logoUrl
        );
    }

    /**
     * Retorna el HTML del reproductor como respuesta REST
     */
    public function getContent(): WP_REST_Response
    {
        return rest_ensure_response(['html' => $this->renderShortcode()]);
    }
}