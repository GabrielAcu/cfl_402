/**
 * Búsqueda en vivo (as-you-type) con debounce para Alumnos, Cursos e Instructores.
 * Actualiza #live-results sin recargar la página ni perder el foco del input.
 */
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('.search_form');
    const input = form ? form.querySelector('.search_bar') : null;
    const resultsContainer = document.getElementById('live-results');

    if (!form || !input || !resultsContainer) return;

    const paramName = input.getAttribute('name') || 'search';
    let timer = null;
    let controller = null;

    async function fetchResults(queryValue) {
        if (controller) {
            controller.abort();
        }
        controller = new AbortController();

        const url = new URL(window.location.href);
        url.searchParams.delete('pagina');
        if (queryValue.trim() !== '') {
            url.searchParams.set(paramName, queryValue.trim());
        } else {
            url.searchParams.delete(paramName);
        }

        resultsContainer.style.opacity = '0.55';

        try {
            const resp = await fetch(url.toString(), {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal
            });
            if (!resp.ok) return;

            const html = await resp.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newResults = doc.getElementById('live-results');

            if (newResults) {
                resultsContainer.innerHTML = newResults.innerHTML;
                window.history.replaceState({}, '', url.toString());
            }
        } catch (err) {
            if (err.name !== 'AbortError') {
                console.error('Error en búsqueda en vivo:', err);
            }
        } finally {
            resultsContainer.style.opacity = '1';
        }
    }

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            fetchResults(input.value);
        }, 200);
    });

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        clearTimeout(timer);
        fetchResults(input.value);
    });
});
