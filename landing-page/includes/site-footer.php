
</main>

<footer>
  <div class="container">
    <div class="footer-bottom">
      <span>© <?= date('Y') ?> <?= h(ueText('ue_footer')) ?></span>
      <span>
        <a href="<?= h(uePhoneHref()) ?>"><?= h(ueText('ue_phone')) ?></a> ·
        <a href="mailto:<?= h(ueText('ue_email')) ?>"><?= h(ueText('ue_email')) ?></a>
      </span>
    </div>
  </div>
</footer>

</body>
</html>
