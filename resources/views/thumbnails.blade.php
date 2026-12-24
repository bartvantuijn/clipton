<script>
    // Keep recordings outside the viewport from starting a large batch of FFmpeg jobs.
    const previews = new IntersectionObserver(entries => {
        for (const { target, isIntersecting } of entries) {
            if (!isIntersecting) continue;
            previews.unobserve(target);
            target.poster = target.dataset.poster;
        }
    }, { rootMargin: '300px' });

    function observePreviews() {
        previews.disconnect();
        document.querySelectorAll('video[data-poster]').forEach(video => previews.observe(video));
    }
    observePreviews();
</script>
