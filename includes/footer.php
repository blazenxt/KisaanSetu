<?php
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    exit;
}
?>
<footer class="site-footer">
  <div class="container footer-grid">
    <div>
      <div class="footer-brand">
        <img src="assets/images/kisaansetu-logo.svg" alt="KisaanSetu Logo" class="brand-logo-sm" />
        <div>
          <strong>KisaanSetu</strong>
          <div style="font-size:0.78rem;opacity:0.75;"><?php echo e(t('brand_sub')); ?></div>
        </div>
      </div>
      <p class="footer-desc"><?php echo e(t('footer_tagline')); ?></p>
    </div>

    <div>
      <h4>Platform</h4>
      <ul class="footer-links">
        <li><a href="marketplace.php">Farm Marketplace</a></li>
        <li><a href="compare.php">Price Comparison</a></li>
        <li><a href="ai-price.php">AI Price Assistant</a></li>
        <li><a href="farmers.php">Verified Farmers</a></li>
      </ul>
    </div>

    <div>
      <h4>Accounts</h4>
      <ul class="footer-links">
        <li><a href="register.php?role=farmer">Sell Produce as Farmer</a></li>
        <li><a href="register.php?role=buyer">Register as Buyer</a></li>
        <li><a href="login.php">Sign In</a></li>
        <li><a href="dashboard.php">Order Dashboard</a></li>
      </ul>
    </div>

    <div>
      <h4>Pilot Focus</h4>
      <ul class="footer-links">
        <li>Bihta, Bihar (Phase 1 Pilot)</li>
        <li>Status: Upcoming Initiative</li>
        <li>Showcase &amp; Prototype Demo</li>
      </ul>
    </div>
  </div>

  <div class="container footer-bottom">
    <span>&copy; <?php echo date('Y'); ?> KisaanSetu</span>
  </div>
</footer>

<script>
(function () {
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var targets = document.querySelectorAll('.card, .step-card, .farmer-card, .kpi-card, .panel');
  if (!targets.length) return;

  if (!('IntersectionObserver' in window)) return;
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        entry.target.classList.remove('reveal-pending');
        entry.target.classList.add('reveal-visible');
        io.unobserve(entry.target);
      }
    });
  }, { threshold: 0.08, rootMargin: '0px 0px -24px 0px' });

  targets.forEach(function (el, idx) {
    var rect = el.getBoundingClientRect();
    if (rect.top > window.innerHeight * 0.92) {
      el.classList.add('reveal-pending');
      el.style.transitionDelay = ((idx % 4) * 60) + 'ms';
      io.observe(el);
    }
  });
})();
</script>

</body>
</html>
