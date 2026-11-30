<?php
/**
 * Shared layout footer: closes the layout, outputs queued flash
 * messages as toasts, and loads the app script.
 */
$__flashes = get_flashes();
?>
    </main>
    <footer class="app-footer">
        &copy; <?= date('Y') ?> North Eastern Mindanao State University – Cantilan Campus · Department of Computer Studies
    </footer>
</div>

<div class="toast-stack" id="toastStack" aria-live="polite"></div>
<script>
    window.__FLASHES__ = <?= json_encode($__flashes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.__SESSION__ = <?= json_encode([
        'timeout' => (defined('SESSION_TIMEOUT_MINUTES') ? SESSION_TIMEOUT_MINUTES : 30) * 60,
        'ping'    => '../keepalive.php' . (current_role() === 'admin' ? '?as=admin' : ''),
    ]) ?>;
</script>
<script src="../assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>