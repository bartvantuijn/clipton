<script>
    const library = document.querySelector('#library');
    async function refresh() {
        if (!library.querySelector('[data-processing]')) return;
        try {
            if (!document.hidden && !library.querySelector('details[open]') && ![...library.querySelectorAll('video')].some(video => !video.paused)) {
                const response = await fetch(location.href);
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const updated = page.querySelector('#library');
                if (updated && library.innerHTML !== updated.innerHTML) {
                    library.innerHTML = updated.innerHTML;
                    if (typeof observePreviews === 'function') observePreviews();
                }
            }
        } finally {
            setTimeout(refresh, 5000);
        }
    }
    setTimeout(refresh, 5000);
</script>
