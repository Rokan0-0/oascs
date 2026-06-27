<!-- Global Loader Overlay -->
<div id="global-loader" class="global-loader-overlay">
    <div class="text-center">
        <img src="https://cdn.ums.caleb.university/assets/media/logos/logo-mini-md.png" alt="Caleb University Logo" style="height: 100px; width: auto; animation: pulse 2s infinite ease-in-out;">
        <div class="loader-spinner mx-auto"></div>
    </div>
</div>

<style>
@keyframes pulse {
    0%, 100% { transform: scale(1); opacity: 0.95; }
    50% { transform: scale(1.05); opacity: 1; }
}
</style>

<script>
(function() {
    function hideLoader() {
        const loader = document.getElementById('global-loader');
        if (loader) {
            loader.classList.add('fade-out');
            setTimeout(() => {
                if (loader.parentNode) {
                    loader.parentNode.removeChild(loader);
                }
            }, 400);
        }
    }
    
    // Hide when window loads
    window.addEventListener('load', hideLoader);
    
    // Safety fallback: auto-hide after 2.5 seconds
    setTimeout(hideLoader, 2500);
})();
</script>
