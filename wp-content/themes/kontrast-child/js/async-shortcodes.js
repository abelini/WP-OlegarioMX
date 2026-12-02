document.addEventListener('DOMContentLoaded', function() {
    const asyncShortcodes = document.querySelectorAll('.shortcode-async-pro');

    asyncShortcodes.forEach(container => {
        const endpoint = container.getAttribute('data-endpoint');
        
        fetch(`${window.location.origin}${endpoint}`)
            .then(response => response.json())
            .then(res => {
                if (res && res.html) {
                    container.innerHTML = res.html;
                }
            })
            .catch(error => {
                console.error('Error cargando contenido:', error);
                container.innerHTML = '<p style="color:red; text-align:center;">Error al cargar el contenido.</p>';
            });
    });
});