    </main>

    <footer class="ps-footer py-3 px-4">
      <div class="flex wrap between">
        <span>&copy; <?= date('Y') ?> PharmaSync. All rights reserved.</span>
        <span>Need help? <a href="mailto:support@pharmasync.test">support@pharmasync.test</a></span>
      </div>
    </footer>
  </div>
</div>

<!-- No external JS: all interactivity lives in main.js and search-suggest.js. -->
<?php
// Medicine names for the search box, set in header.php. The JSON_HEX_*
// flags turn < > & ' " into \u codes, so a medicine name can never close
// this <script> tag or break out of it.
?>
<script type="application/json" id="medicineSuggestions"><?= json_encode($__suggestions ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= e(asset('assets/js/search-suggest.js')) ?>"></script>
<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
<script>
  (function () {
    var sidebar = document.getElementById('psSidebar');
    var backdrop = document.getElementById('psSidebarBackdrop');
    var toggle = document.getElementById('psSidebarToggle');
    function close() {
      sidebar.classList.remove('ps-sidebar-open');
      backdrop.classList.remove('show');
    }
    if (toggle) {
      toggle.addEventListener('click', function () {
        sidebar.classList.toggle('ps-sidebar-open');
        backdrop.classList.toggle('show');
      });
    }
    if (backdrop) {
      backdrop.addEventListener('click', close);
    }
  })();
</script>
</body>
</html>
