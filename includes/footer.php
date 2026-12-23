</main>
<footer class="cb-footer text-center small text-muted py-4">
  CivicBounty — Report it. Vote on it. Prove it's fixed. · CSE370 Database Systems project
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($useMap)): ?><script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script><?php endif; ?><!-- loades the map from the internet-->
<?php foreach (($extraScripts ?? []) as $s): ?><script src="<?= e(url($s)) ?>"></script><?php endforeach; ?>
</body>
</html>